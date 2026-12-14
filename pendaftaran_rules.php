<?php
// MassKenshi V5.8 - Rule Engine Pendaftaran + BEREGU CAMPURAN SEJENIS
// HARD GENDER VALIDATION saat Simpan By Name.
// Putra: Putra/L/M/Male/Pria/Laki-laki
// Putri: Putri/P/F/Female/Wanita/Perempuan
// FIX TRANSACTION SAFE: helper finalisasi tidak boleh menjalankan DDL di tengah transaksi.
// FIX: satu atlet boleh mengikuti lebih dari satu kelas Randori selama
//      total nomor, limit per kelas, dan eligibility tetap terpenuhi.
// Sumber aturan: config_aturan_pertandingan_aktif.config_json
// V58: ditambah Eligibility Usia / EDU tanpa menghapus rule V54.
if (is_file(__DIR__ . '/eligibility_engine.php')) {
    require_once __DIR__ . '/eligibility_engine.php';
}

if (!function_exists('mkRegLimit')) {
    function mkRegLimit($v, int $default = 1): int {
        if ($v === 'bebas' || $v === 'unlimited') return 0;
        $n = (int)$v;
        return $n < 0 ? $default : $n;
    }
}

if (!function_exists('mkRegConfigDefault')) {
    function mkRegConfigDefault(): array {
        return [
            'max_nomor_per_atlet' => 3,
            'randori_wajib_embu' => 0,
            'max_berpasangan_per_kontingen_kelas' => 1,
            'max_randori_per_kontingen_kelas' => 1,
            'max_tandoku_per_kontingen_kelas' => 1,
        ];
    }
}

if (!function_exists('mkRegConfig')) {
    function mkRegConfig(PDO $pdo): array {
        $d = mkRegConfigDefault();
        try {
            $st = $pdo->query("SHOW TABLES LIKE 'config_aturan_pertandingan_aktif'");
            if (!$st || !$st->fetchColumn()) return $d;
            $st = $pdo->query("SELECT config_json FROM config_aturan_pertandingan_aktif WHERE id=1 LIMIT 1");
            $raw = $st ? $st->fetchColumn() : false;
            if (!$raw) return $d;
            $cfg = json_decode((string)$raw, true);
            if (!is_array($cfg)) return $d;
            $r = isset($cfg['pendaftaran']) && is_array($cfg['pendaftaran']) ? $cfg['pendaftaran'] : [];
            return [
                'max_nomor_per_atlet' => max(1, min(99, (int)($r['max_nomor_per_atlet'] ?? $d['max_nomor_per_atlet']))),
                'randori_wajib_embu' => !empty($r['randori_wajib_embu']) ? 1 : 0,
                'max_berpasangan_per_kontingen_kelas' => max(0, min(99, (int)($r['max_berpasangan_per_kontingen_kelas'] ?? $d['max_berpasangan_per_kontingen_kelas']))),
                'max_randori_per_kontingen_kelas' => max(0, min(99, (int)($r['max_randori_per_kontingen_kelas'] ?? $d['max_randori_per_kontingen_kelas']))),
                'max_tandoku_per_kontingen_kelas' => max(0, min(99, (int)($r['max_tandoku_per_kontingen_kelas'] ?? $d['max_tandoku_per_kontingen_kelas']))),
            ];
        } catch (Throwable $e) {
            return $d;
        }
    }
}

if (!function_exists('mkRegJenisKategori')) {
    function mkRegJenisKategori(PDO $pdo, string $kategori): array {
        $kategori = trim($kategori);
        $row = null;
        try {
            $st = $pdo->prepare("SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,jumlah_atlet FROM master_kelas WHERE LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 1");
            $st->execute([$kategori]);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {}
        $name = strtolower($kategori . ' ' . ($row['kelompok_tanding'] ?? ''));
        $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
        $isRandori = $jenis === 'randori' || strpos($name, 'randori') !== false;
        $isEmbu = $jenis === 'embu' || strpos($name, 'embu') !== false;
        $isPair = $isEmbu && strpos($name, 'berpasangan') !== false;
        $isTandoku = $isEmbu && (strpos($name, 'tandoku') !== false || strpos($name, 'tandhoku') !== false);
        $isBeregu = $isEmbu && strpos($name, 'beregu') !== false;
        $size = $isPair ? 2 : ($isBeregu ? max(1,(int)($row['jumlah_atlet'] ?? 6)) : 1);
        return compact('row','isRandori','isEmbu','isPair','isTandoku','isBeregu','size');
    }
}

if (!function_exists('mkRegLimitUntukKategori')) {
    function mkRegLimitUntukKategori(PDO $pdo, string $kategori, ?array $cfg = null): int {
        $cfg = $cfg ?: mkRegConfig($pdo);
        $j = mkRegJenisKategori($pdo, $kategori);
        if ($j['isPair']) return (int)$cfg['max_berpasangan_per_kontingen_kelas'];
        if ($j['isRandori']) return (int)$cfg['max_randori_per_kontingen_kelas'];
        if ($j['isTandoku']) return (int)$cfg['max_tandoku_per_kontingen_kelas'];
        return 1; // jenis lain mempertahankan perilaku existing
    }
}

if (!function_exists('mkRegPastikanTabelFinalisasi')) {
    function mkRegPastikanTabelFinalisasi(PDO $pdo): void {
        // V5.6 TRANSACTION SAFE:
        // CREATE TABLE pada MySQL dapat melakukan implicit COMMIT.
        // Karena helper ini juga dipanggil dari proses simpan yang sedang
        // berada di dalam transaction, cek eksistensi tabel terlebih dahulu.
        try {
            $st = $pdo->query("SHOW TABLES LIKE 'pendaftaran_rule_finalisasi'");
            if ($st && $st->fetchColumn()) return;
        } catch (Throwable $e) {}

        // Bila tabel belum ada, DDL hanya boleh dilakukan di luar transaksi.
        if ($pdo->inTransaction()) {
            throw new RuntimeException(
                'Tabel finalisasi pendaftaran belum tersedia. Muat ulang lalu simpan kembali.'
            );
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS pendaftaran_rule_finalisasi (
            kontingen_id INT NOT NULL PRIMARY KEY,
            status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
            config_hash CHAR(64) NULL,
            finalized_at DATETIME NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_prf_status(status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

if (!function_exists('mkRegBatalkanFinalisasi')) {
    function mkRegBatalkanFinalisasi(PDO $pdo, int $kontingenId): void {
        if ($kontingenId <= 0) return;
        try {
            mkRegPastikanTabelFinalisasi($pdo);
            $st=$pdo->prepare("INSERT INTO pendaftaran_rule_finalisasi(kontingen_id,status,config_hash,finalized_at) VALUES (?, 'DRAFT', NULL, NULL)
                ON DUPLICATE KEY UPDATE status='DRAFT',config_hash=NULL,finalized_at=NULL,updated_at=CURRENT_TIMESTAMP");
            $st->execute([$kontingenId]);
        } catch (Throwable $e) {}
    }
}

if (!function_exists('mkRegDistinctKategoriAtlet')) {
    function mkRegDistinctKategoriAtlet(PDO $pdo, int $kontingenId, int $atletId, ?string $excludeKategori=null): array {
        $sql="SELECT DISTINCT TRIM(kategori_tanding) kategori FROM pemetaan_by_name WHERE kontingen_id=? AND atlet_id=? AND atlet_id IS NOT NULL";
        $p=[$kontingenId,$atletId];
        if ($excludeKategori !== null) { $sql.=" AND LOWER(TRIM(kategori_tanding))<>LOWER(TRIM(?))"; $p[]=$excludeKategori; }
        $st=$pdo->prepare($sql); $st->execute($p);
        return array_values(array_filter(array_map('trim',$st->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    }
}


if (!function_exists('mkRegNormalizeGenderV57')) {
    function mkRegNormalizeGenderV57($value): string {
        $g = strtolower(trim((string)$value));

        if (in_array($g, [
            'l','m','putra','male','pria',
            'laki-laki','laki laki'
        ], true)) {
            return 'PUTRA';
        }

        if (in_array($g, [
            'p','f','putri','female',
            'wanita','perempuan'
        ], true)) {
            return 'PUTRI';
        }

        // Gunakan normalizer eligibility bila tersedia sebagai fallback.
        if (function_exists('mkEligibilityNormalizeGender')) {
            try {
                $x = strtoupper(trim((string)mkEligibilityNormalizeGender($value)));
                if (in_array($x, ['PUTRA','PUTRI'], true)) return $x;
            } catch (Throwable $e) {}
        }

        return '';
    }
}

if (!function_exists('mkRegClassGenderRuleV57')) {
    function mkRegClassGenderRuleV57(PDO $pdo, string $kategori): string {
        $kelasId = 0;
        $genderRule = '';

        try {
            $st = $pdo->prepare("
                SELECT id
                FROM master_kelas
                WHERE LOWER(TRIM(nama_kategori))=LOWER(TRIM(?))
                LIMIT 1
            ");
            $st->execute([$kategori]);
            $kelasId = (int)($st->fetchColumn() ?: 0);
        } catch (Throwable $e) {}

        // Prioritaskan rule eligibility kelas jika tersedia dan aktif.
        if ($kelasId > 0) {
            try {
                $st = $pdo->prepare("
                    SELECT gender_rule
                    FROM kelas_eligibility_rule
                    WHERE kelas_id=?
                      AND enabled=1
                      AND UPPER(COALESCE(status_rule,'AKTIF'))='AKTIF'
                    LIMIT 1
                ");
                $st->execute([$kelasId]);
                $genderRule = strtoupper(trim((string)($st->fetchColumn() ?: '')));
            } catch (Throwable $e) {}
        }

        if (in_array($genderRule, ['PUTRA','PUTRI','CAMPURAN'], true)) {
            return $genderRule;
        }

        // Fallback dari nama kelas.
        $name = strtolower(trim($kategori));

        if (
            strpos($name, 'campuran') !== false ||
            strpos($name, 'mixed') !== false
        ) return 'CAMPURAN';

        if (
            strpos($name, 'putri') !== false ||
            strpos($name, 'female') !== false
        ) return 'PUTRI';

        if (
            strpos($name, 'putra') !== false ||
            strpos($name, 'male') !== false
        ) return 'PUTRA';

        return '';
    }
}


/* ============================================================
 * V5.8 — EMBU BEREGU CAMPURAN: MODE CAMPURAN / SEJENIS
 * Sejenis hanya diizinkan untuk Embu Beregu Campuran.
 * Campuran tetap wajib mengandung Putra + Putri.
 * ============================================================ */
if (!function_exists('mkRegIsBereguCampuranV58')) {
    function mkRegIsBereguCampuranV58(PDO $pdo, string $kategori): bool {
        $j = mkRegJenisKategori($pdo, $kategori);
        $name = strtolower(trim($kategori . ' ' . (string)($j['row']['kelompok_tanding'] ?? '')));
        return !empty($j['isEmbu'])
            && !empty($j['isBeregu'])
            && (strpos($name,'campuran') !== false || strpos($name,'mixed') !== false);
    }
}

if (!function_exists('mkRegEntryModeV58')) {
    function mkRegEntryModeV58(array $entry): string {
        $mode = strtolower(trim((string)($entry['regu_mode'] ?? 'campuran')));
        return in_array($mode, ['campuran','sejenis'], true) ? $mode : 'campuran';
    }
}

if (!function_exists('mkRegEntryGenderV58')) {
    function mkRegEntryGenderV58(array $entry): string {
        $g = strtoupper(trim((string)($entry['regu_gender'] ?? '')));
        if ($g === 'L' || $g === 'M' || $g === 'MALE' || $g === 'PRIA') $g = 'PUTRA';
        if ($g === 'P' || $g === 'F' || $g === 'FEMALE' || $g === 'WANITA') $g = 'PUTRI';
        return in_array($g,['PUTRA','PUTRI'],true) ? $g : '';
    }
}

if (!function_exists('mkRegValidateGenderEntriesV57')) {
    function mkRegValidateGenderEntriesV57(
        PDO $pdo,
        string $kategori,
        array $entries
    ): void {
        $rule = mkRegClassGenderRuleV57($pdo, $kategori);
        if ($rule === '') return;

        foreach ($entries as $entryIndex => $entry) {
            $ids = array_values(array_unique(array_filter(
                array_map('intval', (array)($entry['athletes'] ?? [])),
                static fn($v) => $v > 0
            )));

            if (!$ids) continue;

            $ph = implode(',', array_fill(0, count($ids), '?'));
            $st = $pdo->prepare("
                SELECT id,nama_lengkap,jenis_kelamin
                FROM atlet
                WHERE id IN ($ph)
            ");
            $st->execute($ids);

            $rows = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[(int)$r['id']] = $r;
            }

            $putra = 0;
            $putri = 0;

            foreach ($ids as $aid) {
                $a = $rows[$aid] ?? null;
                if (!$a) continue;

                $nama = trim((string)($a['nama_lengkap'] ?? ('Atlet #'.$aid)));
                $gender = mkRegNormalizeGenderV57($a['jenis_kelamin'] ?? '');

                if ($gender === '') {
                    throw new RuntimeException(
                        'Gender atlet '.$nama.' belum dikenali. '
                        .'Gunakan Putra/L/M/Male atau Putri/P/F/Female.'
                    );
                }

                if ($gender === 'PUTRA') $putra++;
                if ($gender === 'PUTRI') $putri++;

                if ($rule === 'PUTRA' && $gender !== 'PUTRA') {
                    throw new RuntimeException(
                        'Atlet '.$nama.' adalah PUTRI, tidak boleh didaftarkan pada kelas PUTRA: '.$kategori.'.'
                    );
                }

                if ($rule === 'PUTRI' && $gender !== 'PUTRI') {
                    throw new RuntimeException(
                        'Atlet '.$nama.' adalah PUTRA, tidak boleh didaftarkan pada kelas PUTRI: '.$kategori.'.'
                    );
                }
            }

            if ($rule === 'CAMPURAN') {
                $isBereguCampuranV58 = mkRegIsBereguCampuranV58($pdo, $kategori);
                $entryModeV58 = mkRegEntryModeV58($entry);

                if ($isBereguCampuranV58 && $entryModeV58 === 'sejenis') {
                    // V5.8: mode SEJENIS sah khusus Embu Beregu Campuran.
                    // Seluruh anggota harus satu gender, sesuai pilihan Putra/Putri.
                    $expectedGenderV58 = mkRegEntryGenderV58($entry);

                    if ($putra > 0 && $putri > 0) {
                        throw new RuntimeException(
                            'Mode SEJENIS tidak valid pada '.$kategori
                            .' (entri '.($entryIndex+1).'). '
                            .'Seluruh anggota harus Putra semua atau Putri semua.'
                        );
                    }

                    $actualGenderV58 = $putra > 0 ? 'PUTRA' : ($putri > 0 ? 'PUTRI' : '');

                    if ($expectedGenderV58 !== '' && $actualGenderV58 !== $expectedGenderV58) {
                        throw new RuntimeException(
                            'Mode SEJENIS '.ucfirst(strtolower($expectedGenderV58))
                            .' tidak sesuai pada '.$kategori
                            .' (entri '.($entryIndex+1).').'
                        );
                    }
                } else {
                    // Mode CAMPURAN tetap mengikuti aturan lama.
                    if ($putra < 1 || $putri < 1) {
                        throw new RuntimeException(
                            'Komposisi CAMPURAN tidak valid pada '.$kategori
                            .' (entri '.($entryIndex+1).'). '
                            .'Minimal harus terdapat 1 Putra dan 1 Putri.'
                        );
                    }
                }
            }
        }
    }
}

if (!function_exists('mkRegValidateSaveKategori')) {
    function mkRegValidateSaveKategori(PDO $pdo, int $kontingenId, string $kategori, array $entries): void {
        $cfg=mkRegConfig($pdo); $j=mkRegJenisKategori($pdo,$kategori); $size=max(1,(int)$j['size']);

        // V5.7 HARD GENDER GUARD:
        // validasi server dilakukan sebelum data kategori disimpan.
        mkRegValidateGenderEntriesV57($pdo, $kategori, $entries);
        $limit=mkRegLimitUntukKategori($pdo,$kategori,$cfg);
        $clean=[]; $allAth=[];
        foreach ($entries as $idx=>$entry) {
            $ids=array_values(array_unique(array_map('intval', array_filter((array)($entry['athletes']??[]), fn($v)=>(int)$v>0))));
            if (!$ids) continue;
            if (count($ids)!==$size) throw new RuntimeException('Entri '.($idx+1).' belum lengkap. Kelas ini membutuhkan '.$size.' atlet per peserta/tim.');
            foreach ($ids as $id) {
                if (isset($allAth[$id])) throw new RuntimeException('Atlet yang sama tidak boleh dipilih dua kali pada kelas yang sama.');
                $allAth[$id]=1;
            }
            $clean[]=['athletes'=>$ids,'waza'=>(array)($entry['waza']??[])];
        }
        if ($limit>0 && count($clean)>$limit) throw new RuntimeException('Batas kelas ini maksimal '.$limit.' '.($j['isPair']?'pasangan':'peserta').' per kontingen.');
        if (!$clean) return;

        // Semua atlet harus benar-benar milik kontingen login.
        $ids=array_keys($allAth); $ph=implode(',',array_fill(0,count($ids),'?'));
        $st=$pdo->prepare("SELECT COUNT(*) FROM atlet WHERE kontingen_id=? AND id IN ($ph)");
        $st->execute(array_merge([$kontingenId],$ids));
        if ((int)$st->fetchColumn()!==count($ids)) throw new RuntimeException('Terdapat atlet yang bukan milik kontingen ini.');

        // Maksimal nomor pertandingan berbeda per atlet (proyeksi setelah kelas ini disimpan).
        foreach ($ids as $aid) {
            $existing=mkRegDistinctKategoriAtlet($pdo,$kontingenId,$aid,$kategori);
            $projected=count($existing)+1;
            if ($projected>(int)$cfg['max_nomor_per_atlet']) {
                $stN=$pdo->prepare("SELECT nama_lengkap FROM atlet WHERE id=? LIMIT 1");$stN->execute([$aid]);$nama=(string)$stN->fetchColumn();
                throw new RuntimeException(($nama?:'Atlet').' akan mengikuti '.$projected.' nomor. Batas aktif maksimal '.$cfg['max_nomor_per_atlet'].' nomor per atlet.');
            }
        }

        // V5.5:
        // Tidak ada larangan tersembunyi "1 atlet = 1 kelas Randori".
        // Atlet boleh mengikuti kelas Randori lain selama:
        // - total nomor tidak melebihi max_nomor_per_atlet,
        // - batas peserta per kontingen pada kelas tersebut tidak terlampaui,
        // - eligibility kelas tetap memenuhi.
        //
        // Duplikasi atlet pada KELAS YANG SAMA tetap ditolak oleh $allAth di atas.
    }
}

if (!function_exists('mkRegAuditKontingen')) {
    function mkRegAuditKontingen(PDO $pdo, int $kontingenId): array {
        $cfg=mkRegConfig($pdo); $issues=[];
        $st=$pdo->prepare("SELECT p.id,p.atlet_id,p.kategori_tanding,a.nama_lengkap,mk.jenis_lomba,mk.kelompok_tanding,mk.jumlah_atlet
            FROM pemetaan_by_name p LEFT JOIN atlet a ON a.id=p.atlet_id
            LEFT JOIN master_kelas mk ON LOWER(TRIM(mk.nama_kategori))=LOWER(TRIM(p.kategori_tanding))
            WHERE p.kontingen_id=? AND p.atlet_id IS NOT NULL ORDER BY p.id");
        $st->execute([$kontingenId]); $rows=$st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $byAth=[]; $byKat=[];
        foreach($rows as $r){$aid=(int)$r['atlet_id'];$kat=trim((string)$r['kategori_tanding']);$byAth[$aid]['name']=$r['nama_lengkap']?:('Atlet #'.$aid);$byAth[$aid]['cats'][$kat]=$r;$byKat[$kat][]=$r;}
        foreach($byAth as $aid=>$d){
            $n=count($d['cats']??[]); if($n>(int)$cfg['max_nomor_per_atlet'])$issues[]=$d['name'].' mengikuti '.$n.' nomor (maksimal '.$cfg['max_nomor_per_atlet'].').';
            if(!empty($cfg['randori_wajib_embu'])){
                $hasR=false;$hasE=false;foreach(($d['cats']??[]) as $r){$jenis=strtolower(trim((string)($r['jenis_lomba']??'')));$kat=strtolower((string)$r['kategori_tanding']);if($jenis==='randori'||strpos($kat,'randori')!==false)$hasR=true;if($jenis==='embu'||strpos($kat,'embu')!==false)$hasE=true;}
                if($hasR&&!$hasE)$issues[]=$d['name'].' mengikuti Randori tetapi belum mengikuti minimal 1 nomor Embu.';
            }
        }
        foreach($byKat as $kat=>$rr){
            $j=mkRegJenisKategori($pdo,$kat);$size=max(1,(int)$j['size']);$count=(int)ceil(count($rr)/$size);$lim=mkRegLimitUntukKategori($pdo,$kat,$cfg);
            if($lim>0&&$count>$lim)$issues[]=$kat.' berisi '.$count.' '.($j['isPair']?'pasangan':'peserta').' (maksimal '.$lim.').';
            if(count($rr)%$size!==0)$issues[]=$kat.' memiliki komposisi atlet yang belum lengkap.';
        }
        $eligAudit = function_exists('mkRegAuditEligibilityKontingen')
            ? mkRegAuditEligibilityKontingen($pdo,$kontingenId)
            : ['ok'=>true,'issues'=>[],'warnings'=>[]];
        foreach((array)($eligAudit['issues']??[]) as $ei)$issues[]=$ei;
        if(function_exists('mkRegEligibilityConfigHash'))$cfg['_eligibility_hash']=mkRegEligibilityConfigHash($pdo);
        return ['ok'=>!$issues,'issues'=>$issues,'config'=>$cfg,'jumlah_atlet'=>count($byAth),'jumlah_kelas'=>count($byKat),'eligibility'=>$eligAudit];
    }
}

if (!function_exists('mkRegFinalisasi')) {
    function mkRegFinalisasi(PDO $pdo, int $kontingenId): array {
        $audit=mkRegAuditKontingen($pdo,$kontingenId);
        if(!$audit['ok']) return $audit;
        mkRegPastikanTabelFinalisasi($pdo);
        $hash=hash('sha256',json_encode($audit['config'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $st=$pdo->prepare("INSERT INTO pendaftaran_rule_finalisasi(kontingen_id,status,config_hash,finalized_at) VALUES (?, 'FINAL', ?, NOW()) ON DUPLICATE KEY UPDATE status='FINAL',config_hash=VALUES(config_hash),finalized_at=NOW(),updated_at=CURRENT_TIMESTAMP");
        $st->execute([$kontingenId,$hash]);
        return $audit;
    }
}


/* ============================================================
 * V58 - ELIGIBILITY REGISTRATION INTEGRATION
 * ============================================================ */

if (!function_exists('mkRegEligibilityAtletData')) {
    function mkRegEligibilityAtletData(PDO $pdo, int $atletId): ?array {
        try {
            $sql = "SELECT a.id,a.nama_lengkap,a.jenis_kelamin,a.tanggal_lahir,a.tingkatan_sabuk,
                           ep.jenjang_pendidikan,ep.kelas_sekolah,ep.nama_sekolah,ep.nisn,ep.status_verifikasi AS status_edu
                    FROM atlet a
                    LEFT JOIN atlet_education_profile ep ON ep.atlet_id=a.id
                    WHERE a.id=? LIMIT 1";
            $st=$pdo->prepare($sql);$st->execute([$atletId]);
            $r=$st->fetch(PDO::FETCH_ASSOC);
            return $r?:null;
        } catch(Throwable $e) {
            try {
                $st=$pdo->prepare("SELECT id,nama_lengkap,jenis_kelamin,tanggal_lahir,tingkatan_sabuk FROM atlet WHERE id=? LIMIT 1");
                $st->execute([$atletId]);
                $r=$st->fetch(PDO::FETCH_ASSOC);
                if(!$r)return null;
                $r['jenjang_pendidikan']=null;$r['kelas_sekolah']=null;$r['nama_sekolah']=null;$r['nisn']=null;$r['status_edu']=null;
                return $r;
            } catch(Throwable $e2){ return null; }
        }
    }
}

if (!function_exists('mkRegEligibilityStatusKategori')) {
    function mkRegEligibilityStatusKategori(PDO $pdo,string $kategori,array $atlet): array {
        if(!function_exists('mkEligibilityEngineAktif') || !mkEligibilityEngineAktif($pdo)) {
            return ['kelas'=>null,'preview'=>[
                'engine_active'=>false,'status'=>'BELUM_DINILAI','blocking'=>false,
                'messages'=>['Eligibility Engine OFF.']
            ]];
        }
        $kelas=function_exists('mkEligibilityResolveKelasByKategori')
            ? mkEligibilityResolveKelasByKategori($pdo,$kategori)
            : null;
        if(!$kelas){
            return ['kelas'=>null,'preview'=>[
                'engine_active'=>true,'status'=>'BELUM_DINILAI','blocking'=>false,
                'messages'=>['Kategori belum dapat dipetakan ke master kelas V58; kompatibilitas lama tetap dipakai.']
            ]];
        }
        $preview=mkEligibilityPreview($pdo,$atlet,(int)$kelas['id'],null);
        return ['kelas'=>$kelas,'preview'=>$preview];
    }
}

if (!function_exists('mkRegValidateEligibilityEntries')) {
    function mkRegValidateEligibilityEntries(PDO $pdo,string $kategori,array $entries): array {
        $out=['results'=>[],'warnings'=>[],'kelas'=>null];

        if(!function_exists('mkEligibilityEngineAktif') || !mkEligibilityEngineAktif($pdo)) return $out;

        $kelas=mkEligibilityResolveKelasByKategori($pdo,$kategori);
        if(!$kelas) return $out;

        $rule=mkEligibilityRuleKelas($pdo,(int)$kelas['id']);
        if(empty($rule['enabled']) || ($rule['status_rule']??'AKTIF')!=='AKTIF') return $out;

        $out['kelas']=$kelas;
        $errors=[];

        foreach($entries as $idx=>$entry){
            $ids=array_values(array_unique(array_map('intval',array_filter((array)($entry['athletes']??[]),fn($v)=>(int)$v>0))));
            if(!$ids) continue;

            $entryResults=[];
            $genderSeen=[];
            $mainAgeCount=0;

            foreach($ids as $aid){
                $a=mkRegEligibilityAtletData($pdo,$aid);
                if(!$a){$errors[]='Atlet #'.$aid.' tidak ditemukan.';continue;}

                $pv=mkEligibilityPreview($pdo,$a,(int)$kelas['id'],null);
                $status=(string)($pv['status']??'BELUM_DINILAI');
                $nama=(string)($a['nama_lengkap']??('Atlet #'.$aid));

                $out['results'][]=['atlet'=>$a,'preview'=>$pv,'kelas'=>$kelas,'entry_index'=>$idx];
                $entryResults[]=['atlet'=>$a,'preview'=>$pv];

                $g=function_exists('mkEligibilityNormalizeGender')
                    ? mkEligibilityNormalizeGender($a['jenis_kelamin']??'')
                    : strtoupper(trim((string)($a['jenis_kelamin']??'')));
                if($g!=='')$genderSeen[$g]=1;

                if($status==='SESUAI')$mainAgeCount++;

                if($status==='TIDAK_MEMENUHI'){
                    $errors[]=$nama.': '.implode(' ',(array)($pv['messages']??['Tidak memenuhi rule eligibility.']));
                } elseif($status==='PERLU_VERIFIKASI'){
                    $out['warnings'][]=$nama.': '.implode(' ',(array)($pv['messages']??['Perlu verifikasi.']));
                }
            }

            // V5.8 — Untuk kelas campuran:
            // - mode CAMPURAN: minimal ada Putra + Putri;
            // - mode SEJENIS khusus Embu Beregu Campuran: boleh Putra semua / Putri semua.
            if(($rule['gender_rule']??'ANY')==='CAMPURAN' && count($ids)>1){
                $isBereguCampuranV58 = mkRegIsBereguCampuranV58($pdo, $kategori);
                $entryModeV58 = mkRegEntryModeV58($entry);

                if ($isBereguCampuranV58 && $entryModeV58 === 'sejenis') {
                    if(!empty($genderSeen['PUTRA']) && !empty($genderSeen['PUTRI'])){
                        $errors[]='Entri '.($idx+1).' mode SEJENIS harus seluruhnya Putra atau seluruhnya Putri.';
                    }

                    $expectedGenderV58 = mkRegEntryGenderV58($entry);
                    if($expectedGenderV58 !== ''){
                        $hasExpectedV58 = !empty($genderSeen[$expectedGenderV58]);
                        $otherV58 = $expectedGenderV58 === 'PUTRA' ? 'PUTRI' : 'PUTRA';
                        if(!$hasExpectedV58 || !empty($genderSeen[$otherV58])){
                            $errors[]='Entri '.($idx+1).' mode SEJENIS '.$expectedGenderV58.' tidak sesuai dengan gender atlet.';
                        }
                    }
                } else {
                    if(empty($genderSeen['PUTRA']) || empty($genderSeen['PUTRI'])){
                        $errors[]='Entri '.($idx+1).' pada kelas campuran harus memiliki komposisi Putra dan Putri.';
                    }
                }
            }

            // Jika age up dipakai untuk pasangan/regu, minimal satu anggota harus berada pada kelompok usia utama.
            if(
                !empty($rule['require_main_age_member'])
                && count($ids)>1
                && $mainAgeCount===0
            ){
                $allAgeUp=true;
                foreach($entryResults as $er){
                    if(($er['preview']['status']??'')!=='NAIK_KATEGORI'){$allAgeUp=false;break;}
                }
                if($allAgeUp){
                    $errors[]='Entri '.($idx+1).' harus memiliki minimal 1 atlet yang berada pada kelompok usia utama.';
                }
            }
        }

        if($errors){
            throw new RuntimeException("Eligibility tidak memenuhi: ".implode(' | ',$errors));
        }

        return $out;
    }
}

if (!function_exists('mkRegSaveEligibilityAudit')) {
    function mkRegSaveEligibilityAudit(PDO $pdo,string $kategori,array $elig): void {
        if(empty($elig['results']))return;
        foreach($elig['results'] as $r){
            $a=$r['atlet']??[];$pv=$r['preview']??[];$kelas=$r['kelas']??[];
            $aid=(int)($a['id']??0);$kid=(int)($kelas['id']??0);
            if($aid<=0||$kid<=0)continue;
            $status=(string)($pv['status']??'BELUM_DINILAI');
            $usia=isset($pv['usia'])&&$pv['usia']!==null?(int)$pv['usia']:null;
            $kelasSekolah=isset($a['kelas_sekolah'])&&$a['kelas_sekolah']!==null?(int)$a['kelas_sekolah']:null;
            $detail=[
                'kategori'=>$kategori,
                'mode'=>$pv['mode']??null,
                'messages'=>$pv['messages']??[],
                'rule'=>$pv['rule']??null,
            ];
            try{
                $st=$pdo->prepare("INSERT INTO eligibility_validation_log
                    (atlet_id,kelas_id,pendaftaran_id,status_validasi,usia_hasil,kelas_sekolah_hasil,detail_json,sumber_validasi,validated_at)
                    VALUES (?,?,NULL,?,?,?,?, 'OTOMATIS', NOW())");
                $st->execute([$aid,$kid,$status,$usia,$kelasSekolah,json_encode($detail,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
            }catch(Throwable $e){}
            try{
                $snap=[
                    'global'=>function_exists('mkEligibilityConfig')?mkEligibilityConfig($pdo):[],
                    'rule'=>$pv['rule']??[],
                    'kategori'=>$kategori
                ];
                $st=$pdo->prepare("INSERT INTO eligibility_rule_snapshot(pendaftaran_id,atlet_id,kelas_id,config_json) VALUES(NULL,?,?,?)");
                $st->execute([$aid,$kid,json_encode($snap,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
            }catch(Throwable $e){}
        }
    }
}

if (!function_exists('mkRegEligibilityConfigHash')) {
    function mkRegEligibilityConfigHash(PDO $pdo): string {
        if(!function_exists('mkEligibilityConfig'))return '';
        $payload=['global'=>mkEligibilityConfig($pdo),'rules'=>[]];
        try{$payload['rules']=$pdo->query("SELECT * FROM kelas_eligibility_rule ORDER BY kelas_id")->fetchAll(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e){}
        return hash('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
}

if (!function_exists('mkRegAuditEligibilityKontingen')) {
    function mkRegAuditEligibilityKontingen(PDO $pdo,int $kontingenId): array {
        $issues=[];$warnings=[];
        if(!function_exists('mkEligibilityEngineAktif') || !mkEligibilityEngineAktif($pdo)){
            return ['ok'=>true,'issues'=>[],'warnings'=>[]];
        }

        try{
            $st=$pdo->prepare("SELECT p.kategori_tanding,p.nama_komposisi,p.atlet_id
                FROM pemetaan_by_name p
                WHERE p.kontingen_id=? AND p.atlet_id IS NOT NULL
                ORDER BY p.kategori_tanding,p.nama_komposisi,p.id");
            $st->execute([$kontingenId]);$rows=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
        }catch(Throwable $e){return ['ok'=>true,'issues'=>[],'warnings'=>[]];}

        $groups=[];
        foreach($rows as $r){
            $kat=trim((string)$r['kategori_tanding']);
            $grp=trim((string)($r['nama_komposisi']??''));
            if($grp==='')$grp='__legacy__';
            $groups[$kat][$grp][]=(int)$r['atlet_id'];
        }

        foreach($groups as $kat=>$gs){
            $entries=[];
            $j=mkRegJenisKategori($pdo,$kat);$size=max(1,(int)($j['size']??1));
            foreach($gs as $gk=>$ids){
                $chunks = ($gk==='__legacy__' && count($ids)>$size)
                    ? array_chunk($ids,$size)
                    : [$ids];

                foreach($chunks as $chunk){
                    $entryAuditV58=['athletes'=>$chunk,'waza'=>[]];

                    // Mode regu tidak memiliki kolom DB tersendiri.
                    // Untuk data yang SUDAH tersimpan, infer SEJENIS bila kelas adalah
                    // Embu Beregu Campuran dan seluruh anggota mempunyai gender sama.
                    if(mkRegIsBereguCampuranV58($pdo,$kat) && count($chunk)>1){
                        $seenV58=[];
                        foreach($chunk as $aidV58){
                            $aV58=mkRegEligibilityAtletData($pdo,(int)$aidV58);
                            if(!$aV58)continue;
                            $gV58=mkRegNormalizeGenderV57($aV58['jenis_kelamin']??'');
                            if($gV58!=='')$seenV58[$gV58]=1;
                        }
                        if(count($seenV58)===1){
                            $entryAuditV58['regu_mode']='sejenis';
                            $entryAuditV58['regu_gender']=strtolower((string)array_key_first($seenV58));
                        }else{
                            $entryAuditV58['regu_mode']='campuran';
                        }
                    }

                    $entries[]=$entryAuditV58;
                }
            }
            try{
                $res=mkRegValidateEligibilityEntries($pdo,$kat,$entries);
                foreach((array)($res['warnings']??[]) as $w)$warnings[]=$kat.' — '.$w;
            }catch(Throwable $e){
                $issues[]=$kat.' — '.$e->getMessage();
            }
        }

        // PERLU_VERIFIKASI menahan finalisasi, tetapi pendaftaran tetap boleh disimpan.
        foreach($warnings as $w)$issues[]='PERLU VERIFIKASI: '.$w;

        return ['ok'=>!$issues,'issues'=>$issues,'warnings'=>$warnings];
    }
}