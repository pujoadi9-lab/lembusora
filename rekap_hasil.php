<?php
// V35: fix HTML table rendering; shared roster helpers available outside PDF branch.
// V34 - Tampilan hasil official menyamakan format Kontingen + Nama Peserta, termasuk Embu Beregu/team.
// V33 - Official terkunci pada gateway read-only, tanpa sidebar atau aksi Admin.
// V32 — tombol kembali khusus Official, mempertahankan Court asal; tidak mengubah data hasil/PDF.
// V31 - PDF Embu Beregu: daftar anggota terdaftar per kelas dan kontingen.
// Hanya ekspor PDF; skor, ranking, akses, pelaporan, dan database tidak diubah.
// V30 - Rincian K3/T3/K1/T1 per penampilan (HTML + PDF).
// Ranking dan tie-break Game 2 tetap kumulatif Game 1 + Game 2.
// MASS KENSHI - REKAP HASIL V28 RESPONSIVE FULL VIEW
// - Tabel Embu Solo dipadatkan agar seluruh kolom terlihat tanpa scroll horizontal.
// - Hanya UI/layout; logika skor, ranking, anti-ghost V27, pelaporan, dan database tidak diubah.
// MASS KENSHI - REKAP HASIL V27 ANTI GHOST TOTAL EMBU SOLO
// - Total skor & peringkat Embu Solo hanya tampil bila rincian Wasit final tersedia.
// - Skor fallback lama tanpa detail Wasit tidak dianggap hasil aktif.
// - Randori dan fungsi utama lain tidak diubah.
// MASS KENSHI - REKAP HASIL V25 METRICS SOURCE SYNC
// - Rincian K3/T3/K1/T1 memakai detail_juri snapshot final; fallback hasil_embu.detail_juri.
// - Jika detail Wasit memang tidak tersedia, tampil '-' dan bukan 0.00 palsu.
// - Total skor, ranking, scoring, pelaporan, dan database tidak diubah.
// MASS KENSHI - REKAP HASIL V24 UI STYLE SCOREBOARD (fungsi utama tetap)
// - Hapus duplikasi nilai utama/K 3 WASIT.
// - Kolom NILAI langsung: K 3 WASIT / T 3 WASIT / K WASIT 1 / T WASIT 1.
// - Kolom KETERANGAN tetap hanya PERINGKAT X.
// MASS KENSHI - REKAP HASIL V22 METRICS INLINE SLASH
// - K 3 WASIT / T 3 WASIT / K WASIT 1 / T WASIT 1 tampil sebagai angka inline dipisah '/'.
// - Kolom KETERANGAN tetap hanya PERINGKAT X.
// - Logika ranking/tie-break/scoring tidak diubah.
// MASS KENSHI - REKAP HASIL V21 METRICS DI KOLOM NILAI
// - K 3 WASIT / T 3 WASIT / K WASIT 1 / T WASIT 1 dipindahkan ke kolom NILAI.
// - Kolom KETERANGAN hanya menampilkan PERINGKAT X.
// - Logika ranking/tie-break/scoring tidak diubah.
// MASS KENSHI - REKAP HASIL V20 FOUR TIE-BREAK METRICS DISPLAY
// - Embu Pool adalah penampilan nilai, bukan head-to-head merah vs putih.
// - Nilai Pool tampil tunggal; peserta tidak otomatis disebut pemenang.
// - Randori dan Embu gugur/head-to-head tidak diubah.
// ============================================================================
// MASS KENSHI - REKAP HASIL / KONTROL PELAPORAN HASIL V10 - ANTI GHOST SCORE / PANITERA DONE GATE
// ----------------------------------------------------------------------------
// Tujuan:
// - Rekap hasil pertandingan per kelas, dari partai awal sampai akhir.
// - Menandai partai yang SUDAH/BELUM dilaporkan ke portal eksternal.
// - Public link tanpa password, tetapi hanya dapat dipakai 1 browser/perangkat.
// - Admin login existing selalu dapat membuka dan mengelola link/perangkat.
// - Tidak mengubah tabel scoring/bracket existing.
// - REFRESH HASIL hanya membaca ulang hasil pertandingan; tidak mengubah status pelaporan/pertandingan.
// - V9: Skor lama/stale tidak boleh membuat partai belum dimainkan tampak sudah bernilai.
// - Randori: hasil resmi hanya bila assignment current rundown+court berstatus DONE; skor G-x saja tidak cukup.
// - Embu: bukti final current rundown tetap authoritative; fallback kelas+G-x hanya jika partai pernah dimulai.
// - Randori: log_skor_bagan -> hasil_drawing -> session_matras (read-only fallback).
// - Embu: penilaian_embu_disahkan -> hasil_embu -> log_skor_bagan/session_matras (read-only fallback).
// ============================================================================

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';

$current_page = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$entryScriptV33 = basename((string)($_SERVER['SCRIPT_FILENAME'] ?? ''));


// MODE AKSES LANGSUNG DARI PORTAL AKSES.
// Gateway Panitia/Official mendefinisikan REKAP_ACCESS_MODE sebelum include file ini.
$forcedAccessMode = defined('REKAP_ACCESS_MODE') ? strtolower(trim((string)REKAP_ACCESS_MODE)) : '';
if (!in_array($forcedAccessMode, ['', 'panitia', 'official'], true)) $forcedAccessMode = '';
// Gunakan nama entry script server sebagai pengaman tambahan, bukan query string.
if ($entryScriptV33 === 'rekap_hasil_official.php') $forcedAccessMode = 'official';
$isDirectPanitia = $forcedAccessMode === 'panitia';
$isDirectOfficial = $forcedAccessMode === 'official';
// Session Admin tetap utuh. Pada halaman Official tidak pernah dipakai sebagai hak Admin.
$isAdmin = !$isDirectOfficial && isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;


// --------------------------------------------------------------------------
// Helpers
// --------------------------------------------------------------------------
function rhJson(array $data, int $http = 200): void {
    if (ob_get_length()) @ob_clean();
    http_response_code($http);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function rhToken(int $bytes = 32): string {
    try { return bin2hex(random_bytes($bytes)); }
    catch (Throwable $e) { return hash('sha256', uniqid('', true) . microtime(true) . mt_rand()); }
}

function rhCookie(string $name, string $value, int $seconds): void {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie($name, $value, [
        'expires' => time() + $seconds,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[$name] = $value;
}

function rhClean(string $v): string {
    return trim(preg_replace('/\s+/u', ' ', $v));
}

function rhContainsBye(?string $v): bool {
    return preg_match('/(^|[^A-Z0-9])BYE([^A-Z0-9]|$)/i', (string)$v) === 1;
}

function rhIsPlaceholder(?string $v): bool {
    $v = rhClean((string)$v);
    if ($v === '' || $v === '-') return false;
    return preg_match('/^(Pemenang|Kalah|Loser|Winner)\s+G-?\s*\d+/i', $v) === 1;
}

function rhIsActualParticipant(?string $v): bool {
    $v = rhClean((string)$v);
    if ($v === '' || $v === '-') return false;
    if (rhContainsBye($v) || rhIsPlaceholder($v)) return false;
    return true;
}

function rhGameNo(?string $ket): int {
    if (preg_match('/\bG-?\s*(\d+)\b/i', (string)$ket, $m)) return (int)$m[1];
    return 0;
}

function rhGameKey(?string $ket): string {
    $n = rhGameNo($ket);
    return $n > 0 ? 'G-' . $n : '';
}

function rhStage(?string $ket): string {
    $ket = rhClean((string)$ket);
    if ($ket === '') return '-';
    if (preg_match('/^G-?\s*\d+\s*-\s*(.+)$/i', $ket, $m)) return trim($m[1]);
    return $ket;
}

function rhStageSectionLabel(?string $stage): string {
    $stage = rhClean((string)$stage);
    if ($stage === '' || $stage === '-') return '';
    $parts = preg_split('/\s*[•\-]\s*/u', $stage);
    $head = rhClean((string)($parts[0] ?? ''));
    if ($head !== '') return $head;
    return $stage;
}

function rhStageWithoutTampilOrder(?string $stage): string {
    $stage = rhClean((string)$stage);
    if ($stage === '' || $stage === '-') return $stage;

    // Hanya hilangkan label urutan tampilan visual: “• Tampil No. 1”, dst.
    // Nama GAME / POOL tetap dipertahankan.
    $stage = preg_replace('/\s*[•\-]?\s*Tampil\s+No\.?\s*\d+\s*$/iu', '', $stage);
    $stage = rhClean((string)$stage);
    return $stage !== '' ? $stage : '-';
}



/* ==========================================================================
   V18 — AUTHORITATIVE EMBU RANKING / TIE-BREAK
   Mengikuti klausul yang sama dengan Input Penilaian V50:
   1) Total Akhir
   2) jumlah T dari Juri yang DIPAKAI / tidak dicoret
   3) K / Total Juri 1
   4) T / Teknik Juri 1
   5) Keputusan Wasit Utama bila seluruh angka sama
   ========================================================================== */
function rhV18DetailIsKtV2(array $dj): bool {
    return (int)($dj['kt_version'] ?? 0) >= 2
        || array_key_exists('k_total', $dj)
        || array_key_exists('t_teknik', $dj);
}

function rhV18JudgeK(array $dj): float {
    if (rhV18DetailIsKtV2($dj)) {
        if (array_key_exists('k_total', $dj)) return (float)$dj['k_total'];
        if (array_key_exists('komposisi', $dj)) return (float)$dj['komposisi'];
        return (float)($dj['subtotal'] ?? 0);
    }
    if (array_key_exists('subtotal', $dj)) return (float)$dj['subtotal'];
    return (float)($dj['komposisi'] ?? 0) + (float)($dj['teknik'] ?? 0);
}

function rhV18JudgeT(array $dj): float {
    if (rhV18DetailIsKtV2($dj)) {
        if (array_key_exists('t_teknik', $dj)) return (float)$dj['t_teknik'];
        return (float)($dj['teknik'] ?? 0);
    }
    return (float)($dj['komposisi'] ?? 0);
}

function rhV18TieMetrics($detailJson): array {
    $fallback = ['active_k'=>0.0,'active_t'=>0.0,'chief_k'=>0.0,'chief_t'=>0.0,'active_count'=>0];
    if (empty($detailJson)) return $fallback;

    $detail = is_array($detailJson) ? $detailJson : json_decode((string)$detailJson, true);
    if (!is_array($detail) || !$detail) return $fallback;

    $rows = [];
    foreach ($detail as $idx=>$dj) {
        if (!is_array($dj)) continue;
        $rows[] = [
            'idx'=>(int)$idx,
            'pos'=>(int)($dj['juri'] ?? $dj['posisi'] ?? ($idx+1)),
            'k'=>rhV18JudgeK($dj),
            't'=>rhV18JudgeT($dj),
            'dianulir'=>!empty($dj['dianulir']),
        ];
    }
    if (!$rows) return $fallback;

    $active = array_values(array_filter($rows, static fn($r)=>empty($r['dianulir'])));

    // Histori defensif 5 juri tanpa flag dianulir: coret K terendah & tertinggi.
    if (count($rows) === 5 && count($active) !== 3) {
        $sorted = $rows;
        usort($sorted, static function($a,$b){
            $ak=(float)$a['k']; $bk=(float)$b['k'];
            if (abs($ak-$bk)>0.000001) return $ak<$bk ? -1 : 1;
            return (int)$a['idx'] <=> (int)$b['idx'];
        });
        $active = array_slice($sorted, 1, 3);
    }
    if (count($rows) === 3) $active = $rows;

    $activeK = 0.0;
    $activeT = 0.0;
    foreach ($active as $r) {
        $activeK += (float)$r['k'];
        $activeT += (float)$r['t'];
    }

    $chief = null;
    foreach ($rows as $r) {
        if ((int)$r['pos'] === 1) { $chief = $r; break; }
    }

    return [
        'active_k'=>$activeK,
        'active_t'=>$activeT,
        'chief_k'=>$chief ? (float)$chief['k'] : 0.0,
        'chief_t'=>$chief ? (float)$chief['t'] : 0.0,
        'active_count'=>count($active),
    ];
}

function rhV18ParticipantKey(array $r): string {
    $name = trim((string)($r['merah'] ?: $r['putih'] ?: ''));
    $kont = trim((string)($r['merah'] ? $r['kontingen_merah'] : $r['kontingen_putih']));
    $raw = $name.'|'.$kont;
    $raw = function_exists('mb_strtolower') ? mb_strtolower($raw,'UTF-8') : strtolower($raw);
    $raw = preg_replace('/\s+/u',' ',trim($raw)) ?? trim($raw);
    return $raw;
}

function rhV18CompareRank(array $a, array $b): int {
    $aScored = !empty($a['ranking_has_score']);
    $bScored = !empty($b['ranking_has_score']);
    if ($aScored !== $bScored) return $aScored ? -1 : 1;

    if (!$aScored && !$bScored) {
        $au=(int)($a['urutan']??0); $bu=(int)($b['urutan']??0);
        if ($au !== $bu) return $au <=> $bu;
        return (int)($a['rundown_id']??0) <=> (int)($b['rundown_id']??0);
    }

    $eps=0.0001;
    foreach (['ranking_score','ranking_active_t','ranking_chief_k','ranking_chief_t'] as $key) {
        $av=(float)($a[$key]??0); $bv=(float)($b[$key]??0);
        if (abs($av-$bv)>$eps) return $av>$bv ? -1 : 1;
    }

    // Full numeric tie: stabilkan urutan tampil, tetapi rank nanti tetap sama.
    $au=(int)($a['urutan']??0); $bu=(int)($b['urutan']??0);
    if ($au !== $bu) return $au <=> $bu;
    return (int)($a['rundown_id']??0) <=> (int)($b['rundown_id']??0);
}

function rhV18FullNumericTie(array $a, array $b): bool {
    if (empty($a['ranking_has_score']) || empty($b['ranking_has_score'])) return false;
    $eps=0.0001;
    foreach (['ranking_score','ranking_active_t','ranking_chief_k','ranking_chief_t'] as $key) {
        if (abs((float)($a[$key]??0)-(float)($b[$key]??0))>$eps) return false;
    }
    return true;
}

function rhV18TieLabel(array $a, array $b): string {
    $eps=0.0001;
    if (abs((float)$a['ranking_score']-(float)$b['ranking_score'])>$eps) return '';
    if (abs((float)$a['ranking_active_t']-(float)$b['ranking_active_t'])>$eps) return 'T 3 JURI';
    if (abs((float)$a['ranking_chief_k']-(float)$b['ranking_chief_k'])>$eps) return 'K JURI 1';
    if (abs((float)$a['ranking_chief_t']-(float)$b['ranking_chief_t'])>$eps) return 'T JURI 1';
    return 'KEPUTUSAN WASIT UTAMA';
}

function rhNormalizedEmbuSystem(array $rd): string {
    $sistem = strtoupper(rhClean((string)($rd['sistem_pertandingan'] ?? '')));
    $ket    = strtoupper(rhClean((string)($rd['keterangan_partai'] ?? '')));
    $babak  = strtoupper(rhClean((string)($rd['babak'] ?? '')));
    $all    = trim($sistem . ' ' . $ket . ' ' . $babak);

    // Urutan penting: NON POOL harus diperiksa sebelum POOL.
    if (strpos($all, 'NON POOL') !== false || strpos($all, 'TANPA POOL') !== false
        || strpos($all, 'BABAK 1 BABAK 2') !== false) {
        return 'non_pool';
    }
    if (strpos($all, 'DOUBLE') !== false || strpos($all, 'ELIMINASI') !== false) {
        return 'double_elim';
    }
    if (strpos($all, '1 X MAIN') !== false || strpos($all, '1 KALI') !== false
        || strpos($all, 'FINAL LANGSUNG') !== false) {
        return 'single_final';
    }
    if (strpos($all, 'POOL') !== false) {
        return 'pool';
    }
    return '';
}

function rhIsEmbuPoolRow(array $rd, string $jenis): bool {
    if (strtolower(trim($jenis)) === 'randori') return false;
    return rhNormalizedEmbuSystem($rd) === 'pool';
}

function rhIsEmbuSoloDisplayRow(array $rd, string $jenis): bool {
    if (strtolower(trim($jenis)) === 'randori') return false;
    return in_array(rhNormalizedEmbuSystem($rd), ['pool','non_pool','single_final'], true);
}

function rhIsPairCategoryRow(array $row): bool {
    $kategori = strtolower(rhClean((string)($row['nama_kategori'] ?? '')));
    if ($kategori === '') return false;
    return (strpos($kategori, 'berpasangan') !== false || strpos($kategori, 'pasangan') !== false)
        && strpos($kategori, 'beregu') === false;
}

function rhResolvePairPlaceholder(PDO $pdo, array $row, string $raw): string {
    if (!rhIsPairCategoryRow($row)) return $raw;
    if (!preg_match('/\b(?:PASANGAN|PESERTA|ATLET)\s*#\s*(\d+)\b/i', $raw, $m)) return $raw;

    $placeholderId = (int)$m[1];
    $kelasId = (int)($row['master_kelas_id'] ?? 0);
    $kategori = rhClean((string)($row['nama_kategori'] ?? ''));
    if ($placeholderId <= 0 || $kelasId <= 0) return $raw;

    // V17 tahap 1 — jalur direct hasil_drawing jika placeholder memang id drawing/peserta_id.
    try {
        $st=$pdo->prepare("SELECT hd.id,hd.peserta_id,hd.atlet_2_id,
                                 apa.nama_lengkap AS pa_nama,
                                 apb.nama_lengkap AS pbn_nama,
                                 aid.nama_lengkap AS direct_nama,
                                 a2.nama_lengkap AS nama_2,
                                 COALESCE(kpa.nama_kontingen,kpb.nama_kontingen,kad.nama_kontingen,'') AS nama_kontingen
                          FROM hasil_drawing hd
                          LEFT JOIN pendaftaran_atlet pa ON pa.id=hd.peserta_id
                          LEFT JOIN atlet apa ON apa.id=pa.atlet_id
                          LEFT JOIN kontingen kpa ON kpa.id=apa.kontingen_id
                          LEFT JOIN pemetaan_by_name pbn ON pbn.id=hd.peserta_id
                          LEFT JOIN atlet apb ON apb.id=pbn.atlet_id
                          LEFT JOIN kontingen kpb ON kpb.id=apb.kontingen_id
                          LEFT JOIN atlet aid ON aid.id=hd.peserta_id
                          LEFT JOIN kontingen kad ON kad.id=aid.kontingen_id
                          LEFT JOIN atlet a2 ON a2.id=hd.atlet_2_id
                          WHERE hd.kelas_id=? AND (hd.id=? OR hd.peserta_id=?)
                          ORDER BY (hd.id=?) DESC,hd.id ASC LIMIT 1");
        $st->execute([$kelasId,$placeholderId,$placeholderId,$placeholderId]);
        if($hd=$st->fetch(PDO::FETCH_ASSOC)) {
            $n1='';
            foreach(['pa_nama','pbn_nama','direct_nama'] as $f){$v=rhClean((string)($hd[$f]??''));if($v!==''){$n1=$v;break;}}
            $n2=rhClean((string)($hd['nama_2']??''));
            if($n1!=='' && $n2!=='' && strcasecmp($n1,$n2)!==0){
                $label=$n1.' & '.$n2;
                $kont=rhClean((string)($hd['nama_kontingen']??''));
                if($kont!=='') $label.=' ('.$kont.')';
                return $label;
            }
        }
    } catch(Throwable $e) {}

    // V17 tahap 2 — EXACT DRAWING PAIR RESOLVER.
    // Placeholder lama dapat berisi mapping_id pendaftaran_atlet/pemetaan_by_name,
    // bukan id hasil_drawing. Meniru algoritma Drawing: atlet kelas yang sama
    // dikelompokkan per kontingen, lalu dipasangkan dua-dua sesuai urutan sumber.
    foreach (['pa','pbn'] as $src) {
        try {
            if ($src==='pa') {
                $sql="SELECT pa.id AS mapping_id,COALESCE(pa.kelas_id,0) AS kelas_id,
                             COALESCE(pa.nama_kategori,'') AS kategori_tanding,
                             pa.atlet_id,a.kontingen_id,a.nama_lengkap,
                             k.nama_kontingen
                      FROM pendaftaran_atlet pa
                      JOIN atlet a ON a.id=pa.atlet_id
                      LEFT JOIN kontingen k ON k.id=a.kontingen_id
                      WHERE pa.atlet_id IS NOT NULL AND pa.atlet_id>0
                        AND (pa.kelas_id=? OR LOWER(TRIM(COALESCE(pa.nama_kategori,'')))=LOWER(TRIM(?)))
                      ORDER BY k.nama_kontingen ASC,a.nama_lengkap ASC,pa.id ASC";
                $q=$pdo->prepare($sql); $q->execute([$kelasId,$kategori]);
            } else {
                $sql="SELECT pbn.id AS mapping_id,COALESCE(pbn.kelas_id,0) AS kelas_id,
                             COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,
                             pbn.atlet_id,COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id) AS kontingen_id,
                             a.nama_lengkap,k.nama_kontingen
                      FROM pemetaan_by_name pbn
                      JOIN atlet a ON a.id=pbn.atlet_id
                      LEFT JOIN kontingen k ON k.id=COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id)
                      WHERE pbn.atlet_id IS NOT NULL AND pbn.atlet_id>0
                        AND (COALESCE(pbn.kelas_id,0)=? OR LOWER(TRIM(COALESCE(pbn.kategori_tanding,'')))=LOWER(TRIM(?)))
                      ORDER BY k.nama_kontingen ASC,pbn.id ASC";
                $q=$pdo->prepare($sql); $q->execute([$kelasId,$kategori]);
            }

            $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            if(!$rows) continue;

            // De-duplicate atlet seperti Drawing V58.
            $seen=[];$uniq=[];
            foreach($rows as $r){
                $aid=(int)($r['atlet_id']??0);
                if($aid<=0 || isset($seen[$aid])) continue;
                $seen[$aid]=1; $uniq[]=$r;
            }
            if(!$uniq) continue;

            $groups=[];
            foreach($uniq as $r){
                $cid=(int)($r['kontingen_id']??0);
                $cn=rhClean((string)($r['nama_kontingen']??''));
                $gk=$cid>0 ? 'ID'.$cid : 'N'.strtoupper($cn);
                $groups[$gk][]=$r;
            }

            foreach($groups as $gr){
                for($i=0;$i<count($gr);$i+=2){
                    $a=$gr[$i]??null; $b=$gr[$i+1]??null;
                    if(!$a) continue;
                    $mapId=(int)($a['mapping_id']??0);
                    $mapId2=(int)($b['mapping_id']??0);
                    if($placeholderId!==$mapId && $placeholderId!==$mapId2) continue;

                    // Jika placeholder merujuk atlet kedua, tetap tampilkan pasangan lengkap.
                    $n1=rhClean((string)($a['nama_lengkap']??''));
                    $n2=rhClean((string)($b['nama_lengkap']??''));
                    if($n1==='' || $n2==='') continue;

                    $kont=rhClean((string)($a['nama_kontingen']??$b['nama_kontingen']??''));
                    $label=$n1.' & '.$n2;
                    if($kont!=='') $label.=' ('.$kont.')';
                    return $label;
                }
            }

            // Sama seperti Drawing: jika pendaftaran_atlet tersedia untuk kelas ini,
            // jangan mencampur urutan dengan fallback pemetaan_by_name.
            if($src==='pa' && $uniq) break;
        } catch(Throwable $e) {}
    }

    // V17 tahap 3 — anchor langsung placeholder sebagai mapping id.
    // Bila urutan grouping historis tidak sama, minimal temukan atlet anchor dan pasang
    // dengan atlet lain dari kontingen+kategori yang sama.
    foreach ([
        ['table'=>'pendaftaran_atlet','cat'=>'nama_kategori'],
        ['table'=>'pemetaan_by_name','cat'=>'kategori_tanding']
    ] as $cfg) {
        try {
            $table=$cfg['table']; $cat=$cfg['cat'];
            $st=$pdo->prepare("SELECT x.atlet_id,a.kontingen_id,a.nama_lengkap,k.nama_kontingen
                               FROM {$table} x
                               JOIN atlet a ON a.id=x.atlet_id
                               LEFT JOIN kontingen k ON k.id=a.kontingen_id
                               WHERE x.id=? LIMIT 1");
            $st->execute([$placeholderId]);
            $anchor=$st->fetch(PDO::FETCH_ASSOC)?:null;
            if(!$anchor) continue;

            $aid=(int)($anchor['atlet_id']??0); $cid=(int)($anchor['kontingen_id']??0);
            if($aid<=0 || $cid<=0) continue;

            $sql="SELECT x.id AS mapping_id,a.id AS atlet_id,a.nama_lengkap
                  FROM {$table} x JOIN atlet a ON a.id=x.atlet_id
                  WHERE a.kontingen_id=?
                    AND (" . ($table==='pendaftaran_atlet' ? "COALESCE(x.kelas_id,0)=? OR LOWER(TRIM(COALESCE(x.{$cat},'')))=LOWER(TRIM(?))" : "COALESCE(x.kelas_id,0)=? OR LOWER(TRIM(COALESCE(x.{$cat},'')))=LOWER(TRIM(?))") . ")
                  ORDER BY x.id ASC";
            $q=$pdo->prepare($sql); $q->execute([$cid,$kelasId,$kategori]);
            $cand=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            $seen=[];$u=[];
            foreach($cand as $r){$x=(int)($r['atlet_id']??0);if($x<=0||isset($seen[$x]))continue;$seen[$x]=1;$u[]=$r;}
            $ix=-1; foreach($u as $i=>$r){if((int)$r['atlet_id']===$aid){$ix=$i;break;}}
            if($ix>=0){
                $start=intdiv($ix,2)*2;
                $n1=rhClean((string)($u[$start]['nama_lengkap']??''));
                $n2=rhClean((string)($u[$start+1]['nama_lengkap']??''));
                if($n1!=='' && $n2!==''){
                    $kont=rhClean((string)($anchor['nama_kontingen']??''));
                    $label=$n1.' & '.$n2;
                    if($kont!=='') $label.=' ('.$kont.')';
                    return $label;
                }
            }
        } catch(Throwable $e) {}
    }

    return $raw;
}

function rhWinnerName(string $side, string $merah, string $putih): string {
    $s = strtolower(trim($side));
    if ($s === 'merah') return $merah !== '' ? $merah : 'MERAH';
    if ($s === 'putih') return $putih !== '' ? $putih : 'PUTIH';
    if ($s === 'imbang') return 'IMBANG';
    return '-';
}

function rhCourtLabel(int $court): string {
    if ($court >= 1 && $court <= 26) return 'Court ' . chr(64 + $court);
    return 'Court ' . $court;
}


// Jumlah Court pada filter Rekap mengikuti konfigurasi jadwal aktif.
// Tidak hard-code 1..8 agar pilihan selalu sama dengan Pengaturan Jadwal.
$jumlahCourtRekap = 1;
try {
    $stCourtCfg = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id=1 LIMIT 1");
    $jumlahCourtRekap = max(1, (int)($stCourtCfg->fetchColumn() ?: 1));
} catch (Throwable $e) {
    $jumlahCourtRekap = 1;
}

// --------------------------------------------------------------------------
// Auto migration: HANYA tabel administratif pelaporan, tidak menyentuh scoring.
// --------------------------------------------------------------------------
// Official tidak menjalankan migrasi atau membuat token akses baru.
if ($isDirectOfficial && !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET','HEAD'], true)) {
    rhJson(['status'=>'error','message'=>'Mode Official bersifat read only.'],405);
}
$accessCfg = [];
if (!$isDirectOfficial) {
try {
    $pdo->exec("\n        CREATE TABLE IF NOT EXISTS rekap_hasil_access (\n            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,\n            access_token CHAR(64) NOT NULL UNIQUE,\n            device_id CHAR(64) DEFAULT NULL,\n            device_info VARCHAR(500) DEFAULT NULL,\n            bound_at DATETIME DEFAULT NULL,\n            last_seen_at DATETIME DEFAULT NULL,\n            is_active TINYINT(1) NOT NULL DEFAULT 1,\n            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP\n        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci\n    ");

    $pdo->exec("\n        CREATE TABLE IF NOT EXISTS rekap_pelaporan_hasil (\n            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,\n            rundown_id INT NOT NULL,\n            status_lapor TINYINT(1) NOT NULL DEFAULT 0,\n            reported_at DATETIME DEFAULT NULL,\n            reported_by VARCHAR(150) DEFAULT NULL,\n            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n            UNIQUE KEY uniq_rundown_lapor (rundown_id),\n            KEY idx_status_lapor (status_lapor)\n        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci\n    ");

    $stCfg = $pdo->query("SELECT * FROM rekap_hasil_access WHERE id=1 LIMIT 1");
    $accessCfg = $stCfg->fetch(PDO::FETCH_ASSOC);
    if (!$accessCfg) {
        $newToken = rhToken();
        $stIns = $pdo->prepare("INSERT INTO rekap_hasil_access (id, access_token, is_active) VALUES (1, ?, 1)");
        $stIns->execute([$newToken]);
        $accessCfg = [
            'id' => 1,
            'access_token' => $newToken,
            'device_id' => null,
            'device_info' => null,
            'bound_at' => null,
            'last_seen_at' => null,
            'is_active' => 1,
        ];
    }
} catch (Throwable $e) {
    http_response_code(500);
    exit('Gagal menyiapkan modul Rekap Hasil: ' . htmlspecialchars($e->getMessage()));
}
}

// --------------------------------------------------------------------------
// CSRF
// --------------------------------------------------------------------------
if (empty($_SESSION['rekap_hasil_csrf'])) $_SESSION['rekap_hasil_csrf'] = rhToken(24);
$csrf = (string)$_SESSION['rekap_hasil_csrf'];

// --------------------------------------------------------------------------
// Device cookie: identitas browser/perangkat untuk public link.
// --------------------------------------------------------------------------
$deviceCookieName = 'masskenshi_rekap_device';
$publicTokenCookieName = 'masskenshi_rekap_access';
$deviceId = trim((string)($_COOKIE[$deviceCookieName] ?? ''));
if ($deviceId === '' || !preg_match('/^[a-f0-9]{64}$/', $deviceId)) {
    $deviceId = rhToken();
    rhCookie($deviceCookieName, $deviceId, 365 * 24 * 3600);
}

// --------------------------------------------------------------------------
// Admin actions
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_action'])) {
    if (!$isAdmin) rhJson(['status' => 'error', 'message' => 'Akses admin diperlukan.'], 403);
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) rhJson(['status' => 'error', 'message' => 'CSRF tidak valid.'], 403);

    $action = (string)$_POST['admin_action'];
    try {
        if ($action === 'rotate_link') {
            $newToken = rhToken();
            $st = $pdo->prepare("UPDATE rekap_hasil_access SET access_token=?, device_id=NULL, device_info=NULL, bound_at=NULL, last_seen_at=NULL, is_active=1 WHERE id=1");
            $st->execute([$newToken]);
            rhJson(['status' => 'success', 'message' => 'Link baru dibuat dan perangkat lama dilepas.', 'token' => $newToken]);
        }
        if ($action === 'toggle_active') {
            $newStatus = ((int)($_POST['is_active'] ?? 0) === 1) ? 1 : 0;
            $st = $pdo->prepare("UPDATE rekap_hasil_access SET is_active=? WHERE id=1");
            $st->execute([$newStatus]);
            rhJson(['status' => 'success', 'message' => $newStatus ? 'Link diaktifkan.' : 'Link dinonaktifkan.', 'is_active' => $newStatus]);
        }
        rhJson(['status' => 'error', 'message' => 'Aksi admin tidak dikenal.'], 400);
    } catch (Throwable $e) {
        rhJson(['status' => 'error', 'message' => 'Gagal: ' . $e->getMessage()], 500);
    }
}

// Refresh config after possible external changes.
if (!$isDirectOfficial) {
    $stCfg = $pdo->query("SELECT * FROM rekap_hasil_access WHERE id=1 LIMIT 1");
    $accessCfg = $stCfg->fetch(PDO::FETCH_ASSOC) ?: $accessCfg;
}

// --------------------------------------------------------------------------
// Public access: token + one device binding.
// Admin bypasses this entirely.
// --------------------------------------------------------------------------
$publicAuthorized = false;
$accessError = '';
$tokenFromUrl = trim((string)($_GET['akses'] ?? ''));
$tokenFromCookie = trim((string)($_COOKIE[$publicTokenCookieName] ?? ''));
$presentedToken = $tokenFromUrl !== '' ? $tokenFromUrl : $tokenFromCookie;

// MODE TAMPILAN:
// - rekap_hasil.php normal + session Admin = mode Admin.
// - rekap_hasil_panitia.php = tanpa login/sidebar Admin, checkbox pelaporan AKTIF.
// - rekap_hasil_official.php = tanpa login/sidebar Admin, BENAR-BENAR READ ONLY.
// - Link token lama (?akses=...) tetap kompatibel sebagai Portal Panitia.
$isAdminView = $isAdmin && !$isDirectPanitia && !$isDirectOfficial && $tokenFromUrl === '';
$isOfficialView = $isDirectOfficial;
// Court asal navigasi, terpisah dari filter Court pada Rekap.
$returnCourtV32 = 0;
if ($isOfficialView) {
    $rawReturnCourtV32 = $_GET['return_court'] ?? '';
    if (is_string($rawReturnCourtV32) && preg_match('/^[1-9][0-9]{0,8}$/D', $rawReturnCourtV32)) {
        $candidateV32 = (int)$rawReturnCourtV32;
        if ($candidateV32 <= $jumlahCourtRekap) $returnCourtV32 = $candidateV32;
    }
}
$returnOfficialUrlV32 = 'urutanmain_official.php' . ($returnCourtV32 > 0 ? '?court='.$returnCourtV32 : '');
$isPanitiaView = !$isAdminView && !$isOfficialView;
$canToggleReport = $isAdminView || $isPanitiaView;

if ($isDirectOfficial) {
    // Official / Manager memang publik dan benar-benar READ ONLY.
    // Karena tidak memiliki aksi tulis, gateway Official boleh dibuka langsung tanpa token.
    $publicAuthorized = true;
} elseif ($isAdmin) {
    $publicAuthorized = true;
} else {
    // PANITIA WAJIB melewati token + binding satu perangkat.
    // Ini juga berlaku saat halaman dibuka melalui rekap_hasil_panitia.php.
    if ((int)($accessCfg['is_active'] ?? 0) !== 1) {
        $accessError = 'Akses Rekap Hasil sedang dinonaktifkan oleh Admin.';
    } elseif ($presentedToken === '' || !hash_equals((string)$accessCfg['access_token'], $presentedToken)) {
        $accessError = 'Link akses tidak valid atau sudah diganti oleh Admin.';
    } else {
        $boundDevice = trim((string)($accessCfg['device_id'] ?? ''));
        if ($boundDevice === '') {
            // Perangkat pertama mengklaim link.
            $ua = substr(rhClean((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Perangkat Panitia')), 0, 500);
            $st = $pdo->prepare("UPDATE rekap_hasil_access SET device_id=?, device_info=?, bound_at=NOW(), last_seen_at=NOW() WHERE id=1 AND (device_id IS NULL OR device_id='')");
            $st->execute([$deviceId, $ua]);
            $boundDevice = $deviceId;
        }

        if (!hash_equals($boundDevice, $deviceId)) {
            $accessError = 'Link ini sudah terikat pada perangkat Panitia lain. Hubungi Admin untuk membuat link baru.';
        } else {
            $publicAuthorized = true;
            rhCookie($publicTokenCookieName, (string)$accessCfg['access_token'], 30 * 24 * 3600);
            try {
                $st = $pdo->prepare("UPDATE rekap_hasil_access SET last_seen_at=NOW() WHERE id=1 AND device_id=?");
                $st->execute([$deviceId]);
            } catch (Throwable $e) {}
        }
    }
}

// Jika token baru datang lewat URL dan akses sukses, bersihkan token dari address bar.
if (!$isAdmin && !$isDirectOfficial && $publicAuthorized && $tokenFromUrl !== '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $qs = $_GET;
    unset($qs['akses']);
    $target = basename($_SERVER['PHP_SELF']);
    if (!empty($qs)) $target .= '?' . http_build_query($qs);
    header('Location: ' . $target);
    exit;
}

// --------------------------------------------------------------------------
// API checkbox report. Hanya admin atau public device yang sah.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_report') {
    if (!$publicAuthorized) rhJson(['status' => 'error', 'message' => $accessError ?: 'Akses ditolak.'], 403);
    if (!$canToggleReport) rhJson(['status' => 'error', 'message' => 'Mode Official / Manager bersifat read only. Status pelaporan tidak dapat diubah.'], 403);
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) rhJson(['status' => 'error', 'message' => 'CSRF tidak valid.'], 403);

    $rundownId = (int)($_POST['rundown_id'] ?? 0);
    $reported = ((int)($_POST['reported'] ?? 0) === 1) ? 1 : 0;
    $reportedBy = rhClean((string)($_POST['reported_by'] ?? ''));
    if ($reportedBy === '') $reportedBy = $isAdminView ? 'ADMIN' : 'PANITIA';
    $reportedBy = function_exists('mb_substr') ? mb_substr($reportedBy, 0, 150, 'UTF-8') : substr($reportedBy, 0, 150);

    if ($rundownId <= 0) rhJson(['status' => 'error', 'message' => 'ID partai tidak valid.'], 400);

    // Cek partai dan pastikan bukan BYE.
    $st = $pdo->prepare("SELECT * FROM rundown_detail WHERE id=? LIMIT 1");
    $st->execute([$rundownId]);
    $rdCheck = $st->fetch(PDO::FETCH_ASSOC);
    if (!$rdCheck) rhJson(['status' => 'error', 'message' => 'Partai tidak ditemukan.'], 404);
    if (rhContainsBye($rdCheck['atlet_merah'] ?? '') || rhContainsBye($rdCheck['atlet_putih'] ?? '') || rhContainsBye($rdCheck['kontingen_merah'] ?? '') || rhContainsBye($rdCheck['kontingen_putih'] ?? '')) {
        rhJson(['status' => 'error', 'message' => 'Partai BYE tidak perlu dilaporkan.'], 409);
    }

    // Backend guard V8: gunakan sumber hasil yang SAMA dengan yang dipakai tampilan Rekap/Bagan.
    // Tujuannya: jika hasil sudah terlihat di layar, checkbox tidak boleh ditolak hanya karena
    // rundown_id lama/baru berbeda. Tetap READ ONLY terhadap scoring; blok ini hanya SELECT.
    if ($reported === 1) {
        $jenisCheck = strtolower(rhClean((string)($rdCheck['jenis_lomba'] ?? '')));
        if ($jenisCheck === '') {
            try {
                $stJenis = $pdo->prepare("SELECT jenis_lomba FROM master_kelas WHERE id=? LIMIT 1");
                $stJenis->execute([(int)($rdCheck['master_kelas_id'] ?? 0)]);
                $jenisCheck = strtolower(rhClean((string)$stJenis->fetchColumn()));
            } catch (Throwable $e) {}
        }

        $merahCheck = rhClean((string)($rdCheck['atlet_merah'] ?? ''));
        $putihCheck = rhClean((string)($rdCheck['atlet_putih'] ?? ''));
        $redActualCheck = rhIsActualParticipant($merahCheck);
        $whiteActualCheck = rhIsActualParticipant($putihCheck);
        $unresolvedCheck = rhIsPlaceholder($merahCheck) || rhIsPlaceholder($putihCheck);
        $kelasCheck = (int)($rdCheck['master_kelas_id'] ?? 0);
        $gk = rhGameKey($rdCheck['keterangan_partai'] ?? '');
        $gameNoCheck = rhGameNo($rdCheck['keterangan_partai'] ?? '');
        $urutanCheck = max(0, (int)($rdCheck['urutan'] ?? 0));
        $isFinishedCheck = false;

        // V10 ANTI GHOST SCORE: current assignment harus berstatus DONE. Skor G-x saja tidak cukup.
        $playedByAssignmentCheck = false;
        try {
            $stAsg = $pdo->prepare("SELECT status,started_at,finished_at FROM panitera_assignment_state WHERE rundown_id=? AND court_id=? LIMIT 1");
            $stAsg->execute([$rundownId,(int)($rdCheck['court']??0)]);
            if ($as=$stAsg->fetch(PDO::FETCH_ASSOC)) {
                $playedByAssignmentCheck = (strtolower(trim((string)($as['status']??'')))==='done');
            }
        } catch (Throwable $e) {}

        // V10: jika session current untuk rundown ini masih 0-0 tanpa pemenang,
        // itu bukti kuat bahwa skor kelas+G-x yang ada adalah skor lama/stale.
        if ($playedByAssignmentCheck && $jenisCheck === 'randori') {
            try {
                $stSesNow = $pdo->prepare("SELECT total_nilai_merah,total_nilai_putih,pemenang FROM session_matras WHERE peserta_id=? AND court_id=? AND is_randori=1 LIMIT 1");
                $stSesNow->execute([$rundownId,(int)($rdCheck['court']??0)]);
                if ($sn=$stSesNow->fetch(PDO::FETCH_ASSOC)) {
                    $pwNow=strtolower(trim((string)($sn['pemenang']??'')));
                    $zeroNow=abs((float)($sn['total_nilai_merah']??0))<0.0001 && abs((float)($sn['total_nilai_putih']??0))<0.0001;
                    if ($zeroNow && !in_array($pwNow,['merah','putih','imbang'],true)) $playedByAssignmentCheck=false;
                }
            } catch (Throwable $e) {}
        }

        if (!$unresolvedCheck && $jenisCheck === 'randori') {
            if (!$playedByAssignmentCheck) {
                rhJson(['status'=>'error','message'=>'Partai belum berstatus SELESAI pada Panitera. Skor lama/stale pada G-x diabaikan.'],409);
            }
            // 1) Sumber utama yang sama dengan bagan: log_skor_bagan kelas + G-x.
            if ($gk !== '') {
                try {
                    $stFin = $pdo->prepare("SELECT skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id=? AND UPPER(match_id)=UPPER(?) LIMIT 1");
                    $stFin->execute([$kelasCheck, $gk]);
                    $sc = $stFin->fetch(PDO::FETCH_ASSOC);
                    $isFinishedCheck = $sc && $sc['skor_merah'] !== null && $sc['skor_putih'] !== null;
                } catch (Throwable $e) {}
            }

            // 2) Fallback hasil_drawing, mengikuti writer input_penilaian lama.
            if (!$isFinishedCheck) {
                try {
                    $candidates = [];
                    if ($rundownId > 0) {
                        $stHd = $pdo->prepare("SELECT skor_merah,skor_putih,status FROM hasil_drawing WHERE id=? AND kelas_id=? LIMIT 1");
                        $stHd->execute([$rundownId, $kelasCheck]);
                        if ($x = $stHd->fetch(PDO::FETCH_ASSOC)) $candidates[] = $x;
                    }
                    foreach (array_unique(array_filter([$urutanCheck, $gameNoCheck])) as $nom) {
                        $stHd = $pdo->prepare("SELECT skor_merah,skor_putih,status FROM hasil_drawing WHERE kelas_id=? AND nomor_undian=? ORDER BY updated_at DESC,id DESC LIMIT 1");
                        $stHd->execute([$kelasCheck, $nom]);
                        if ($x = $stHd->fetch(PDO::FETCH_ASSOC)) $candidates[] = $x;
                    }
                    foreach ($candidates as $x) {
                        if (strtolower(trim((string)($x['status'] ?? ''))) === 'selesai'
                            && $x['skor_merah'] !== null && $x['skor_putih'] !== null) {
                            $isFinishedCheck = true;
                            break;
                        }
                    }
                } catch (Throwable $e) {}
            }

            // 3) Fallback session yang sudah memiliki keputusan pemenang.
            if (!$isFinishedCheck) {
                try {
                    $stSes = $pdo->prepare("SELECT total_nilai_merah,total_nilai_putih,pemenang FROM session_matras WHERE peserta_id=? AND is_randori=1 LIMIT 1");
                    $stSes->execute([$rundownId]);
                    if ($ss = $stSes->fetch(PDO::FETCH_ASSOC)) {
                        $pw = strtolower(trim((string)($ss['pemenang'] ?? '')));
                        $isFinishedCheck = in_array($pw, ['merah','putih','imbang'], true);
                    }
                } catch (Throwable $e) {}
            }
        } elseif (!$unresolvedCheck) {
            // EMBU: sumber final current rundown.
            $finalCount = 0;
            try {
                $stFin = $pdo->prepare("SELECT COUNT(DISTINCT sudut) FROM penilaian_embu_disahkan WHERE peserta_id=?");
                $stFin->execute([$rundownId]);
                $finalCount = (int)$stFin->fetchColumn();
            } catch (Throwable $e) {}

            // Winner resmi Embu: current rundown dahulu, kemudian trace kelas + G-x.
            $officialWinner = '';
            $hasHasilEmbu = false;
            try {
                $stFin = $pdo->prepare("SELECT pemenang FROM hasil_embu WHERE peserta_id=? ORDER BY id DESC LIMIT 1");
                $stFin->execute([$rundownId]);
                $heWin = $stFin->fetchColumn();
                if ($heWin !== false) {
                    $hasHasilEmbu = true;
                    $pw = strtolower(trim((string)$heWin));
                    if (in_array($pw, ['merah','putih','imbang'], true)) $officialWinner = $pw;
                }
            } catch (Throwable $e) {}

            if ($officialWinner === '' && $gk !== '') {
                try {
                    $stTrace = $pdo->prepare("\n                        SELECT he.pemenang, rd.keterangan_partai\n                        FROM hasil_embu he\n                        INNER JOIN rundown_detail rd ON rd.id=he.peserta_id\n                        WHERE he.kelas_id=? AND rd.master_kelas_id=?\n                        ORDER BY he.id DESC\n                    ");
                    $stTrace->execute([$kelasCheck, $kelasCheck]);
                    foreach ($stTrace->fetchAll(PDO::FETCH_ASSOC) as $tr) {
                        if (rhGameKey((string)($tr['keterangan_partai'] ?? '')) !== $gk) continue;
                        $pw = strtolower(trim((string)($tr['pemenang'] ?? '')));
                        if (in_array($pw, ['merah','putih','imbang'], true)) {
                            $officialWinner = $pw;
                            $hasHasilEmbu = true;
                            break;
                        }
                    }
                } catch (Throwable $e) {}
            }

            // Sumber yang sama dengan drawing_bagan: log_skor_bagan kelas + G-x.
            $baganHasBothScores = false;
            $baganScoresDifferent = false;
            if ($gk !== '') {
                try {
                    $stBagan = $pdo->prepare("SELECT skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id=? AND UPPER(match_id)=UPPER(?) LIMIT 1");
                    $stBagan->execute([$kelasCheck, $gk]);
                    if ($bs = $stBagan->fetch(PDO::FETCH_ASSOC)) {
                        if ($bs['skor_merah'] !== null && $bs['skor_putih'] !== null) {
                            $baganHasBothScores = true;
                            $baganScoresDifferent = ((float)$bs['skor_merah'] != (float)$bs['skor_putih']);
                        }
                    }
                } catch (Throwable $e) {}
            }

            // Untuk skor berbeda, bagan sudah cukup menjadi hasil final.
            // Untuk skor sama, wajib ada keputusan resmi tie-break merah/putih/imbang dari hasil_embu/session.
            if ($redActualCheck && $whiteActualCheck) {
                $isFinishedCheck = ($finalCount >= 2)
                    || in_array($officialWinner, ['merah','putih'], true)
                    || ($playedByAssignmentCheck && $baganHasBothScores && $baganScoresDifferent);
            } elseif ($redActualCheck || $whiteActualCheck) {
                $isFinishedCheck = ($finalCount >= 1) || $hasHasilEmbu || ($playedByAssignmentCheck && $baganHasBothScores);
            }

            // Session fallback untuk hasil Embu yang baru saja dipublish.
            if (!$isFinishedCheck) {
                try {
                    $stSes = $pdo->prepare("SELECT total_nilai_merah,total_nilai_putih,pemenang FROM session_matras WHERE peserta_id=? AND is_randori=0 LIMIT 1");
                    $stSes->execute([$rundownId]);
                    if ($ss = $stSes->fetch(PDO::FETCH_ASSOC)) {
                        $pw = strtolower(trim((string)($ss['pemenang'] ?? '')));
                        if (in_array($pw, ['merah','putih'], true)) $isFinishedCheck = true;
                    }
                } catch (Throwable $e) {}
            }
        }

        if (!$isFinishedCheck) {
            rhJson(['status' => 'error', 'message' => 'Partai belum memiliki hasil resmi yang cocok dengan pertandingan yang benar-benar dimainkan.'], 409);
        }
    }

    try {
        $st = $pdo->prepare("\n            INSERT INTO rekap_pelaporan_hasil (rundown_id,status_lapor,reported_at,reported_by)\n            VALUES (?, ?, IF(?=1,NOW(),NULL), IF(?=1,?,NULL))\n            ON DUPLICATE KEY UPDATE\n                status_lapor=VALUES(status_lapor),\n                reported_at=VALUES(reported_at),\n                reported_by=VALUES(reported_by)\n        ");
        $st->execute([$rundownId, $reported, $reported, $reported, $reportedBy]);

        $st = $pdo->prepare("SELECT * FROM rekap_pelaporan_hasil WHERE rundown_id=? LIMIT 1");
        $st->execute([$rundownId]);
        $saved = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        rhJson([
            'status' => 'success',
            'message' => $reported ? 'Ditandai SUDAH DILAPORKAN.' : 'Dikembalikan menjadi BELUM DILAPORKAN.',
            'item' => $saved,
        ]);
    } catch (Throwable $e) {
        rhJson(['status' => 'error', 'message' => 'Gagal menyimpan status pelaporan: ' . $e->getMessage()], 500);
    }
}

// --------------------------------------------------------------------------
// Jika tidak sah, tampilkan halaman penolakan yang ramah.
// --------------------------------------------------------------------------
if (!$publicAuthorized) {
    http_response_code(403);
    ?>
<!DOCTYPE html>
<html lang="id"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Akses Rekap Hasil</title><script src="https://cdn.tailwindcss.com"></script>
</head><body class="min-h-screen bg-slate-950 text-white flex items-center justify-center p-5">
<div class="w-full max-w-lg rounded-3xl border border-red-900/50 bg-slate-900 p-7 text-center shadow-2xl">
<div class="text-5xl mb-4">🔒</div>
<h1 class="text-xl font-black uppercase tracking-wide">Akses Rekap Hasil Ditolak</h1>
<p class="mt-3 text-sm leading-relaxed text-slate-400"><?= htmlspecialchars($accessError ?: 'Gunakan link resmi yang diberikan Admin.') ?></p>
<p class="mt-5 text-xs text-slate-500">Tidak ada password. Akses menggunakan link khusus yang dikunci ke satu perangkat Panitia.</p>
</div></body></html>
    <?php
    exit;
}

// --------------------------------------------------------------------------
// Load reference data.
// --------------------------------------------------------------------------
$kelasList = [];
$rundown = [];
$laporMap = [];
$scoreRandori = [];
$hasilDrawingById = [];
$hasilDrawingByClassNomor = [];
$sessionRandoriByRundown = [];
$sessionEmbuByRundown = [];
$hasilEmbu = [];
$hasilEmbuByGame = [];
$finalEmbu = [];
$assignmentMap = [];

try {
    $kelasList = $pdo->query("SELECT id,nama_kategori,jenis_lomba,sistem_pertandingan FROM master_kelas ORDER BY jenis_lomba DESC,nama_kategori ASC")->fetchAll(PDO::FETCH_ASSOC);

    $st = $pdo->query("\n        SELECT rd.*, mk.sistem_pertandingan\n        FROM rundown_detail rd\n        LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id\n        ORDER BY rd.master_kelas_id ASC, rd.hari ASC, rd.urutan ASC, rd.id ASC\n    ");
    $rundown = $st->fetchAll(PDO::FETCH_ASSOC);

    // V10 ANTI GHOST SCORE: status operasional current Court + rundown.
    // Untuk Randori, hanya status DONE yang mengizinkan skor kelas+G-x tampil sebagai hasil resmi.
    try {
        $rows = $pdo->query("
            SELECT rd.id AS rundown_id, rd.court,
                   COALESCE(ps.status,'queued') AS status, ps.started_at, ps.finished_at
            FROM rundown_detail rd
            LEFT JOIN panitera_assignment_state ps
                   ON ps.rundown_id=rd.id AND ps.court_id=rd.court
        ")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $ridA=(int)($r['rundown_id']??0);
            if ($ridA>0) $assignmentMap[$ridA]=$r;
        }
    } catch (Throwable $e) {}

    try {
        // Sumber utama skor Randori. Normalisasi G-01 / G1 / G-1 menjadi G-1.
        $rows = $pdo->query("SELECT kelas_id,match_id,skor_merah,skor_putih FROM log_skor_bagan")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $kid = (int)($r['kelas_id'] ?? 0);
            $rawMatch = trim((string)($r['match_id'] ?? ''));
            $g = rhGameNo($rawMatch);
            $key = $g > 0 ? ('G-' . $g) : strtoupper($rawMatch);
            if ($kid > 0 && $key !== '') $scoreRandori[$kid][$key] = $r;
        }
    } catch (Throwable $e) {}

    try {
        // Fallback READ ONLY untuk kompatibilitas input_penilaian versi lama.
        // Scoring Randori juga menulis skor ke hasil_drawing. Tidak ada UPDATE di sini.
        $rows = $pdo->query("SELECT id,kelas_id,nomor_undian,status,skor_merah,skor_putih,updated_at FROM hasil_drawing ORDER BY updated_at DESC,id DESC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $hid = (int)($r['id'] ?? 0);
            $kid = (int)($r['kelas_id'] ?? 0);
            $nom = (int)($r['nomor_undian'] ?? 0);
            if ($hid > 0 && !isset($hasilDrawingById[$hid])) $hasilDrawingById[$hid] = $r;
            if ($kid > 0 && $nom > 0 && !isset($hasilDrawingByClassNomor[$kid][$nom])) {
                $hasilDrawingByClassNomor[$kid][$nom] = $r;
            }
        }
    } catch (Throwable $e) {}

    try {
        // Fallback terakhir untuk partai Randori yang masih tersimpan di session_matras.
        // Hanya SELECT; tidak mengubah state pertandingan.
        $rows = $pdo->query("SELECT peserta_id,total_nilai_merah,total_nilai_putih,pemenang,is_randori,is_published,updated_at FROM session_matras WHERE is_randori=1")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $rid = (int)($r['peserta_id'] ?? 0);
            if ($rid > 0) $sessionRandoriByRundown[$rid] = $r;
        }
    } catch (Throwable $e) {}

    try {
        // Fallback READ ONLY Embu untuk hasil yang baru saja disahkan/dipublish.
        $rows = $pdo->query("SELECT peserta_id,total_nilai_merah,total_nilai_putih,pemenang,is_randori,is_published,updated_at FROM session_matras WHERE is_randori=0")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $rid = (int)($r['peserta_id'] ?? 0);
            if ($rid > 0) $sessionEmbuByRundown[$rid] = $r;
        }
    } catch (Throwable $e) {}

    try {
        $rows = $pdo->query("SELECT * FROM hasil_embu ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $pid = (int)$r['peserta_id'];
            if (!isset($hasilEmbu[$pid])) $hasilEmbu[$pid] = $r;
        }

        // V8: map keputusan Embu juga berdasarkan kelas + G-x, sama seperti drawing_bagan.
        // Ini membuat winner/tie-break tetap terlacak bila rundown_id pernah berubah setelah re-layout.
        $rowsByGame = $pdo->query("
            SELECT he.*, rd.master_kelas_id AS rd_kelas_id, rd.keterangan_partai
            FROM hasil_embu he
            INNER JOIN rundown_detail rd ON rd.id = he.peserta_id
            ORDER BY he.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rowsByGame as $r) {
            $kid = (int)($r['kelas_id'] ?? $r['rd_kelas_id'] ?? 0);
            $gk = rhGameKey((string)($r['keterangan_partai'] ?? ''));
            if ($kid > 0 && $gk !== '' && !isset($hasilEmbuByGame[$kid][$gk])) {
                $hasilEmbuByGame[$kid][$gk] = $r;
            }
        }
    } catch (Throwable $e) {}

    try {
        $rows = $pdo->query("SELECT * FROM penilaian_embu_disahkan ORDER BY disahkan_at DESC,id DESC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $pid = (int)$r['peserta_id'];
            $side = strtolower((string)$r['sudut']);
            if (!isset($finalEmbu[$pid][$side])) $finalEmbu[$pid][$side] = $r;
        }
    } catch (Throwable $e) {}

    $rows = $pdo->query("SELECT * FROM rekap_pelaporan_hasil")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) $laporMap[(int)$r['rundown_id']] = $r;
} catch (Throwable $e) {
    $loadError = $e->getMessage();
}

$kelasMeta = [];
foreach ($kelasList as $k) $kelasMeta[(int)$k['id']] = $k;

// --------------------------------------------------------------------------
// Derive canonical rows without copying scoring data.
// --------------------------------------------------------------------------
$rowsDerived = [];
foreach ($rundown as $rd) {
    $rid = (int)$rd['id'];
    $kelasId = (int)$rd['master_kelas_id'];
    $jenis = strtolower(rhClean((string)($rd['jenis_lomba'] ?? ($kelasMeta[$kelasId]['jenis_lomba'] ?? ''))));
    $gameNo = rhGameNo($rd['keterangan_partai'] ?? '');
    $gameKey = $gameNo > 0 ? 'G-' . $gameNo : ('P-' . (int)$rd['urutan']);
    $merah = rhClean((string)($rd['atlet_merah'] ?? '-'));
    $putih = rhClean((string)($rd['atlet_putih'] ?? '-'));
    $km = rhClean((string)($rd['kontingen_merah'] ?? ''));
    $kp = rhClean((string)($rd['kontingen_putih'] ?? ''));

    // V16: placeholder legacy PASANGAN #1234 diganti nama kedua atlet dari hasil_drawing.
    if (preg_match('/\bPASANGAN\s*#\s*\d+\b/i', $merah)) {
        $merahResolved = rhResolvePairPlaceholder($pdo, $rd, $merah);
        if ($merahResolved !== $merah) $merah = $merahResolved;
    }
    if (preg_match('/\bPASANGAN\s*#\s*\d+\b/i', $putih)) {
        $putihResolved = rhResolvePairPlaceholder($pdo, $rd, $putih);
        if ($putihResolved !== $putih) $putih = $putihResolved;
    }

    // V11: Embu Pool adalah penampilan individual/regu untuk memperoleh nilai.
    // Bukan pertandingan head-to-head merah vs putih.
    $isEmbuPoolRow = rhIsEmbuPoolRow($rd, $jenis);
    $isEmbuSoloDisplayRow = rhIsEmbuSoloDisplayRow($rd, $jenis);

    $isBye = rhContainsBye($merah) || rhContainsBye($putih) || rhContainsBye($km) || rhContainsBye($kp);
    $redActual = rhIsActualParticipant($merah);
    $whiteActual = rhIsActualParticipant($putih);
    $unresolved = rhIsPlaceholder($merah) || rhIsPlaceholder($putih);

    // V10: bedakan "ada skor G-x" dengan "rundown current sudah selesai".
    $asg = $assignmentMap[$rid] ?? null;
    $assignmentStatus = strtolower(trim((string)($asg['status'] ?? 'queued')));
    $assignmentStarted = trim((string)($asg['started_at'] ?? ''));
    $assignmentFinished = trim((string)($asg['finished_at'] ?? ''));
    $playedByAssignment = ($assignmentStatus === 'done');
    // Bila session current eksplisit masih 0-0 tanpa pemenang, abaikan skor G-x lama walaupun status
    // pernah terlanjur DONE oleh auto-sync versi lama. Historical DONE tanpa session current tetap kompatibel.
    $ssCurrentRandori = $sessionRandoriByRundown[$rid] ?? null;
    if ($playedByAssignment && $jenis === 'randori' && $ssCurrentRandori) {
        $pwCurrent = strtolower(trim((string)($ssCurrentRandori['pemenang'] ?? '')));
        $zeroCurrent = abs((float)($ssCurrentRandori['total_nilai_merah'] ?? 0)) < 0.0001
            && abs((float)($ssCurrentRandori['total_nilai_putih'] ?? 0)) < 0.0001;
        if ($zeroCurrent && !in_array($pwCurrent, ['merah','putih','imbang'], true)) {
            $playedByAssignment = false;
        }
    }

    $state = 'waiting';
    $scoreM = null;
    $scoreP = null;
    $winnerSide = '';
    $winnerName = '-';
    $finishedAt = null;

    // V18 ranking metrics (read-only).
    $rankingHasScore = false;
    $rankingScore = null;
    $rankingActiveK = 0.0;
    $rankingActiveT = 0.0;
    $rankingChiefK = 0.0;
    $rankingChiefT = 0.0;
    $rankingMetricsAvailable = false; // V25

    if ($isBye) {
        $state = 'bye';
    } elseif ($unresolved) {
        $state = 'waiting';
    } elseif ($jenis === 'randori') {
        // V10: log skor kelas+G-x dapat tertinggal dari susunan lama.
        // Jangan tampilkan sebagai hasil jika rundown current belum berstatus DONE pada Panitera.
        if (!$playedByAssignment) {
            $state = 'waiting';
        } else {
        // 1) Sumber utama: log_skor_bagan berdasarkan kelas + G-x.
        $sc = $scoreRandori[$kelasId][$gameKey] ?? null;
        $scoreSource = $sc ? 'log_skor_bagan' : '';

        // 2) Fallback: hasil_drawing. Writer lama menyimpan menggunakan
        //    (kelas_id + nomor_undian=rundown.urutan) ATAU id=rundown_id.
        //    Kita membaca dengan pola yang sama agar skor lama tetap ditemukan.
        if (!$sc) {
            $hd = $hasilDrawingById[$rid] ?? null;
            if ($hd && (int)($hd['kelas_id'] ?? 0) !== $kelasId) $hd = null;

            if (!$hd) {
                $u = max(0, (int)($rd['urutan'] ?? 0));
                if ($u > 0) $hd = $hasilDrawingByClassNomor[$kelasId][$u] ?? null;
            }
            if (!$hd && $gameNo > 0) {
                // Kompatibilitas tambahan untuk instalasi yang pernah memakai G-x sebagai nomor_undian.
                $hd = $hasilDrawingByClassNomor[$kelasId][$gameNo] ?? null;
            }

            if ($hd && strtolower(trim((string)($hd['status'] ?? ''))) === 'selesai') {
                $sc = [
                    'skor_merah' => $hd['skor_merah'] ?? null,
                    'skor_putih' => $hd['skor_putih'] ?? null,
                ];
                $scoreSource = 'hasil_drawing';
            }
        }

        // 3) Fallback terakhir: session_matras HANYA jika session sudah mempunyai
        //    pemenang resmi. Reset Nilai & Medali mempertahankan baris session_matras
        //    tetapi mengosongkan pemenang dan skor menjadi 0-0. Baris reset tersebut
        //    BUKAN hasil pertandingan dan tidak boleh dibaca sebagai IMBANG/SELESAI.
        if (!$sc) {
            $ss = $sessionRandoriByRundown[$rid] ?? null;
            if ($ss) {
                $pSes = strtolower(trim((string)($ss['pemenang'] ?? '')));
                if (in_array($pSes, ['merah','putih'], true)) {
                    $sc = [
                        'skor_merah' => $ss['total_nilai_merah'] ?? null,
                        'skor_putih' => $ss['total_nilai_putih'] ?? null,
                    ];
                    $scoreSource = 'session_matras';
                    $winnerSide = $pSes;
                }
            }
        }

        if ($sc && array_key_exists('skor_merah', $sc) && array_key_exists('skor_putih', $sc)
            && $sc['skor_merah'] !== null && $sc['skor_putih'] !== null) {
            $scoreM = (float)$sc['skor_merah'];
            $scoreP = (float)$sc['skor_putih'];
            $state = 'finished';
            if ($winnerSide === '') {
                if ($scoreM > $scoreP) $winnerSide = 'merah';
                elseif ($scoreP > $scoreM) $winnerSide = 'putih';
                else $winnerSide = 'imbang';
            }
            $winnerName = rhWinnerName($winnerSide, $merah, $putih);
        }
        } // end V10 Panitera DONE gate Randori
    } else {
        // EMBU - Refresh hasil READ ONLY.
        // Penting: drawing_bagan.php juga membaca log_skor_bagan berdasarkan kelas + G-x.
        // Karena rundown_id dapat berubah setelah generate/re-layout jadwal, jangan bergantung
        // hanya pada hasil_embu/penilaian_embu_disahkan yang terikat ke rundown_id lama.
        $he = $hasilEmbu[$rid] ?? ($hasilEmbuByGame[$kelasId][$gameKey] ?? null);
        $fr = $finalEmbu[$rid]['merah'] ?? null;
        $fp = $finalEmbu[$rid]['putih'] ?? null;
        $baganEmbu = $scoreRandori[$kelasId][$gameKey] ?? null;
        $ssEmbu = $sessionEmbuByRundown[$rid] ?? null;
        // Bukti final Embu yang terikat langsung ke current rundown tetap diterima.
        // Fallback kelas+G-x tidak dipakai bila partai current belum pernah dimulai.
        $currentEmbuEvidence = (bool)($fr || $fp || ($hasilEmbu[$rid] ?? null) || $ssEmbu);
        if (!$playedByAssignment && !$currentEmbuEvidence) {
            $baganEmbu = null;
            if (!isset($hasilEmbu[$rid])) $he = null;
        }

        // 1) Snapshot final per sudut (paling spesifik terhadap rundown aktif).
        if ($fr && array_key_exists('total_nilai', $fr)) $scoreM = (float)$fr['total_nilai'];
        if ($fp && array_key_exists('total_nilai', $fp)) $scoreP = (float)$fp['total_nilai'];

        // 2) hasil_embu: sumber winner/tie-break resmi dan agregat nilai.
        if ($he) {
            $pDb = strtolower(rhClean((string)($he['pemenang'] ?? '')));
            if (in_array($pDb, ['merah','putih','imbang'], true)) $winnerSide = $pDb;

            if ($scoreM === null && array_key_exists('total_nilai_merah', $he)) {
                $v = $he['total_nilai_merah'];
                if ($v !== null && $v !== '') $scoreM = (float)$v;
            }
            if ($scoreP === null && array_key_exists('total_nilai_putih', $he)) {
                $v = $he['total_nilai_putih'];
                if ($v !== null && $v !== '') $scoreP = (float)$v;
            }

            // Kompatibilitas Embu single / data lama yang hanya menyimpan total_nilai.
            if (array_key_exists('total_nilai', $he) && $he['total_nilai'] !== null && $he['total_nilai'] !== '') {
                $singleTotal = (float)$he['total_nilai'];
                if ($redActual && !$whiteActual && ($scoreM === null || $scoreM == 0.0)) $scoreM = $singleTotal;
                if ($whiteActual && !$redActual && ($scoreP === null || $scoreP == 0.0)) $scoreP = $singleTotal;
            }
        }

        // 3) Sumber yang sama dengan BAGAN: kelas_id + G-x.
        // Ini harus dibaca SEBELUM menentukan state. Pada V6 sumber ini baru dipakai setelah
        // state='finished', sehingga kasus seperti G-2 255.0 vs 243.0 di bagan tetap terlihat '-'.
        if ($baganEmbu) {
            if ($scoreM === null && array_key_exists('skor_merah', $baganEmbu) && $baganEmbu['skor_merah'] !== null) {
                $scoreM = (float)$baganEmbu['skor_merah'];
            }
            if ($scoreP === null && array_key_exists('skor_putih', $baganEmbu) && $baganEmbu['skor_putih'] !== null) {
                $scoreP = (float)$baganEmbu['skor_putih'];
            }
        }

        // 4) Session aktif/terakhir sebagai fallback tampilan terakhir.
        if ($ssEmbu) {
            if ($scoreM === null && $ssEmbu['total_nilai_merah'] !== null) $scoreM = (float)$ssEmbu['total_nilai_merah'];
            if ($scoreP === null && $ssEmbu['total_nilai_putih'] !== null) $scoreP = (float)$ssEmbu['total_nilai_putih'];
            if ($winnerSide === '') {
                $pSes = strtolower(rhClean((string)($ssEmbu['pemenang'] ?? '')));
                if (in_array($pSes, ['merah','putih','imbang'], true)) $winnerSide = $pSes;
            }
        }

        // Penentuan tampilan selesai:
        // - jejak final rundown aktif tetap diterima;
        // - ATAU log_skor_bagan kelas+G-x memiliki kedua nilai (sumber yang ditampilkan drawing_bagan).
        // Ini hanya state tampilan di Rekap Hasil, tidak UPDATE status database apa pun.
        $baganHasBothScores = $baganEmbu
            && array_key_exists('skor_merah', $baganEmbu)
            && array_key_exists('skor_putih', $baganEmbu)
            && $baganEmbu['skor_merah'] !== null
            && $baganEmbu['skor_putih'] !== null;

        if ($redActual && $whiteActual) {
            if (($fr && $fp) || in_array($winnerSide, ['merah','putih','imbang'], true) || $baganHasBothScores) {
                $state = 'finished';
            }
        } elseif ($redActual || $whiteActual) {
            if (($redActual && $fr) || ($whiteActual && $fp) || $he || $baganHasBothScores) {
                $state = 'finished';
            }
        }

        if ($state === 'finished') {
            if ($isEmbuSoloDisplayRow) {
                // V12 EMBU SINGLE-PERFORMANCE SYSTEM:
                // Pool, Non Pool Babak 1/2, dan 1 x Main adalah penampilan nilai.
                $winnerSide = '';
                $winnerName = '-';

                $rankSnapshotV18 = null;
                if ($redActual && !$whiteActual) {
                    $scoreP = null;
                    $rankingScore = $scoreM;
                    $rankSnapshotV18 = $fr;
                } elseif ($whiteActual && !$redActual) {
                    $scoreM = null;
                    $rankingScore = $scoreP;
                    $rankSnapshotV18 = $fp;
                } elseif ($scoreM !== null) {
                    $rankingScore = $scoreM;
                    $rankSnapshotV18 = $fr;
                } elseif ($scoreP !== null) {
                    $rankingScore = $scoreP;
                    $rankSnapshotV18 = $fp;
                }

                if ($rankingScore !== null) {
                    $rankingHasScore = true;

                    // V25 — samakan sumber rincian dengan hasil final.
                    // Prioritas 1: detail_juri pada penilaian_embu_disahkan.
                    // Prioritas 2: detail_juri resmi pada hasil_embu.
                    // Jangan tampilkan 0.00 bila detail sebenarnya tidak tersedia.
                    $detailMetricsV25 = '';
                    if (is_array($rankSnapshotV18)) {
                        $detailMetricsV25 = (string)($rankSnapshotV18['detail_juri'] ?? '');
                    }

                    if ($detailMetricsV25 === '' && is_array($he)) {
                        if ($redActual && !$whiteActual) {
                            $detailMetricsV25 = (string)(
                                $he['detail_juri_merah']
                                ?? $he['detail_juri']
                                ?? ''
                            );
                        } elseif ($whiteActual && !$redActual) {
                            $detailMetricsV25 = (string)(
                                $he['detail_juri_putih']
                                ?? $he['detail_juri']
                                ?? ''
                            );
                        } else {
                            $detailMetricsV25 = (string)(
                                $he['detail_juri']
                                ?? $he['detail_juri_merah']
                                ?? $he['detail_juri_putih']
                                ?? ''
                            );
                        }
                    }

                    if ($detailMetricsV25 !== '') {
                        $tmV18 = rhV18TieMetrics($detailMetricsV25);
                        $rankingActiveK = (float)($tmV18['active_k'] ?? 0);
                        $rankingActiveT = (float)($tmV18['active_t'] ?? 0);
                        $rankingChiefK = (float)($tmV18['chief_k'] ?? 0);
                        $rankingChiefT = (float)($tmV18['chief_t'] ?? 0);
                        $rankingMetricsAvailable = ((int)($tmV18['active_count'] ?? 0) > 0);
                    }

                    // V27 ANTI GHOST TOTAL:
                    // Untuk Embu Solo/Pool, skor historis/fallback tanpa rincian Wasit
                    // tidak boleh tampil sebagai hasil aktif maupun menghasilkan ranking.
                    if (!$rankingMetricsAvailable) {
                        $rankingHasScore = false;
                        $rankingScore = null;
                        if ($redActual && !$whiteActual) $scoreM = null;
                        if ($whiteActual && !$redActual) $scoreP = null;
                        if ($redActual && $whiteActual) {
                            $scoreM = null;
                            $scoreP = null;
                        }
                        $state = 'waiting';
                    }
                }
            } else {
                // Embu head-to-head/gugur tetap memakai winner merah/putih.
                if ($winnerSide === '' && $scoreM !== null && $scoreP !== null && $scoreM != $scoreP) {
                    $winnerSide = $scoreM > $scoreP ? 'merah' : 'putih';
                }

                if ($winnerSide !== '') $winnerName = rhWinnerName($winnerSide, $merah, $putih);
                elseif ($redActual && !$whiteActual) $winnerName = '-';
                elseif ($whiteActual && !$redActual) $winnerName = '-';
            }

            if ($fp && !empty($fp['disahkan_at'])) $finishedAt = $fp['disahkan_at'];
            elseif ($fr && !empty($fr['disahkan_at'])) $finishedAt = $fr['disahkan_at'];
        }
    }

    $lap = $laporMap[$rid] ?? null;
    $reported = $lap && (int)($lap['status_lapor'] ?? 0) === 1;

    $rowsDerived[] = [
        'rundown_id' => $rid,
        'kelas_id' => $kelasId,
        'nama_kategori' => (string)($rd['nama_kategori'] ?? ($kelasMeta[$kelasId]['nama_kategori'] ?? '-')),
        'jenis_lomba' => (string)($rd['jenis_lomba'] ?? '-'),
        'sistem' => (string)($rd['sistem_pertandingan'] ?? ($kelasMeta[$kelasId]['sistem_pertandingan'] ?? '-')),
        'court' => (int)($rd['court'] ?? 0),
        'hari' => (int)($rd['hari'] ?? 1),
        'urutan' => (int)($rd['urutan'] ?? 0),
        'game_no' => $gameNo,
        'game_key' => $gameKey,
        'stage' => rhStage($rd['keterangan_partai'] ?? ''),
        'keterangan_partai' => (string)($rd['keterangan_partai'] ?? ''),
        'merah' => $merah,
        'putih' => $putih,
        'kontingen_merah' => $km,
        'kontingen_putih' => $kp,
        'state' => $state,
        'score_m' => $scoreM,
        'score_p' => $scoreP,
        'winner' => $winnerName,
        'winner_side' => $winnerSide,
        'is_embu_pool' => $isEmbuPoolRow,
        'is_embu_solo_display' => $isEmbuSoloDisplayRow,
        'embu_system_kind' => rhNormalizedEmbuSystem($rd),
        'ranking_has_score' => $rankingHasScore,
        'ranking_score' => $rankingScore,
        'ranking_active_k' => $rankingActiveK,
        'ranking_active_t' => $rankingActiveT,
        'ranking_chief_k' => $rankingChiefK,
        'ranking_chief_t' => $rankingChiefT,
        'ranking_metrics_available' => $rankingMetricsAvailable,
        // V30: simpan rincian asli per rundown sebelum agregasi ranking.
        'display_active_k' => $rankingActiveK,
        'display_active_t' => $rankingActiveT,
        'display_chief_k' => $rankingChiefK,
        'display_chief_t' => $rankingChiefT,
        'display_metrics_available' => $rankingMetricsAvailable,
        'ranking_rank' => null,
        'ranking_tiebreak' => '',
        'ranking_cumulative' => false,
        'ranking_game1' => null,
        'ranking_game2' => null,
        'finished_at' => $finishedAt,
        'assignment_status' => $assignmentStatus,
        'assignment_started_at' => $assignmentStarted !== '' ? $assignmentStarted : null,
        'reported' => $reported,
        'reported_at' => $lap['reported_at'] ?? null,
        'reported_by' => $lap['reported_by'] ?? null,
    ];
}

// Sort per kelas then G-number.
usort($rowsDerived, function($a, $b) {
    $ka = [$a['nama_kategori'], $a['game_no'] ?: 9999, $a['hari'], $a['urutan'], $a['rundown_id']];
    $kb = [$b['nama_kategori'], $b['game_no'] ?: 9999, $b['hari'], $b['urutan'], $b['rundown_id']];
    return $ka <=> $kb;
});

// OFFICIAL HIDE BYE V1:
// Rekap Official/Manager hanya menampilkan partai yang benar-benar dimainkan.
// Semua matchup yang mengandung BYE (Atlet/Kontingen vs BYE, BYE vs Atlet/Kontingen,
// maupun BYE vs BYE) dikeluarkan dari dataset tampilan Official saja.
// Mode Panitia/Admin tetap mempertahankan data BYE seperti sebelumnya.
if ($isOfficialView) {
    $rowsDerived = array_values(array_filter($rowsDerived, static function(array $r): bool {
        return strtolower((string)($r['state'] ?? '')) !== 'bye';
    }));
}

// Overall stats (before filters).
$stats = ['total'=>0,'finished'=>0,'reported'=>0,'pending'=>0,'waiting'=>0,'bye'=>0];
foreach ($rowsDerived as $r) {
    if ($r['state'] === 'bye') { $stats['bye']++; continue; }
    $stats['total']++;
    if ($r['state'] === 'finished') {
        $stats['finished']++;
        if ($r['reported']) $stats['reported']++;
        else $stats['pending']++;
    } else {
        $stats['waiting']++;
    }
}

// Filters.
$filterKelas = (int)($_GET['kelas_id'] ?? 0);
$filterCourt = (int)($_GET['court'] ?? 0);
if ($filterCourt < 0 || $filterCourt > $jumlahCourtRekap) $filterCourt = 0;
$filterStatus = strtolower(trim((string)($_GET['status'] ?? 'all')));
$filterQ = rhClean((string)($_GET['q'] ?? ''));

$filtered = array_values(array_filter($rowsDerived, function($r) use ($filterKelas,$filterCourt,$filterStatus,$filterQ) {
    if ($filterKelas > 0 && (int)$r['kelas_id'] !== $filterKelas) return false;
    if ($filterCourt > 0 && (int)$r['court'] !== $filterCourt) return false;
    if ($filterStatus === 'reported' && !($r['state']==='finished' && $r['reported'])) return false;
    if ($filterStatus === 'pending' && !($r['state']==='finished' && !$r['reported'])) return false;
    if ($filterStatus === 'waiting' && $r['state'] !== 'waiting') return false;
    if ($filterStatus === 'bye' && $r['state'] !== 'bye') return false;
    if ($filterStatus === 'finished' && $r['state'] !== 'finished') return false;
    if ($filterQ !== '') {
        $hay = strtolower($r['nama_kategori'].' '.$r['game_key'].' '.$r['stage'].' '.$r['merah'].' '.$r['putih'].' '.$r['winner']);
        if (strpos($hay, strtolower($filterQ)) === false) return false;
    }
    return true;
}));

$groups = [];
foreach ($filtered as $r) {
    $key = (string)$r['kelas_id'];
    if (!isset($groups[$key])) $groups[$key] = ['meta'=>$r,'rows'=>[]];
    $groups[$key]['rows'][] = $r;
}

/* --------------------------------------------------------------------------
   V18 — RANKING TAMPILAN PER POOL/GAME
   - Jika satu section belum punya nilai sama sekali: urutan tampil asli.
   - Jika sudah ada nilai: peserta bernilai diranking, yang belum dinilai tetap
     di bawah sesuai urutan tampil.
   - GAME 2 Non Pool memakai akumulasi GAME 1 + GAME 2 (sesuai publish existing).
   -------------------------------------------------------------------------- */
foreach ($groups as &$groupV18) {
    $rowsV18 = $groupV18['rows'];
    if (!$rowsV18 || empty($groupV18['meta']['is_embu_solo_display'])) continue;

    $kindV18 = (string)($groupV18['meta']['embu_system_kind'] ?? '');

    // GAME 1 lookup untuk akumulasi GAME 2.
    $g1MapV18 = [];
    if ($kindV18 === 'non_pool') {
        foreach ($rowsV18 as $rx) {
            if (strtoupper(rhStageSectionLabel((string)$rx['stage'])) !== 'GAME 1') continue;
            if (empty($rx['ranking_has_score'])) continue;
            $g1MapV18[rhV18ParticipantKey($rx)] = [
                'score'=>(float)$rx['ranking_score'],
                'active_k'=>(float)($rx['ranking_active_k'] ?? 0),
                'active_t'=>(float)$rx['ranking_active_t'],
                'chief_k'=>(float)$rx['ranking_chief_k'],
                'chief_t'=>(float)$rx['ranking_chief_t'],
                'metrics_available'=>!empty($rx['ranking_metrics_available']),
            ];
        }
    }

    $sectionsV18 = [];
    $sectionOrderV18 = [];
    foreach ($rowsV18 as $rx) {
        $sec = rhStageSectionLabel((string)$rx['stage']);
        if ($sec === '') $sec = '__DEFAULT__';
        if (!isset($sectionsV18[$sec])) {
            $sectionsV18[$sec] = [];
            $sectionOrderV18[] = $sec;
        }

        // GAME 2 = ranking akhir kumulatif G1 + G2.
        if ($kindV18 === 'non_pool' && strtoupper($sec) === 'GAME 2' && !empty($rx['ranking_has_score'])) {
            $pk = rhV18ParticipantKey($rx);
            if (isset($g1MapV18[$pk])) {
                $g1 = $g1MapV18[$pk];
                $rx['ranking_game1'] = (float)$g1['score'];
                $rx['ranking_game2'] = (float)$rx['ranking_score'];
                $rx['ranking_score'] = (float)$g1['score'] + (float)$rx['ranking_score'];
                $rx['ranking_active_k'] = (float)($g1['active_k'] ?? 0) + (float)($rx['ranking_active_k'] ?? 0);
                $rx['ranking_active_t'] = (float)$g1['active_t'] + (float)$rx['ranking_active_t'];
                $rx['ranking_chief_k'] = (float)$g1['chief_k'] + (float)$rx['ranking_chief_k'];
                $rx['ranking_chief_t'] = (float)$g1['chief_t'] + (float)$rx['ranking_chief_t'];
                $rx['ranking_metrics_available'] =
                    !empty($g1['metrics_available']) && !empty($rx['ranking_metrics_available']);
                $rx['ranking_cumulative'] = true;
            }
        }

        $sectionsV18[$sec][] = $rx;
    }

    $rebuiltV18 = [];
    foreach ($sectionOrderV18 as $sec) {
        $part = $sectionsV18[$sec];
        $hasAnyScore = false;
        foreach ($part as $x) if (!empty($x['ranking_has_score'])) { $hasAnyScore=true; break; }

        if ($hasAnyScore) {
            usort($part, 'rhV18CompareRank');

            // Competition ranking, full numeric tie mendapat rank sama.
            $lastRank = 0;
            foreach ($part as $i=>&$x) {
                if (empty($x['ranking_has_score'])) {
                    $x['ranking_rank'] = null;
                    $x['ranking_tiebreak'] = '';
                    continue;
                }

                if ($i===0 || empty($part[$i-1]['ranking_has_score'])) {
                    $x['ranking_rank'] = 1;
                    $lastRank = 1;
                } elseif (rhV18FullNumericTie($x, $part[$i-1])) {
                    $x['ranking_rank'] = $lastRank;
                } else {
                    $lastRank = $i + 1;
                    $x['ranking_rank'] = $lastRank;
                }
            }
            unset($x);

            // Keterangan tie-break hanya pada kelompok Total Akhir yang sama.
            $nPart=count($part);
            for($i=0;$i<$nPart;$i++){
                if(empty($part[$i]['ranking_has_score'])) continue;
                $neighbor=null;
                if($i+1<$nPart && !empty($part[$i+1]['ranking_has_score'])
                   && abs((float)$part[$i]['ranking_score']-(float)$part[$i+1]['ranking_score'])<=0.0001){
                    $neighbor=$part[$i+1];
                } elseif($i>0 && !empty($part[$i-1]['ranking_has_score'])
                   && abs((float)$part[$i]['ranking_score']-(float)$part[$i-1]['ranking_score'])<=0.0001){
                    $neighbor=$part[$i-1];
                }
                if($neighbor) $part[$i]['ranking_tiebreak']=rhV18TieLabel($part[$i],$neighbor);
            }
        }

        foreach ($part as $x) $rebuiltV18[] = $x;
    }

    $groupV18['rows'] = $rebuiltV18;
}
unset($groupV18);

// V35: shared roster display helpers for HTML and PDF; never used as scoring/ranking input.
function rhV31IsTeam(array $meta): bool {
    return stripos((string)($meta['jenis_lomba']??''),'randori')===false
        && preg_match('/\b(?:BEREGU|TEAM|GROUP)\b/i',(string)($meta['nama_kategori']??''))===1;
}
function rhV31NameKey(string $s): string {
    $s=rhClean(html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    return function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);
}
function rhV31RosterIndex(array $rows): array {
    $out=[];
    foreach($rows as $r){
        $team=rhClean((string)($r['nama_kontingen']??''));
        $key=rhV31NameKey($team);$cid=(int)($r['kontingen_id']??0);$aid=(int)($r['atlet_id']??0);
        $name=rhClean((string)($r['nama_lengkap']??''));
        if($cid<=0||$aid<=0||$key===''||$key==='-'||$name===''||$name==='-')continue;
        $out[$key][$cid]['team']=$team;
        $out[$key][$cid]['members'][$aid]=$name;
    }
    return $out;
}
function rhV31LoadRoster(PDO $pdo,array $meta): array {
    if(!rhV31IsTeam($meta))return [];
    $kid=(int)($meta['kelas_id']??0);$category=rhClean((string)($meta['nama_kategori']??''));
    if($kid<=0||$category==='')return [];
    // Same source priority as Drawing: registration first; legacy mapping only
    // when no registration rows for this class exist. Never merge the two.
    foreach(['pa','pbn'] as $source){
        $table=$source==='pa'?'pendaftaran_atlet':'pemetaan_by_name';
        $cat=$source==='pa'?'nama_kategori':'kategori_tanding';
        $cid=$source==='pa'?'a.kontingen_id':'COALESCE(NULLIF(x.kontingen_id,0),a.kontingen_id)';
        try{
            $st=$pdo->prepare("SELECT a.id AS atlet_id, $cid AS kontingen_id, a.nama_lengkap,k.nama_kontingen
                FROM $table x JOIN atlet a ON a.id=x.atlet_id
                LEFT JOIN kontingen k ON k.id=$cid
                WHERE x.kelas_id=? OR (COALESCE(x.kelas_id,0)=0 AND LOWER(TRIM(COALESCE(x.$cat,'')))=LOWER(TRIM(?)))
                ORDER BY k.nama_kontingen,a.nama_lengkap,a.id");
            $st->execute([$kid,$category]);$rows=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
            if($rows)return rhV31RosterIndex($rows);
        }catch(Throwable $e){
            // Query failure must not turn a possibly different legacy roster into a fact.
            return [];
        }
    }
    return [];
}
function rhV31TeamCell(string $participant,string $team,array $roster,string $original): string {
    $p=rhV31NameKey($participant);$t=rhV31NameKey($team);
    if(!rhIsActualParticipant($participant)||preg_match('/^(?:finalis|menunggu|peserta\s*#|regu\s*#|tbd)\b/i',$p))return $original;
    $key=$t!==''&&$t!=='-'?$t:$p;
    // Both labels must agree if both are present; never attach a different team's roster.
    if($p!==$key||count($roster[$key]??[])!==1)return $original."\nAnggota regu terdaftar: belum terverifikasi";
    $entry=reset($roster[$key]);$members=$entry['members']??[];
    if(!$members)return $original."\nAnggota regu terdaftar: belum terverifikasi";
    natcasesort($members);
    $out=$entry['team']."\nAnggota regu terdaftar (".count($members).'):';
    $i=0;foreach($members as $name)$out.="\n".(++$i).'. '.$name;
    return $out;
}

function rhV34RosterMembersInline(array $members): string {
    if(!$members)return '';
    natcasesort($members);
    $clean=[];
    foreach($members as $m){ $m=rhClean((string)$m); if($m!=='' && $m!=='-') $clean[]=$m; }
    return implode(' & ',$clean);
}
function rhV34ResolveSoloDisplay(array $row,array $meta,array $roster=[]): array {
    // V35: presentation only; never alter the derived match or ranking records.
    $blank=static function(string $v): bool { return in_array($v,['','-','—'],true); };
    $red=rhClean((string)($row['merah']??''));
    $white=rhClean((string)($row['putih']??''));
    $side=!$blank($red)?'merah':(!$blank($white)?'putih':'merah');
    $participant=$side==='merah'?$red:$white;
    $team=rhClean((string)($row['kontingen_'.$side]??''));
    $displayTeam=$blank($team)?'-':$team;
    $displayParticipant=$blank($participant)?'':$participant;
    $note='';

    // V36: jika kontingen kosong tetapi nama peserta menyimpan format
    // "Nama Peserta (Institusi)", pecah agar tampil seragam seperti section Final:
    // kontingen di baris atas, nama peserta di baris bawah.
    if ($blank($team) && !$blank($participant)
        && preg_match('/^(.+?)\s*\(([^()]+)\)\s*$/u', $participant, $mInline)
    ) {
        $candidateParticipant = rhClean((string)($mInline[1] ?? ''));
        $candidateTeam = rhClean((string)($mInline[2] ?? ''));
        if ($candidateParticipant !== '' && $candidateTeam !== '') {
            $displayParticipant = $candidateParticipant;
            $displayTeam = $candidateTeam;
        }
    }
    if(rhV31IsTeam($meta)){
        $p=rhV31NameKey($participant);$t=rhV31NameKey($team);
        $placeholder=!$blank($participant)&&(!rhIsActualParticipant($participant)||preg_match('/^(?:finalis|menunggu|peserta\s*#|regu\s*#|tbd)\b/i',$p));
        // Only a uniquely matched team may supply the registered roster.
        // A conflicting label or placeholder must never acquire another team's members.
        if(!$placeholder && ($blank($participant)||$blank($team)||$p===$t)){
            $key=$blank($team)?$p:$t;
            $entry=count($roster[$key]??[])===1?reset($roster[$key]):null;
            if(is_array($entry)){
                $displayTeam=(string)$entry['team'];
                $displayParticipant=rhV34RosterMembersInline((array)($entry['members']??[]));
                if($displayParticipant==='')$note='Daftar anggota regu belum terverifikasi';
            } elseif(!$blank($participant)&&$blank($team)){
                // Legacy team rows store the team name in the participant field.
                // Promote only a recognizable institutional label, not a person or placeholder.
                if(preg_match('/^(?:universitas|institut|politeknik|sekolah\s+tinggi|akademi|school|college|stt\b|stikes\b|sttkd\b)/i',$participant)){
                    $displayTeam=$participant;$displayParticipant='';
                }
                $note='Daftar anggota regu belum terverifikasi';
            } elseif(!$blank($team)){
                if($p===$t)$displayParticipant='';
                $note='Daftar anggota regu belum terverifikasi';
            }
        } elseif(!$placeholder && !$blank($team) && !$blank($participant)){
            // Preserve source text instead of guessing which of two labels is correct.
            $note='Daftar anggota regu belum terverifikasi';
        }
    }
    return ['team'=>$displayTeam,'participant'=>$displayParticipant,'note'=>$note];
}

// V29 PDF EXPORT — only the existing filtered, ranked display rows; no scoring writes.
if (($_GET['download'] ?? '') === 'pdf' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($loadError)) {
        http_response_code(503);
        exit('Data Rekap Hasil belum dapat dibaca secara lengkap. Silakan kembali dan refresh hasil.');
    }
    final class RhV29Pdf {
        private array $pages = [];
        private int $page = -1;
        private const W = 841.89;
        private const H = 595.28;
        private const REG = [600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,350,556,350,222,556,333,1000,556,556,333,1000,667,333,1000,350,611,350,350,222,222,333,333,350,556,1000,333,1000,500,333,944,350,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500];
        private const BOLD = [600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,600,278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,350,556,350,278,556,500,1000,556,556,333,1000,667,333,1000,350,611,350,350,278,278,500,500,350,556,1000,333,1000,556,333,944,350,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556];
        public function encode(string $s): string {
            $s = str_replace(['≤','≥','→','•','×','–','—'], ['<=','>=','->','-','x','-','-'], $s);
            $s = preg_replace('/[\x00-\x1F\x7F]/u',' ', $s) ?? $s;
            if (function_exists('iconv')) {
                $v = @iconv('UTF-8','Windows-1252//TRANSLIT', $s);
                if ($v !== false) return $v;
            }
            return preg_replace('/[^\x20-\x7E]/u','?', $s) ?? '';
        }
        private function out(string $s): void { $this->pages[$this->page] .= $s."\n"; }
        private function width(string $s,float $size,bool $bold): float {
            $widths=$bold?self::BOLD:self::REG; $n=0;
            for($i=0,$len=strlen($s);$i<$len;$i++) $n += $widths[ord($s[$i])] ?? 600;
            return $n*$size/1000;
        }
        public function wrap(string $s,float $w,float $size,bool $bold=false): array {
            $s=$this->encode(trim($s)); if($s==='') return ['-'];
            $lines=[]; $line='';
            foreach(preg_split('/ +/',$s)?:[] as $word) {
                $next=$line===''?$word:$line.' '.$word;
                if($this->width($next,$size,$bold)<=$w) {$line=$next;continue;}
                if($line!=='') {$lines[]=$line;$line='';}
                while($word!=='' && $this->width($word,$size,$bold)>$w) {
                    $n=1; while($n<strlen($word) && $this->width(substr($word,0,$n+1),$size,$bold)<=$w) $n++;
                    $lines[]=substr($word,0,$n);$word=substr($word,$n);
                }
                $line=$word;
            }
            if($line!=='') $lines[]=$line;
            return $lines?:['-'];
        }
        private function rawText(float $x,float $y,string $s,float $size,bool $bold,string $color): void {
            $s=str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$s);
            $f=$bold?'F2':'F1'; $yy=self::H-$y;
            $this->out("BT /$f $size Tf $color rg 1 0 0 1 $x $yy Tm ($s) Tj ET");
        }
        public function text(float $x,float $y,string $s,float $size=9,bool $bold=false,string $color='0.12 0.17 0.24'): void {
            $this->rawText($x,$y,$this->encode($s),$size,$bold,$color);
        }
        public function rect(float $x,float $y,float $w,float $h,string $fill,string $stroke='0.83 0.87 0.90'): void {
            $yy=self::H-$y-$h;
            $this->out("q $fill rg $stroke RG 0.45 w $x $yy $w $h re B Q");
        }
        public function newPage(string $scope,string $date): float {
            $this->pages[]='';$this->page=count($this->pages)-1;
            $this->rect(0,0,self::W,54,'0.06 0.15 0.24','0.06 0.15 0.24');
            $this->text(24,19,'MASS KENSHI  /  REKAP HASIL PERTANDINGAN',10,true,'0.45 0.88 0.91');
            $this->text(24,39,'Rekap Hasil & Kontrol Pelaporan',17,true,'1 1 1');
            $y=68;
            foreach($this->wrap($scope,790,8) as $l){$this->rawText(24,$y,$l,8,false,'0.3 0.36 0.42');$y+=11;}
            $this->text(24,$y,$date,8,false,'0.3 0.36 0.42');
            $this->rect(24,560,793.89,0.5,'0.78 0.83 0.87');
            $this->text(24,575,'Sumber: Rekap Hasil MassKenshi | Snapshot saat unduh | Bukan perhitungan ulang nilai',8,false);
            $this->text(743,575,'Halaman '.($this->page+1),8,true);
            return $y+14;
        }
        public function heading(float $y,string $category,string $subtitle): float {
            foreach($this->wrap($category,790,12,true) as $l){$this->rawText(24,$y+12,$l,12,true,'0.06 0.20 0.29');$y+=15;}
            foreach($this->wrap($subtitle,790,8) as $l){$this->rawText(24,$y+9,$l,8,false,'0.32 0.40 0.46');$y+=12;}
            return $y+5;
        }
        public function rowLines(array $cells,array $widths,bool $header=false): array {
            $out=[];foreach($cells as $i=>$v){
                $ls=[];foreach(explode("\n",(string)$v) as $part) $ls=array_merge($ls,$this->wrap($part,$widths[$i]-10,$header?8:8.5,$header));
                $out[]=$ls;
            }return $out;
        }
        public function rowHeight(array $lines): float {return max(25, 11*max(array_map('count',$lines))+10);}
        public function row(float $y,array $lines,array $widths,bool $header=false,string $fill='1 1 1'): float {
            $h=$this->rowHeight($lines);$x=24;
            foreach($lines as $i=>$ls){
                $w=$widths[$i];$this->rect($x,$y,$w,$h,$header?'0.87 0.92 0.95':$fill);
                foreach($ls as $j=>$l) $this->rawText($x+5,$y+12+$j*11,$l,$header?8:8.5,$header,'0.12 0.17 0.24');
                $x+=$w;
            }
            return $y+$h;
        }
        public function section(float $y,string $label): float {
            $this->rect(24,$y,793.89,20,'0.89 0.95 0.96');$this->text(30,$y+13,$label,9,true,'0.08 0.34 0.40');return $y+20;
        }
        public function bytes(): string {
            $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];$kids=[];$id=5;
            foreach($this->pages as $content){$p=$id++;$s=$id++;$kids[]="$p 0 R";$objects[$p]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 841.89 595.28] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $s 0 R >>";$objects[$s]='<< /Length '.strlen($content)." >>\nstream\n".$content."endstream";}
            $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';ksort($objects);
            $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offs=[0];foreach($objects as $i=>$v){$offs[$i]=strlen($pdf);$pdf.="$i 0 obj\n$v\nendobj\n";}
            $xref=strlen($pdf);$pdf.="xref\n0 $id\n0000000000 65535 f \n";for($i=1;$i<$id;$i++)$pdf.=sprintf("%010d 00000 n \n",$offs[$i]);return $pdf."trailer\n<< /Size $id /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
        }
    }
    // Copy only the existing score DISPLAY formatting, not the scoring or ranking engine.
    function rhV29PdfScoreText(array $r): string {
        $s='-';
        if($r['state']==='finished'){
            if(!empty($r['is_embu_solo_display'])){
                if($r['score_m']!==null) $s=number_format((float)$r['score_m'],2);
                elseif($r['score_p']!==null) $s=number_format((float)$r['score_p'],2);
            } elseif($r['score_m']!==null && $r['score_p']!==null){
                $s=strtolower($r['jenis_lomba'])==='randori' ? (rtrim(rtrim(number_format((float)$r['score_m'],2,'.',''),'0'),'.').' - '.rtrim(rtrim(number_format((float)$r['score_p'],2,'.',''),'0'),'.')) : (number_format((float)$r['score_m'],2).' - '.number_format((float)$r['score_p'],2));
            } elseif($r['score_m']!==null) $s=number_format((float)$r['score_m'],2);
            elseif($r['score_p']!==null) $s=number_format((float)$r['score_p'],2);
        }
        return $s;
    }
    function rhV29BuildPdf(array $groups,string $scope,string $date,array $teamRosters=[]): string {
        $pdf=new RhV29Pdf();
        if(!$groups){$y=$pdf->newPage($scope,$date);$pdf->text(24,$y+20,'Tidak ada partai sesuai filter.',12,true);return $pdf->bytes();}
        foreach($groups as $group){
            $meta=$group['meta'];$solo=!empty($meta['is_embu_solo_display']);
            $isTeamV31=rhV31IsTeam($meta);$rosterV31=$teamRosters[(int)($meta['kelas_id']??0)]??[];
            $finished=0;$reported=0;$pending=0;
            foreach($group['rows'] as $r){if($r['state']==='finished'){$finished++;if($r['reported'])$reported++;else $pending++;}}
            $title=(string)$meta['nama_kategori'];
            $sub=strtoupper((string)$meta['jenis_lomba']).' | '.($meta['sistem']?:'-').' | Selesai '.$finished.' | Lapor '.$reported.' | Belum '.$pending;
            $widths=$solo?[102,64,247,176,100,104.89]:[55,100,65,200,200,78,95.89];
            $headers=$solo?['Babak','Gelanggang','Kontingen / Kenshi','Rincian skor wasit (K3 / T3 / K1 / T1)','Total skor','Status / Rank']:['Game','Babak','Court','Merah','Putih','Hasil','Pemenang'];
            $headLines=$pdf->rowLines($headers,$widths,true);
            $startPage=static function(bool $continuation) use($pdf,$scope,$date,$title,$sub,$headLines,$widths,$solo):float {
                $y=$pdf->newPage($scope,$date);$y=$pdf->heading($y,$title.($continuation?' (lanjutan)':''),$sub);
                return $pdf->row($y,$headLines,$widths,true);
            };
            $y=$startPage(false);$lastSection='';$index=0;
            foreach($group['rows'] as $r){
                $stage=rhStageWithoutTampilOrder((string)$r['stage']);$score=rhV29PdfScoreText($r);
                $section=$solo?rhStageSectionLabel((string)$r['stage']):'';
                if($solo){
                    $participant=$r['merah']?:$r['putih'];$team=$r['merah']?$r['kontingen_merah']:$r['kontingen_putih'];
                    $metrics='-';
                    if(!empty($r['ranking_has_score']) && !empty($r['display_metrics_available'])){
                        $metrics='K3: '.number_format((float)($r['display_active_k']??0),2).'  |  T3: '.number_format((float)($r['display_active_t']??0),2)."\n".'K1: '.number_format((float)($r['display_chief_k']??0),2).'  |  T1: '.number_format((float)($r['display_chief_t']??0),2);
                    } elseif(!empty($r['ranking_has_score'])) $metrics="-\nRincian Wasit tidak tersedia";
                    $rank=!empty($r['ranking_has_score'])&&!empty($r['ranking_rank'])?'PERINGKAT '.(int)$r['ranking_rank']:'Belum dinilai';
                    $cells=[$r['game_key']."\n".$stage,rhCourtLabel((int)$r['court']),($team?:'-').($participant!==''?"\nKenshi: ".$participant:''),$metrics,$score,$rank];
                }else{
                    $cells=[$r['game_key'],$stage,rhCourtLabel((int)$r['court']),($r['merah']?:'-').($r['kontingen_merah']!==''?"\n".$r['kontingen_merah']:''),($r['putih']?:'-').($r['kontingen_putih']!==''?"\n".$r['kontingen_putih']:''),$score,$r['winner']];
                }
                // Only change participant text in the PDF; all score and rank cells stay identical.
                if($isTeamV31){
                    if($solo){
                        $sideV31=(!rhIsActualParticipant((string)$r['merah'])&&rhIsActualParticipant((string)$r['putih']))?'putih':'merah';
                        $cells[2]=rhV31TeamCell((string)$r[$sideV31],(string)$r['kontingen_'.$sideV31],$rosterV31,$cells[2]);
                    }else{
                        $cells[3]=rhV31TeamCell((string)$r['merah'],(string)$r['kontingen_merah'],$rosterV31,$cells[3]);
                        $cells[4]=rhV31TeamCell((string)$r['putih'],(string)$r['kontingen_putih'],$rosterV31,$cells[4]);
                    }
                }
                $lines=$pdf->rowLines($cells,$widths);$newSection=$section!==''&&$section!==$lastSection;
                $need=$pdf->rowHeight($lines)+($newSection?20:0);
                if($y+$need>550){$y=$startPage(true);$newSection=$section!=='';}
                if($newSection){$y=$pdf->section($y,$section);$lastSection=$section;}
                $fill=$r['state']==='bye'?'0.94 0.96 0.99':($r['state']==='finished'?($r['reported']?'0.92 0.97 0.94':'0.99 0.97 0.90'):($index%2?'0.97 0.98 0.99':'1 1 1'));
                // Very long cells are continued rather than clipped at the bottom of the page.
                while($y+$pdf->rowHeight($lines)>550){
                    $maxLines=(int)floor((550-$y-10)/11);
                    if($maxLines<1){$y=$startPage(true);if($section!=='')$y=$pdf->section($y,$section);continue;}
                    $part=[];foreach($lines as &$ls){$part[]=array_splice($ls,0,$maxLines);}unset($ls);
                    $y=$pdf->row($y,$part,$widths,false,$fill);$y=$startPage(true);if($section!=='')$y=$pdf->section($y,$section);
                }
                $y=$pdf->row($y,$lines,$widths,false,$fill);$index++;
            }
        }
        return $pdf->bytes();
    }
    $scopeParts=['Kelas: '.($filterKelas>0?($kelasMeta[$filterKelas]['nama_kategori']??('ID '.$filterKelas)):'Semua kelas'),'Court: '.($filterCourt>0?rhCourtLabel($filterCourt):'Semua court')];
    $pdfStatusLabels=['all'=>'Semua','reported'=>'Sudah dilaporkan','pending'=>'Belum dilaporkan','finished'=>'Selesai','waiting'=>'Menunggu hasil','bye'=>'BYE'];
    $scopeParts[]='Status: '.($pdfStatusLabels[$filterStatus]??'Semua');
    // Bound the optional search label for the page header (filter itself remains unchanged).
    if($filterQ!=='')$scopeParts[]='Cari: '.(function_exists('mb_substr')?mb_substr($filterQ,0,100,'UTF-8'):substr($filterQ,0,100));
    $scopeParts[]='Mode: '.($isOfficialView?'Official / Manager':($isAdminView?'Admin':'Panitia'));
    $pdfTime=new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'));
    $teamRostersV31=[];
    foreach($groups as $groupV31){
        $metaV31=$groupV31['meta'];
        if(rhV31IsTeam($metaV31))$teamRostersV31[(int)$metaV31['kelas_id']]=rhV31LoadRoster($pdo,$metaV31);
    }
    $pdfBytes=rhV29BuildPdf($groups,implode(' | ',$scopeParts),'Diunduh: '.$pdfTime->format('d-m-Y H:i:s').' WIB',$teamRostersV31);
    if(ob_get_length()) @ob_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Rekap_Hasil_'.$pdfTime->format('Ymd_His').'.pdf"');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: '.strlen($pdfBytes));
    echo $pdfBytes;exit;
}


// Admin config latest. Tidak perlu membaca token Admin untuk Official.
if (!$isOfficialView) {
    $stCfg = $pdo->query("SELECT * FROM rekap_hasil_access WHERE id=1 LIMIT 1");
    $accessCfg = $stCfg->fetch(PDO::FETCH_ASSOC) ?: $accessCfg;
}
$adminToken = (string)($accessCfg['access_token'] ?? '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rekap Hasil & Pelaporan - MASS KENSHI</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config={theme:{extend:{fontFamily:{sans:['Inter','sans-serif']},colors:{pagebg:'#0f172a',cardbg:'#1e293b',bordergray:'#334155',kempo_red:'#dc2626',kempo_green:'#16a34a'}}}};
</script>
<style>
    .check-report{width:22px;height:22px;accent-color:#16a34a;cursor:pointer}
    .sticky-head th{position:sticky;top:0;z-index:5}
    @media(max-width:900px){.desktop-table:not(.embu-responsive-table){min-width:1100px}}

    /* V29 — EMBU SOLO FULL VIEW RESPONSIVE COMPACT */
    .embu-table-wrap{overflow-x:hidden !important;width:100%;}
    .embu-responsive-table{
        width:100% !important;
        min-width:0 !important;
        table-layout:fixed;
    }
    .embu-responsive-table th,
    .embu-responsive-table td{
        min-width:0 !important;
        max-width:none !important;
        padding-left:clamp(4px,.55vw,10px) !important;
        padding-right:clamp(4px,.55vw,10px) !important;
        overflow:hidden;
    }
    .embu-responsive-table th:nth-child(1){width:10%;}
    .embu-responsive-table th:nth-child(2){width:10%;}
    .embu-responsive-table th:nth-child(3){width:22%;}
    .embu-responsive-table th:nth-child(4){width:28%;}
    .embu-responsive-table th:nth-child(5){width:14%;}
    .embu-responsive-table th:nth-child(6){width:14%;}

    .embu-responsive-table .v28-contingent{
        font-size:clamp(10px,.95vw,15px) !important;
        line-height:1.15;
        white-space:normal;
        overflow-wrap:anywhere;
    }
    .embu-responsive-table .v28-kenshi{
        font-size:clamp(7px,.62vw,10px) !important;
        line-height:1.15;
        white-space:normal;
        overflow-wrap:anywhere;
    }
    .embu-responsive-table .v28-score-grid{
        display:grid !important;
        grid-template-columns:repeat(4,minmax(0,1fr));
        gap:clamp(2px,.25vw,4px) !important;
        overflow:visible !important;
        white-space:normal !important;
        width:100%;
    }
    .embu-responsive-table .v28-score-box{
        width:auto !important;
        min-width:0 !important;
        padding:clamp(3px,.35vw,6px) clamp(2px,.22vw,4px) !important;
    }
    .embu-responsive-table .v28-score-box .metric-label{
        font-size:clamp(5.5px,.48vw,7.5px) !important;
    }
    .embu-responsive-table .v28-score-box .metric-value{
        font-size:clamp(8px,.78vw,12px) !important;
    }
    .embu-responsive-table .v28-total{
        font-size:clamp(16px,2.15vw,34px) !important;
        line-height:1;
        white-space:nowrap;
    }
    .embu-responsive-table .v28-rank{
        padding:clamp(5px,.55vw,9px) clamp(5px,.75vw,12px) !important;
        border-radius:clamp(8px,.8vw,14px) !important;
        min-width:0;
        width:min(100%,96px);
    }
    .embu-responsive-table .v28-rank-label{font-size:clamp(5.5px,.55vw,9px) !important;}
    .embu-responsive-table .v28-rank-number{font-size:clamp(12px,1.45vw,22px) !important;}

    @media(max-width:1100px){
        .embu-responsive-table th:nth-child(1){width:11%;}
        .embu-responsive-table th:nth-child(2){width:10%;}
        .embu-responsive-table th:nth-child(3){width:24%;}
        .embu-responsive-table th:nth-child(4){width:29%;}
        .embu-responsive-table th:nth-child(5){width:14%;}
        .embu-responsive-table th:nth-child(6){width:13%;}
        .embu-responsive-table th{font-size:7px !important;letter-spacing:.02em !important;}
    }
    @media(max-width:760px){
        .embu-responsive-table th,
        .embu-responsive-table td{padding-left:3px !important;padding-right:3px !important;}
        .embu-responsive-table th:nth-child(1){width:12%;}
        .embu-responsive-table th:nth-child(2){width:10%;}
        .embu-responsive-table th:nth-child(3){width:23%;}
        .embu-responsive-table th:nth-child(4){width:30%;}
        .embu-responsive-table th:nth-child(5){width:14%;}
        .embu-responsive-table th:nth-child(6){width:12%;}
        .embu-responsive-table .v28-court{font-size:8px !important;padding:5px 4px !important;}
    }
</style>
</head>
<body class="bg-pagebg font-sans text-slate-300 min-h-screen <?= $isAdminView ? 'flex flex-col md:flex-row overflow-x-hidden' : '' ?>">

<?php if ($isAdminView): ?>
<!-- MOBILE HEADER ADMIN -->
<header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
    <div class="flex items-center gap-3">
        <button id="mobile-menu-btn" type="button" class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-pagebg border border-bordergray">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
            </svg>
        </button>
        <span class="font-bold text-white text-sm tracking-wide">REKAP HASIL</span>
    </div>
    <span class="bg-blue-950/50 text-blue-300 border border-blue-800 text-[10px] font-bold px-2.5 py-1 rounded-full">ADMIN</span>
</header>

<!-- SIDEBAR HANYA ADMIN -->
<div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static flex-shrink-0">
    <?php include __DIR__ . '/sidebar.php'; ?>
</div>
<div id="sidebar-backdrop" class="fixed inset-0 bg-black/70 z-40 hidden md:hidden backdrop-blur-sm transition-opacity"></div>
<?php endif; ?>

<main class="<?= $isAdminView ? 'flex-1 min-w-0' : '' ?> p-3 sm:p-5 md:p-8 overflow-x-hidden">
<div class="max-w-[1600px] mx-auto space-y-5">

    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 border-b border-bordergray pb-5">
        <div>
            <div class="text-[10px] font-black uppercase tracking-[0.2em] text-emerald-400">MASS KENSHI</div>
            <h1 class="mt-1 text-xl sm:text-2xl font-black text-white">Rekap Hasil & Kontrol Pelaporan</h1>
            <p class="mt-1 text-xs sm:text-sm text-slate-400">Rekap setiap partai per kelas dari awal sampai akhir untuk kontrol pelaporan ke portal eksternal.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($isOfficialView): ?>
            <a href="<?= htmlspecialchars($returnOfficialUrlV32, ENT_QUOTES, 'UTF-8') ?>" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white text-xs font-black transition shadow" title="Kembali ke Urutan Main Manager Official">← Kembali ke Urutan Main</a>
            <?php endif; ?>
            <button type="button" id="btnRefreshHasil" onclick="refreshHasilOnly(this)"
                class="px-3 py-2 rounded-xl bg-sky-700 hover:bg-sky-600 active:scale-95 text-white text-[10px] font-black uppercase transition shadow"
                title="Baca ulang hasil Randori dan Embu terbaru tanpa mengubah status pelaporan atau status pertandingan">
                🔎 Refresh Semua Hasil
            </button>
            <button type="button" onclick="rhV29DownloadPdf()" class="px-3 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-600 active:scale-95 text-white text-[10px] font-black uppercase transition shadow" title="Unduh PDF sesuai filter Rekap Hasil yang sedang diterapkan">⬇ Download PDF</button>
            <?php if ($isOfficialView): ?>
            <span class="px-3 py-2 rounded-xl bg-cyan-950/50 border border-cyan-800 text-cyan-300 text-[10px] font-black uppercase">👁️ Official / Manager • Read Only</span>
            <?php elseif ($isPanitiaView): ?>
            <span class="px-3 py-2 rounded-xl bg-emerald-950/50 border border-emerald-800 text-emerald-300 text-[10px] font-black uppercase">✅ Portal Panitia • Bisa Centang</span>
            <?php else: ?>
            <span class="px-3 py-2 rounded-xl bg-blue-950/50 border border-blue-800 text-blue-300 text-[10px] font-black uppercase">Admin • Kontrol Pelaporan</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="rounded-xl border border-sky-900/50 bg-sky-950/15 px-4 py-3 text-[10px] sm:text-xs text-sky-200">
        🔎 <strong>Refresh Hasil = READ ONLY.</strong> Tombol hanya membaca ulang hasil dari tabel pertandingan yang sudah tersedia. Status <strong>SUDAH/BELUM DILAPORKAN</strong>, status pertandingan, skor, bagan, dan medali tidak diubah.
    </div>

    <?php if ($isOfficialView): ?>
    <div class="rounded-xl border border-cyan-800/50 bg-cyan-950/20 px-4 py-3 text-[10px] sm:text-xs text-cyan-100">
        👁️ <strong>MODE OFFICIAL / MANAGER — READ ONLY.</strong> Seluruh hasil dan status pelaporan dapat dilihat, tetapi halaman ini tidak menyediakan aksi untuk mengubah status apa pun.
    </div>
    <?php elseif ($isPanitiaView): ?>
    <div class="rounded-xl border border-emerald-800/50 bg-emerald-950/20 px-4 py-3 text-[10px] sm:text-xs text-emerald-100">
        ✅ <strong>MODE PANITIA.</strong> Hasil pertandingan tetap read only. Panitia hanya dapat mengubah centang administratif <strong>SUDAH/BELUM DILAPORKAN</strong>.
    </div>
    <?php endif; ?>

    <?php if ($isAdminView): ?>
    <section class="rounded-2xl border border-cyan-900/50 bg-cyan-950/10 p-4 sm:p-5">
        <div class="flex flex-col lg:flex-row gap-4 lg:items-center justify-between">
            <div>
                <h2 class="font-black text-cyan-300 text-sm uppercase">🔗 Akses Panitia Tanpa Password</h2>
                <p class="text-xs text-slate-400 mt-1">Link hanya dapat dikunci oleh satu browser/perangkat. Admin tetap bebas membuka dari perangkat lain.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" id="btnCopyPanitia" onclick="copyPublicLink()" class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-black">SALIN LINK PANITIA</button>
                <button type="button" onclick="rotatePublicLink()" class="px-4 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-black">RESET PERANGKAT + LINK BARU</button>
                <button type="button" onclick="togglePublicLink(<?= (int)($accessCfg['is_active'] ?? 0) === 1 ? 0 : 1 ?>)" class="px-4 py-2.5 rounded-xl <?= (int)($accessCfg['is_active'] ?? 0) === 1 ? 'bg-red-700 hover:bg-red-600' : 'bg-emerald-700 hover:bg-emerald-600' ?> text-white text-xs font-black">
                    <?= (int)($accessCfg['is_active'] ?? 0) === 1 ? 'NONAKTIFKAN LINK' : 'AKTIFKAN LINK' ?>
                </button>
            </div>
        </div>
        <div class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-3 text-xs">
            <div class="rounded-xl bg-slate-950/60 border border-slate-800 p-3"><div class="text-slate-500 uppercase text-[9px] font-black">Status Link</div><div class="mt-1 font-black <?= (int)($accessCfg['is_active'] ?? 0)===1?'text-emerald-400':'text-red-400' ?>"><?= (int)($accessCfg['is_active'] ?? 0)===1?'AKTIF':'NONAKTIF' ?></div></div>
            <div class="rounded-xl bg-slate-950/60 border border-slate-800 p-3"><div class="text-slate-500 uppercase text-[9px] font-black">Perangkat Terikat</div><div class="mt-1 font-black text-white"><?= empty($accessCfg['device_id'])?'BELUM ADA':'1 PERANGKAT' ?></div></div>
            <div class="rounded-xl bg-slate-950/60 border border-slate-800 p-3"><div class="text-slate-500 uppercase text-[9px] font-black">Mulai Terikat</div><div class="mt-1 font-bold text-slate-300"><?= htmlspecialchars((string)($accessCfg['bound_at'] ?? '-')) ?: '-' ?></div></div>
            <div class="rounded-xl bg-slate-950/60 border border-slate-800 p-3"><div class="text-slate-500 uppercase text-[9px] font-black">Terakhir Aktif</div><div class="mt-1 font-bold text-slate-300"><?= htmlspecialchars((string)($accessCfg['last_seen_at'] ?? '-')) ?: '-' ?></div></div>
        </div>
    </section>
    <?php endif; ?>

    <section class="grid grid-cols-2 <?= $isOfficialView ? 'lg:grid-cols-5' : 'lg:grid-cols-6' ?> gap-3">
        <div class="rounded-2xl border border-bordergray bg-cardbg p-4"><div class="text-[9px] font-black text-slate-500 uppercase tracking-wider">Wajib Lapor</div><div class="text-2xl font-black text-white mt-1"><?= number_format($stats['total']) ?></div></div>
        <div class="rounded-2xl border border-bordergray bg-cardbg p-4"><div class="text-[9px] font-black text-blue-400 uppercase tracking-wider">Selesai</div><div class="text-2xl font-black text-white mt-1"><?= number_format($stats['finished']) ?></div></div>
        <div class="rounded-2xl border border-emerald-900/50 bg-emerald-950/20 p-4"><div class="text-[9px] font-black text-emerald-400 uppercase tracking-wider">Sudah Dilaporkan</div><div id="statReported" class="text-2xl font-black text-emerald-300 mt-1"><?= number_format($stats['reported']) ?></div></div>
        <div class="rounded-2xl border border-amber-900/50 bg-amber-950/20 p-4"><div class="text-[9px] font-black text-amber-400 uppercase tracking-wider">Belum Dilaporkan</div><div id="statPending" class="text-2xl font-black text-amber-300 mt-1"><?= number_format($stats['pending']) ?></div></div>
        <div class="rounded-2xl border border-bordergray bg-cardbg p-4"><div class="text-[9px] font-black text-slate-400 uppercase tracking-wider">Menunggu Hasil</div><div class="text-2xl font-black text-white mt-1"><?= number_format($stats['waiting']) ?></div></div>
        <?php if (!$isOfficialView): ?>
        <div class="rounded-2xl border border-blue-900/40 bg-blue-950/10 p-4"><div class="text-[9px] font-black text-blue-300 uppercase tracking-wider">BYE / Tak Perlu</div><div class="text-2xl font-black text-white mt-1"><?= number_format($stats['bye']) ?></div></div>
        <?php endif; ?>
    </section>

    <section class="rounded-2xl border border-bordergray bg-cardbg p-4">
        <div class="grid grid-cols-1 <?= $canToggleReport ? 'md:grid-cols-5' : '' ?> gap-3 items-end">
            <?php if ($canToggleReport): ?>
            <div class="md:col-span-1">
                <label class="block text-[9px] font-black uppercase text-slate-500 mb-1.5">Nama Petugas Pelapor</label>
                <input id="reporterName" type="text" maxlength="150" placeholder="Nama panitia..." class="w-full rounded-xl bg-slate-950 border border-bordergray px-3 py-2.5 text-sm text-white outline-none focus:border-emerald-500">
            </div>
            <?php endif; ?>
            <form method="get" <?= $isOfficialView ? 'action="rekap_hasil_official.php"' : '' ?> class="<?= $canToggleReport ? 'md:col-span-4' : '' ?> grid grid-cols-1 sm:grid-cols-4 gap-3">
                <?php if ($isOfficialView && $returnCourtV32 > 0): ?><input type="hidden" name="return_court" value="<?= (int)$returnCourtV32 ?>"><?php endif; ?>
                <div><label class="block text-[9px] font-black uppercase text-slate-500 mb-1.5">Kelas</label><select name="kelas_id" class="w-full rounded-xl bg-slate-950 border border-bordergray px-3 py-2.5 text-xs text-white"><option value="0">Semua Kelas</option><?php foreach($kelasList as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $filterKelas===(int)$k['id']?'selected':'' ?>><?= htmlspecialchars($k['nama_kategori']) ?></option><?php endforeach; ?></select></div>
                <div><label class="block text-[9px] font-black uppercase text-slate-500 mb-1.5">Court</label><select name="court" class="w-full rounded-xl bg-slate-950 border border-bordergray px-3 py-2.5 text-xs text-white"><option value="0">Semua Court</option><?php for($c=1;$c<=$jumlahCourtRekap;$c++): ?><option value="<?= $c ?>" <?= $filterCourt===$c?'selected':'' ?>><?= htmlspecialchars(rhCourtLabel($c)) ?></option><?php endfor; ?></select></div>
                <div><label class="block text-[9px] font-black uppercase text-slate-500 mb-1.5">Status</label><select name="status" class="w-full rounded-xl bg-slate-950 border border-bordergray px-3 py-2.5 text-xs text-white"><?php $statusOptions=['all'=>'Semua','pending'=>'Belum Dilaporkan','reported'=>'Sudah Dilaporkan','finished'=>'Selesai','waiting'=>'Menunggu Hasil']; if(!$isOfficialView)$statusOptions['bye']='BYE'; foreach($statusOptions as $v=>$lab): ?><option value="<?= $v ?>" <?= $filterStatus===$v?'selected':'' ?>><?= $lab ?></option><?php endforeach; ?></select></div>
                <div class="flex gap-2"><div class="flex-1"><label class="block text-[9px] font-black uppercase text-slate-500 mb-1.5">Cari</label><input name="q" value="<?= htmlspecialchars($filterQ) ?>" placeholder="Nama / G-x..." class="w-full rounded-xl bg-slate-950 border border-bordergray px-3 py-2.5 text-xs text-white"></div><button class="self-end px-4 py-2.5 rounded-xl bg-slate-700 hover:bg-slate-600 text-xs font-black text-white">FILTER</button></div>
            </form>
        </div>
    </section>

    <?php
    $teamRostersHtmlV34=[];
    foreach($groups as $groupV34){
        $metaV34=$groupV34['meta'] ?? [];
        if(!empty($metaV34['is_embu_solo_display']) && rhV31IsTeam($metaV34)){
            $kidV34=(int)($metaV34['kelas_id'] ?? 0);
            if($kidV34>0 && !isset($teamRostersHtmlV34[$kidV34])){
                $teamRostersHtmlV34[$kidV34]=rhV31LoadRoster($pdo,$metaV34);
            }
        }
    }
    ?>


    <?php if (empty($groups)): ?>
    <div class="rounded-2xl border border-bordergray bg-cardbg p-10 text-center text-slate-500">Tidak ada partai sesuai filter.</div>
    <?php endif; ?>

    <?php foreach ($groups as $group): $meta=$group['meta']; $grows=$group['rows'];
        $gFinished=0;$gReported=0;$gPending=0;
        foreach($grows as $x){ if($x['state']==='finished'){ $gFinished++; if($x['reported'])$gReported++; else $gPending++; } }

        $groupIsEmbuSolo = !empty($meta['is_embu_solo_display']);
        $groupEmbuKind = (string)($meta['embu_system_kind'] ?? '');
        $groupResultLabel = 'HASIL';
        $groupInfoLabel = 'PEMENANG';
        if ($groupIsEmbuSolo) {
            $groupResultLabel = 'NILAI';
            if ($groupEmbuKind === 'pool') $groupInfoLabel = 'KETERANGAN';
            elseif ($groupEmbuKind === 'non_pool') $groupInfoLabel = 'KETERANGAN';
            elseif ($groupEmbuKind === 'single_final') $groupInfoLabel = 'KETERANGAN';
        }
        // V14: kolom STATUS dan LAPOR disembunyikan dari tabel.
        $tableColspan = $groupIsEmbuSolo ? 6 : 7;
        $groupRosterV34 = ($groupIsEmbuSolo && rhV31IsTeam($meta)) ? ($teamRostersHtmlV34[(int)($meta['kelas_id'] ?? 0)] ?? []) : [];
    ?>
    <section class="rounded-2xl border border-bordergray bg-cardbg overflow-hidden shadow-xl">
        <div class="p-4 border-b border-bordergray flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-slate-900/40">
            <div>
                <div class="text-[9px] font-black uppercase tracking-[0.15em] text-slate-500"><?= htmlspecialchars(strtoupper($meta['jenis_lomba'])) ?> · <?= htmlspecialchars($meta['sistem'] ?: '-') ?></div>
                <h2 class="mt-1 font-black text-white text-sm sm:text-base"><?= htmlspecialchars($meta['nama_kategori']) ?></h2>
            </div>
            <div class="flex flex-wrap gap-2 text-[9px] font-black uppercase">
                <span class="px-2.5 py-1.5 rounded-lg bg-blue-950/50 border border-blue-900 text-blue-300">Selesai <?= $gFinished ?></span>
                <span class="px-2.5 py-1.5 rounded-lg bg-emerald-950/50 border border-emerald-900 text-emerald-300">Lapor <?= $gReported ?></span>
                <?php if($gPending>0): ?><span class="px-2.5 py-1.5 rounded-lg bg-amber-950/50 border border-amber-900 text-amber-300">Belum <?= $gPending ?></span><?php endif; ?>
            </div>
        </div>
        <div class="<?= $groupIsEmbuSolo ? 'embu-table-wrap' : 'overflow-x-auto' ?>">
            <table class="desktop-table <?= $groupIsEmbuSolo ? 'embu-responsive-table' : '' ?> w-full text-xs border-collapse">
                <thead class="sticky-head"><tr class="bg-slate-950 text-slate-400 uppercase text-[9px] tracking-wider">
                    <?php if($groupIsEmbuSolo): ?>
                    <th class="px-3 py-3 text-left border-b border-bordergray">Babak</th>
                    <th class="px-3 py-3 text-center border-b border-bordergray">Gelanggang</th>
                    <th class="px-3 py-3 text-left border-b border-bordergray">Kontingen / Perguruan Tinggi</th>
                    <th class="px-3 py-3 text-center border-b border-bordergray">Rincian Skor Wasit <span class="text-[8px] normal-case text-slate-500">(K /3 · T /3 · K /1 · T /1)</span></th>
                    <th class="px-3 py-3 text-center border-b border-bordergray">Total Skor</th>
                    <th class="px-3 py-3 text-center border-b border-bordergray">Status / Rank</th>
                    <?php else: ?>
                    <th class="px-3 py-3 text-left border-b border-bordergray">Game</th>
                    <th class="px-3 py-3 text-left border-b border-bordergray">Babak</th>
                    <th class="px-3 py-3 text-center border-b border-bordergray">Court</th>
                    <th class="px-3 py-3 text-left border-b border-bordergray">Merah</th>
                    <th class="px-3 py-3 text-left border-b border-bordergray">Putih</th>
                    <th class="px-3 py-3 text-center border-b border-bordergray"><?= htmlspecialchars($groupResultLabel) ?></th>
                    <th class="px-3 py-3 text-left border-b border-bordergray"><?= htmlspecialchars($groupInfoLabel) ?></th>
                    <?php endif; ?>
                </tr></thead>
                <tbody class="divide-y divide-slate-800">
                <?php $lastStageSection = ''; foreach($grows as $r):
                    $scoreText='-';
                    if($r['state']==='finished'){
                        if(!empty($r['is_embu_solo_display'])){
                            // V11: Embu Pool menampilkan satu nilai penampilan, bukan skor lawan.
                            if($r['score_m']!==null) $scoreText=number_format((float)$r['score_m'],2);
                            elseif($r['score_p']!==null) $scoreText=number_format((float)$r['score_p'],2);
                        } elseif($r['score_m']!==null && $r['score_p']!==null){
                            $isRandori=strtolower($r['jenis_lomba'])==='randori';
                            $scoreText=$isRandori ? (rtrim(rtrim(number_format((float)$r['score_m'],2,'.',''),'0'),'.').' - '.rtrim(rtrim(number_format((float)$r['score_p'],2,'.',''),'0'),'.')) : (number_format((float)$r['score_m'],2).' - '.number_format((float)$r['score_p'],2));
                        } elseif($r['score_m']!==null) $scoreText=number_format((float)$r['score_m'],2);
                        elseif($r['score_p']!==null) $scoreText=number_format((float)$r['score_p'],2);
                    }
                    $rowClass=$r['state']==='bye'?'bg-blue-950/10':($r['state']==='finished'&&$r['reported']?'bg-emerald-950/10':($r['state']==='finished'?'bg-amber-950/10':''));
                    $stageSection = $groupIsEmbuSolo ? rhStageSectionLabel((string)$r['stage']) : '';
                ?>
                <?php if($groupIsEmbuSolo && $stageSection !== '' && $stageSection !== $lastStageSection): ?>
                <tr class="bg-gradient-to-r from-cyan-950/70 via-slate-900 to-fuchsia-950/50">
                    <td colspan="<?= $tableColspan ?>" class="px-3 py-2.5 border-y border-cyan-800/40">
                        <div class="flex items-center gap-3">
                            <div class="h-px flex-1 bg-gradient-to-r from-transparent via-cyan-500/60 to-cyan-300/20"></div>
                            <span class="inline-flex items-center gap-2 rounded-full border border-cyan-700/50 bg-cyan-950/60 px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em] text-cyan-300 shadow-[0_0_20px_rgba(34,211,238,0.12)]">
                                <span class="h-2 w-2 rounded-full bg-cyan-400"></span>
                                <?= htmlspecialchars($stageSection) ?>
                            </span>
                            <div class="h-px flex-1 bg-gradient-to-r from-cyan-300/20 via-cyan-500/60 to-transparent"></div>
                        </div>
                    </td>
                </tr>
                <?php $lastStageSection = $stageSection; endif; ?>
                <tr id="row-<?= $r['rundown_id'] ?>" class="<?= $rowClass ?> hover:bg-slate-800/40 transition-colors">
                    <?php if($groupIsEmbuSolo): ?>
                    <?php
                        $soloDisplayV34 = rhV34ResolveSoloDisplay($r,$meta,$groupRosterV34);
                        $pesertaSolo = $soloDisplayV34['participant'];
                        $kontingenSolo = $soloDisplayV34['team'];
                    ?>
                    <td class="px-3 py-3 whitespace-nowrap min-w-[120px]">
                        <div class="text-sm font-black text-blue-300"><?= htmlspecialchars($r['game_key']) ?></div>
                        <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500"><?= htmlspecialchars(rhStageWithoutTampilOrder((string)$r['stage'])) ?></div>
                    </td>
                    <td class="px-3 py-3 text-center min-w-[96px]">
                        <span class="v28-court inline-flex items-center justify-center rounded-lg border border-cyan-700/40 bg-slate-950 px-3 py-2 text-[11px] font-black text-cyan-300 shadow-[0_0_18px_rgba(6,182,212,0.08)]">
                            <?= htmlspecialchars(rhCourtLabel($r['court'])) ?>
                        </span>
                    </td>
                    <td class="px-3 py-3 min-w-[320px]">
                        <div class="v28-contingent text-lg font-black tracking-tight text-white"><?= htmlspecialchars($kontingenSolo ?: '-') ?></div>
                        <?php if($pesertaSolo!==''): ?><div class="v28-kenshi mt-1 text-[11px] font-semibold text-amber-300">Kenshi: <?= htmlspecialchars($pesertaSolo) ?></div><?php endif; ?>
                        <?php if($soloDisplayV34['note']!==''): ?><div class="mt-1 text-[10px] text-slate-400"><?= htmlspecialchars($soloDisplayV34['note']) ?></div><?php endif; ?>
                    </td>
                    <td class="px-3 py-3 min-w-[332px]">
                        <?php if(!empty($r['ranking_has_score']) && !empty($r['display_metrics_available'])): ?>
                        <div class="v28-score-grid flex flex-nowrap items-center justify-center gap-1.5 overflow-x-auto whitespace-nowrap">
                            <div class="v28-score-box w-[74px] shrink-0 rounded-lg border border-cyan-900 bg-slate-950/90 px-2 py-1.5 text-center shadow-inner">
                                <div class="metric-label text-[8px] font-black uppercase tracking-wide text-slate-500">K 3</div>
                                <div class="metric-value mt-0.5 text-[11px] font-black text-cyan-300 leading-none"><?= number_format((float)($r['display_active_k'] ?? 0),2) ?></div>
                            </div>
                            <div class="v28-score-box w-[74px] shrink-0 rounded-lg border border-cyan-900 bg-slate-950/90 px-2 py-1.5 text-center shadow-inner">
                                <div class="metric-label text-[8px] font-black uppercase tracking-wide text-slate-500">T 3</div>
                                <div class="metric-value mt-0.5 text-[11px] font-black text-cyan-300 leading-none"><?= number_format((float)($r['display_active_t'] ?? 0),2) ?></div>
                            </div>
                            <div class="v28-score-box w-[74px] shrink-0 rounded-lg border border-cyan-900 bg-slate-950/90 px-2 py-1.5 text-center shadow-inner">
                                <div class="metric-label text-[8px] font-black uppercase tracking-wide text-slate-500">K 1</div>
                                <div class="metric-value mt-0.5 text-[11px] font-black text-cyan-300 leading-none"><?= number_format((float)($r['display_chief_k'] ?? 0),2) ?></div>
                            </div>
                            <div class="v28-score-box w-[74px] shrink-0 rounded-lg border border-cyan-900 bg-slate-950/90 px-2 py-1.5 text-center shadow-inner">
                                <div class="metric-label text-[8px] font-black uppercase tracking-wide text-slate-500">T 1</div>
                                <div class="metric-value mt-0.5 text-[11px] font-black text-cyan-300 leading-none"><?= number_format((float)($r['display_chief_t'] ?? 0),2) ?></div>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="text-center">
                            <div class="text-sm font-black text-slate-500">-</div>
                            <?php if(!empty($r['ranking_has_score'])): ?>
                            <div class="mt-1 text-[8px] font-bold uppercase tracking-wide text-slate-600">Rincian Wasit tidak tersedia</div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-3 text-center min-w-[130px]">
                        <div class="v28-total text-3xl font-black tracking-tight text-amber-300"><?= htmlspecialchars($scoreText) ?></div>
                    </td>
                    <td class="px-3 py-3 text-center min-w-[140px]">
                        <?php if(!empty($r['ranking_has_score']) && !empty($r['ranking_rank'])): ?>
                            <span class="v28-rank inline-flex flex-col items-center justify-center rounded-xl border border-amber-400/50 bg-amber-400 px-4 py-2 shadow-[0_0_24px_rgba(250,204,21,0.18)]">
                                <span class="text-[10px] font-black uppercase tracking-wide text-slate-900">★</span>
                                <span class="v28-rank-label text-[10px] font-black uppercase tracking-wide text-slate-900">Peringkat</span>
                                <span class="v28-rank-number text-lg font-black leading-none text-slate-950"><?= (int)$r['ranking_rank'] ?></span>
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-[10px] font-black uppercase tracking-wide text-slate-500">Belum dinilai</span>
                        <?php endif; ?>
                    </td>
                    <?php else: ?>
                    <td class="px-3 py-3 font-black text-blue-300 whitespace-nowrap"><?= htmlspecialchars($r['game_key']) ?></td>
                    <td class="px-3 py-3 text-slate-300 min-w-[160px]"><?= htmlspecialchars(rhStageWithoutTampilOrder((string)$r['stage'])) ?></td>
                    <td class="px-3 py-3 text-center whitespace-nowrap"><span class="px-2 py-1 rounded-lg bg-slate-950 border border-slate-700 text-[10px] font-bold"><?= htmlspecialchars(rhCourtLabel($r['court'])) ?></span></td>
                    <td class="px-3 py-3 min-w-[230px]"><div class="font-bold text-red-300"><?= htmlspecialchars($r['merah'] ?: '-') ?></div><?php if($r['kontingen_merah']!==''): ?><div class="text-[9px] text-slate-500 mt-1"><?= htmlspecialchars($r['kontingen_merah']) ?></div><?php endif; ?></td>
                    <td class="px-3 py-3 min-w-[230px]"><div class="font-bold text-slate-100"><?= htmlspecialchars($r['putih'] ?: '-') ?></div><?php if($r['kontingen_putih']!==''): ?><div class="text-[9px] text-slate-500 mt-1"><?= htmlspecialchars($r['kontingen_putih']) ?></div><?php endif; ?></td>
                    <td class="px-3 py-3 text-center font-black text-white min-w-[180px]">
                        <span class="whitespace-nowrap"><?= htmlspecialchars($scoreText) ?></span>
                    </td>
                    <td class="px-3 py-3 min-w-[170px] font-bold text-white">
                        <?= htmlspecialchars($r['winner']) ?>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endforeach; ?>

    <div class="text-[10px] text-slate-600 text-center py-3">Data hasil dibaca langsung dari tabel pertandingan existing. Modul ini hanya menyimpan status administratif pelaporan.</div>
</div>
</main>

<div id="toast" class="fixed bottom-5 right-5 z-[9999] hidden max-w-sm rounded-xl border px-4 py-3 text-xs font-bold shadow-2xl"></div>

<script>
const CSRF = <?= json_encode($csrf) ?>;
const IS_ADMIN_SESSION = <?= $isAdmin ? 'true':'false' ?>;
const IS_ADMIN_VIEW = <?= $isAdminView ? 'true':'false' ?>;
const CAN_TOGGLE_REPORT = <?= $canToggleReport ? 'true':'false' ?>;
const IS_OFFICIAL_VIEW = <?= $isOfficialView ? 'true':'false' ?>;
function rhV33ViewUrl(){
    const url = new URL(window.location.href);
    if(IS_OFFICIAL_VIEW){
        const gateway = new URL('rekap_hasil_official.php',url);
        url.pathname = gateway.pathname;
    }
    return url;
}

function rhV29DownloadPdf(){
    const url=rhV33ViewUrl();
    url.searchParams.set('download','pdf');
    window.location.href=url.toString();
}

function refreshHasilOnly(btn){
    if(btn){
        btn.disabled=true;
        btn.textContent='⏳ MEMBACA HASIL...';
    }
    const url=rhV33ViewUrl();
    // Pertahankan filter Kelas/Court/Status/Cari. Parameter ini hanya penanda UI.
    url.searchParams.set('refreshed','1');
    url.searchParams.set('_hasil_ts',String(Date.now()));
    window.location.href=url.toString();
}

function toast(msg, ok=true){
    const el=document.getElementById('toast');
    if(!el) return;
    el.textContent=msg;
    // Gunakan inline style agar notifikasi tetap terlihat walaupun class Tailwind dinamis
    // tidak terbentuk/tertimpa pada browser tertentu.
    el.className='';
    el.style.cssText = [
        'position:fixed',
        'left:50%',
        'top:20px',
        'transform:translateX(-50%)',
        'z-index:2147483647',
        'max-width:calc(100vw - 32px)',
        'padding:12px 18px',
        'border-radius:12px',
        'border:1px solid '+(ok?'#10b981':'#ef4444'),
        'background:'+(ok?'#064e3b':'#7f1d1d'),
        'color:#ffffff',
        'font-size:13px',
        'font-weight:800',
        'box-shadow:0 14px 35px rgba(0,0,0,.45)',
        'display:block',
        'opacity:1',
        'pointer-events:none'
    ].join(';');
    clearTimeout(window.__toastTimer);
    window.__toastTimer=setTimeout(()=>{ el.style.display='none'; },3000);
}

if(new URL(window.location.href).searchParams.get('refreshed')==='1'){
    setTimeout(()=>toast('✅ Refresh selesai. Hasil Randori & Embu terbaru sudah dibaca ulang; tidak ada status yang diubah.',true),120);
}

const reporterInput=document.getElementById('reporterName');
if(reporterInput){
    reporterInput.value=localStorage.getItem('masskenshi_reporter_name') || (IS_ADMIN_VIEW?'ADMIN':'');
    reporterInput.addEventListener('input',()=>localStorage.setItem('masskenshi_reporter_name',reporterInput.value.trim()));
}

async function toggleReport(cb){
    const rid=cb.dataset.rundownId;
    const checked=cb.checked;
    const reporter=(reporterInput?.value||'').trim();
    if(checked && reporter===''){
        cb.checked=false;
        reporterInput?.focus();
        toast('Isi nama Petugas Pelapor terlebih dahulu.',false);
        return;
    }
    cb.disabled=true;
    const fd=new FormData();
    fd.append('action','toggle_report');
    fd.append('csrf',CSRF);
    fd.append('rundown_id',rid);
    fd.append('reported',checked?'1':'0');
    fd.append('reported_by',reporter || (IS_ADMIN_VIEW?'ADMIN':'PANITIA'));
    try{
        const res=await fetch(location.pathname,{method:'POST',body:fd,cache:'no-store',credentials:'same-origin'});
        const data=await res.json();
        if(data.status!=='success') throw new Error(data.message||'Gagal menyimpan.');
        const badge=document.getElementById('badge-'+rid);
        const meta=document.getElementById('meta-'+rid);
        const row=document.getElementById('row-'+rid);
        if(checked){
            if(badge){badge.textContent='SUDAH DILAPORKAN';badge.className='px-2 py-1 rounded-lg bg-emerald-950 border border-emerald-800 text-emerald-300 text-[9px] font-black';}
            if(meta) meta.innerHTML=(data.item.reported_by||'')+'<br>'+(data.item.reported_at||'');
            if(row){row.classList.remove('bg-amber-950/10');row.classList.add('bg-emerald-950/10');}
        }else{
            if(badge){badge.textContent='BELUM DILAPORKAN';badge.className='px-2 py-1 rounded-lg bg-amber-950 border border-amber-800 text-amber-300 text-[9px] font-black';}
            if(meta) meta.textContent='Centang setelah input ke portal';
            if(row){row.classList.remove('bg-emerald-950/10');row.classList.add('bg-amber-950/10');}
        }
        toast(data.message,true);
    }catch(e){
        cb.checked=!checked;
        toast(e.message||'Gagal menyimpan status.',false);
    }finally{ cb.disabled=false; }
}

<?php if ($isAdminView): ?>
let PUBLIC_TOKEN = <?= json_encode($adminToken) ?>;
function publicLink(){ return window.location.origin + window.location.pathname + '?akses=' + PUBLIC_TOKEN; }
async function copyPublicLink(){
    const link = publicLink();
    const btn = document.getElementById('btnCopyPanitia');
    const oldText = btn ? btn.textContent : '';
    let copied = false;

    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(link);
            copied = true;
        } else {
            const ta = document.createElement('textarea');
            ta.value = link;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '0';
            ta.style.left = '-9999px';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            ta.setSelectionRange(0, ta.value.length);
            copied = document.execCommand('copy');
            ta.remove();
        }
    } catch (e) {
        copied = false;
    }

    if (copied) {
        toast('✅ Link Panitia berhasil disalin.', true);
        if (btn) {
            btn.textContent = '✓ LINK TERSALIN';
            btn.disabled = true;
            setTimeout(()=>{
                btn.textContent = oldText || 'SALIN LINK PANITIA';
                btn.disabled = false;
            }, 1800);
        }
        return;
    }

    // Fallback terakhir bila browser memblokir Clipboard API.
    const manual = window.prompt('Browser memblokir salin otomatis. Salin link Panitia berikut:', link);
    toast(manual === null ? 'Salin link dibatalkan.' : 'Link ditampilkan untuk disalin manual.', false);
}
async function adminAction(action,extra={}){
    const fd=new FormData();fd.append('admin_action',action);fd.append('csrf',CSRF);
    Object.entries(extra).forEach(([k,v])=>fd.append(k,v));
    const res=await fetch(location.pathname,{method:'POST',body:fd,cache:'no-store',credentials:'same-origin'});
    const data=await res.json();
    if(data.status!=='success')throw new Error(data.message||'Aksi gagal.');
    return data;
}
async function rotatePublicLink(){
    if(!confirm('Perangkat Panitia lama akan langsung kehilangan akses dan link baru akan dibuat. Lanjutkan?'))return;
    try{const d=await adminAction('rotate_link');PUBLIC_TOKEN=d.token;toast(d.message);setTimeout(()=>location.reload(),700);}catch(e){toast(e.message,false);}
}
async function togglePublicLink(v){
    try{const d=await adminAction('toggle_active',{is_active:String(v)});toast(d.message);setTimeout(()=>location.reload(),700);}catch(e){toast(e.message,false);}
}
<?php endif; ?>

<?php if ($isAdminView): ?>
// Sidebar Admin hanya aktif pada mode Admin. Link Panitia tidak memuat sidebar sama sekali.
(function(){
    const menuBtn = document.getElementById('mobile-menu-btn');
    const sidebar = document.getElementById('sidebar-container');
    const backdrop = document.getElementById('sidebar-backdrop');
    const closeBtn = document.getElementById('sidebar-close-btn');

    function openSidebar(){
        if (sidebar) sidebar.classList.remove('-translate-x-full');
        if (backdrop) backdrop.classList.remove('hidden');
    }
    function closeSidebar(){
        if (sidebar) sidebar.classList.add('-translate-x-full');
        if (backdrop) backdrop.classList.add('hidden');
    }
    if (menuBtn) menuBtn.addEventListener('click', openSidebar);
    if (backdrop) backdrop.addEventListener('click', closeSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
})();
<?php endif; ?>

</script>
</body></html>
