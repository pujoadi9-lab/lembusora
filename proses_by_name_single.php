<?php
/** MassKenshi V5.11 - V5.10 PRESERVED + SAFE INTENTIONAL DELETE
 * Basis: V5.6 source current pengguna.
 * - Tabel finalisasi dipastikan sebelum transaksi dimulai.
 * - Mapping By Name untuk kelas yang sudah tidak aktif di By Number dibersihkan.
 * - Validasi gender/eligibility tetap didelegasikan ke pendaftaran_rules.php.
 * - V5.10: pendaftaran_atlet Randori direkonsiliasi dari seluruh pemetaan_by_name kontingen agar Penimbangan membaca kelas yang sama.
 * - V5.11: SAFE GUARD tetap aktif; pengosongan kelas hanya diizinkan bila berasal dari tombol Hapus Nomor (intentional_delete_v98=1).
 * - Khusus Embu Beregu Campuran:
 *   CAMPURAN = Putra/Putri dapat dipilih dalam satu regu.
 *   SEJENIS = seluruh anggota wajib Putra semua atau Putri semua.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'config.php';
require_once __DIR__ . '/pendaftaran_rules.php';

if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php'); exit;
}

function mkByNameGenderCodeV57(string $raw): string {
    $jk = strtolower(trim($raw));
    if (in_array($jk,['putra','l','m','male','pria','laki-laki','laki laki'],true)) return 'putra';
    if (in_array($jk,['putri','p','f','female','wanita','perempuan'],true)) return 'putri';
    return '';
}

try {
    $sys=(string)($_SESSION['csrf_token']??''); $in=(string)($_POST['csrf_token']??'');
    if($sys===''||$in===''||!hash_equals($sys,$in)) throw new RuntimeException('Token keamanan CSRF tidak valid.');
    $kontingenId=(int)($_SESSION['kontingen_id']??0); $kategori=trim((string)($_POST['kategori_tanding']??''));
    if($kontingenId<=0||$kategori==='') throw new RuntimeException('Kontingen atau kategori tidak valid.');

    $entries=[];
    if(isset($_POST['entries'])&&is_array($_POST['entries'])) {
        foreach($_POST['entries'] as $e){
            $entries[]=[
                'athletes'=>(array)($e['athletes']??[]),
                'waza'=>(array)($e['waza']??[]),
                'regu_mode'=>strtolower(trim((string)($e['regu_mode']??'campuran'))),
                'regu_gender'=>strtolower(trim((string)($e['regu_gender']??'putra'))),
            ];
        }
    } else {
        // kompatibilitas form lama
        $entries[]=[
            'athletes'=>(array)($_POST['mapping_atlet']??[]),
            'waza'=>(array)($_POST['waza']??[]),
            'regu_mode'=>'campuran',
            'regu_gender'=>'putra',
        ];
    }

    // V5.11 SAFE INTENTIONAL DELETE
    // Marker hanya dikirim oleh tombol Hapus Nomor pada pendaftaran_by_name.php.
    // Tanpa marker ini, SAFE GUARD V5.9 tetap memblokir form kosong seperti sebelumnya.
    $intentionalDeleteV511 = ((string)($_POST['intentional_delete_v98'] ?? '0') === '1');

    // V5.7 — server-side guard khusus Embu Beregu Campuran.
    // UI sudah memfilter dropdown, tetapi backend tetap menjadi pengaman final.
    $katLower = strtolower($kategori);
    $isBereguCampuran =
        strpos($katLower,'embu') !== false &&
        strpos($katLower,'beregu') !== false &&
        strpos($katLower,'campuran') !== false;

    if ($isBereguCampuran) {
        $stGender = $pdo->prepare("SELECT jenis_kelamin FROM atlet WHERE id=? AND kontingen_id=? LIMIT 1");

        foreach ($entries as $idx=>$e) {
            $ids = array_values(array_unique(array_map(
                'intval',
                array_filter((array)$e['athletes'], fn($v)=>(int)$v>0)
            )));
            if (!$ids) continue;

            $mode = in_array(($e['regu_mode']??''), ['campuran','sejenis'], true)
                ? (string)$e['regu_mode']
                : 'campuran';

            $gender = in_array(($e['regu_gender']??''), ['putra','putri'], true)
                ? (string)$e['regu_gender']
                : 'putra';

            if ($mode === 'sejenis') {
                foreach ($ids as $aid) {
                    $stGender->execute([$aid,$kontingenId]);
                    $rawGender = (string)($stGender->fetchColumn() ?: '');
                    $actual = mkByNameGenderCodeV57($rawGender);

                    if ($actual === '' || $actual !== $gender) {
                        throw new RuntimeException(
                            'Regu '.($idx+1).' dipilih SEJENIS '.strtoupper($gender).
                            ', tetapi terdapat atlet dengan gender yang tidak sesuai.'
                        );
                    }
                }
            }
        }
    }

    // TRANSACTION SAFE:
    // CREATE TABLE di helper finalisasi dapat implicit commit pada MySQL.
    // Pastikan tabelnya tersedia sebelum beginTransaction().
    if (function_exists('mkRegPastikanTabelFinalisasi')) {
        mkRegPastikanTabelFinalisasi($pdo);
    }

    // Deteksi struktur By Number di luar transaksi.
    $hasByNumberV56 = false;
    $hasByNumberActiveV56 = false;
    try {
        $stTblV56 = $pdo->query("SHOW TABLES LIKE 'pendaftaran_by_number'");
        $hasByNumberV56 = (bool)($stTblV56 && $stTblV56->fetchColumn());

        if ($hasByNumberV56) {
            $stColV56 = $pdo->query("SHOW COLUMNS FROM pendaftaran_by_number LIKE 'is_active'");
            $hasByNumberActiveV56 = (bool)($stColV56 && $stColV56->fetchColumn());
        }
    } catch (Throwable $e) {}

    $pdo->beginTransaction();

    // V5.9 SAFE:
    // AUTO CLEAN MAPPING LAMA DINONAKTIFKAN.
    // Menyimpan satu kelas TIDAK BOLEH menghapus kelas/mapping lain.
    // Pembersihan orphan hanya boleh dilakukan lewat tool audit khusus/manual.

    mkRegValidateSaveKategori($pdo,$kontingenId,$kategori,$entries);

    $eligibility = function_exists('mkRegValidateEligibilityEntries')
        ? mkRegValidateEligibilityEntries($pdo,$kategori,$entries)
        : ['results'=>[],'warnings'=>[],'kelas'=>null];

    // V5.9 SAFE GUARD:
    // Bila kelas ini sebelumnya sudah punya mapping tetapi request tiba-tiba
    // tidak membawa satu pun atlet, JANGAN hapus otomatis.
    $submittedAthleteCountV59 = 0;
    foreach($entries as $eV59){
        foreach((array)($eV59['athletes']??[]) as $aV59){
            if((int)$aV59>0) $submittedAthleteCountV59++;
        }
    }

    // V5.8 WAZA PRESERVE: simpan snapshot mapping lama sebelum DELETE.
    $oldRowsV58 = [];
    try {
        $stOldV58 = $pdo->prepare("SELECT * FROM pemetaan_by_name WHERE kontingen_id=? AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?)) ORDER BY id ASC");
        $stOldV58->execute([$kontingenId,$kategori]);
        $oldRowsV58 = $stOldV58->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}

    if($submittedAthleteCountV59===0 && !empty($oldRowsV58) && !$intentionalDeleteV511){
        throw new RuntimeException(
            'SAFE GUARD: data kelas ini sebelumnya sudah terisi, tetapi form terkirim kosong. '
            .'Penyimpanan dibatalkan agar mapping/Waza lama tidak terhapus.'
        );
    }

    // V5.11:
    // Bila kosong karena tombol Hapus Nomor, pengosongan kelas ini dianggap disengaja.
    // Scope tetap identik dengan proses normal: hanya kontingen login + kategori aktif.
    // Tidak menyentuh master atlet, kelas lain, kontingen lain, drawing, jadwal, nilai, atau hasil.

    // Hanya kelas yang sedang disimpan yang boleh diganti.
    $pdo->prepare("DELETE FROM pemetaan_by_name WHERE kontingen_id=? AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?))")->execute([$kontingenId,$kategori]);

    $kelasIdResolved=(int)(($eligibility['kelas']['id']??0));
    $hasKelasId=false;
    try{$c=$pdo->query("SHOW COLUMNS FROM pemetaan_by_name LIKE 'kelas_id'");$hasKelasId=(bool)($c&&$c->fetchColumn());}catch(Throwable $e){}
    if($hasKelasId){
        $stmt=$pdo->prepare("INSERT INTO pemetaan_by_name (kontingen_id,kategori_tanding,atlet_id,nama_komposisi,waza_1,waza_2,waza_3,waza_4,waza_5,waza_6,kelas_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    }else{
        $stmt=$pdo->prepare("INSERT INTO pemetaan_by_name (kontingen_id,kategori_tanding,atlet_id,nama_komposisi,waza_1,waza_2,waza_3,waza_4,waza_5,waza_6) VALUES (?,?,?,?,?,?,?,?,?,?)");
    }

    $entryNo=0; $saved=0;
    foreach($entries as $e){
        $ids=array_values(array_unique(array_map('intval',array_filter((array)$e['athletes'],fn($v)=>(int)$v>0))));
        if(!$ids) continue; $entryNo++;
        $w=(array)($e['waza']??[]); $namaKomposisi='ENTRI '.$entryNo;

        // Bila seluruh Waza dari form kosong, pertahankan Waza lama yang cocok
        // berdasarkan atlet anggota entri ini. Ini mencegah overwrite kosong karena UI/cache.
        $allWazaBlankV58 = true;
        for($wiV58=1;$wiV58<=6;$wiV58++){
            if(trim((string)($w[$wiV58]??''))!==''){ $allWazaBlankV58=false; break; }
        }
        if($allWazaBlankV58 && !empty($oldRowsV58)){
            $oldMatchV58 = null;
            foreach($oldRowsV58 as $orV58){
                if(in_array((int)($orV58['atlet_id']??0), $ids, true)){
                    $oldMatchV58 = $orV58; break;
                }
            }
            if($oldMatchV58){
                for($wiV58=1;$wiV58<=6;$wiV58++){
                    $w[$wiV58] = (string)($oldMatchV58['waza_'.$wiV58]??'');
                }
            }
        }

        foreach($ids as $aid){
            $params=[
                $kontingenId,
                $kategori,
                $aid,
                $namaKomposisi,
                trim((string)($w[1]??'')),
                trim((string)($w[2]??'')),
                trim((string)($w[3]??'')),
                trim((string)($w[4]??'')),
                trim((string)($w[5]??'')),
                trim((string)($w[6]??''))
            ];
            if($hasKelasId)$params[]=$kelasIdResolved>0?$kelasIdResolved:null;
            $stmt->execute($params);
            $saved++;
        }
    }


    // =====================================================================
    // V5.10 RANDORI REGISTRATION SYNC
    // ---------------------------------------------------------------------
    // Masalah:
    // Penimbangan memakai pendaftaran_atlet.kelas_id sebagai otoritas utama.
    // By Name memakai pemetaan_by_name. Bila atlet dipindah kelas di By Name,
    // baris lama pada pendaftaran_atlet dapat tertinggal dan membuat atlet
    // muncul di kelas berat yang salah.
    //
    // Solusi aman:
    // - HANYA relasi RANDORI milik kontingen ini yang direkonsiliasi.
    // - Sumber desired = seluruh pemetaan_by_name RANDORI kontingen saat ini.
    // - Multi-kelas Randori tetap aman: bila atlet memang dipetakan ke dua
    //   kelas Randori, kedua relasi akan dibangun kembali.
    // - Relasi Embu tidak disentuh.
    // =====================================================================
    $hasPaKelasIdV510 = false;
    try {
        $cPaV510 = $pdo->query("SHOW COLUMNS FROM pendaftaran_atlet LIKE 'kelas_id'");
        $hasPaKelasIdV510 = (bool)($cPaV510 && $cPaV510->fetchColumn());
    } catch (Throwable $e) {}

    if ($hasPaKelasIdV510) {
        // Master Randori untuk resolver kelas_id/nama kategori.
        $randoriByIdV510 = [];
        $randoriByNormV510 = [];
        $normV510 = static function(string $s): string {
            $s = trim($s);
            if (function_exists('mb_strtolower')) $s = mb_strtolower($s,'UTF-8');
            else $s = strtolower($s);
            $s = preg_replace('/[\x{2010}-\x{2015}]/u','-',$s);
            $s = preg_replace('/[^a-z0-9]+/u',' ',$s);
            return preg_replace('/\s+/u',' ',trim((string)$s));
        };

        $stMkV510 = $pdo->query("
            SELECT id,nama_kategori
            FROM master_kelas
            WHERE LOWER(TRIM(COALESCE(jenis_lomba,'')))='randori'
        ");
        foreach (($stMkV510 ? $stMkV510->fetchAll(PDO::FETCH_ASSOC) : []) as $mkV510) {
            $kidV510 = (int)($mkV510['id'] ?? 0);
            $katV510 = trim((string)($mkV510['nama_kategori'] ?? ''));
            if ($kidV510 <= 0 || $katV510 === '') continue;
            $randoriByIdV510[$kidV510] = $katV510;
            $randoriByNormV510[$normV510($katV510)] = [
                'id'=>$kidV510,
                'nama'=>$katV510
            ];
        }

        // Desired Randori = seluruh mapping By Name kontingen ini.
        $desiredRandoriV510 = [];
        $stMapV510 = $pdo->prepare("
            SELECT p.atlet_id,
                   COALESCE(p.kelas_id,0) AS kelas_id,
                   COALESCE(p.kategori_tanding,'') AS kategori_tanding
            FROM pemetaan_by_name p
            INNER JOIN atlet a ON a.id=p.atlet_id
            WHERE p.kontingen_id=?
              AND a.kontingen_id=?
              AND p.atlet_id IS NOT NULL
              AND p.atlet_id>0
            ORDER BY p.id ASC
        ");
        $stMapV510->execute([$kontingenId,$kontingenId]);

        foreach (($stMapV510->fetchAll(PDO::FETCH_ASSOC) ?: []) as $mapV510) {
            $aidV510 = (int)($mapV510['atlet_id'] ?? 0);
            $kidV510 = (int)($mapV510['kelas_id'] ?? 0);
            $katRawV510 = trim((string)($mapV510['kategori_tanding'] ?? ''));

            $resolvedV510 = null;
            if ($kidV510 > 0 && isset($randoriByIdV510[$kidV510])) {
                $resolvedV510 = [
                    'id'=>$kidV510,
                    'nama'=>$randoriByIdV510[$kidV510]
                ];
            } else {
                $keyV510 = $normV510($katRawV510);
                if ($keyV510 !== '' && isset($randoriByNormV510[$keyV510])) {
                    $resolvedV510 = $randoriByNormV510[$keyV510];
                }
            }

            if (!$resolvedV510 || $aidV510 <= 0) continue;

            $keyDesiredV510 = $aidV510.'|'.(int)$resolvedV510['id'];
            $desiredRandoriV510[$keyDesiredV510] = [
                'atlet_id'=>$aidV510,
                'kelas_id'=>(int)$resolvedV510['id'],
                'nama_kategori'=>(string)$resolvedV510['nama']
            ];
        }

        // Hapus seluruh relasi Randori pendaftaran_atlet kontingen ini saja.
        // Embu dan kontingen lain tidak disentuh.
        $randoriIdsV510 = array_keys($randoriByIdV510);
        if ($randoriIdsV510) {
            $phV510 = implode(',', array_fill(0,count($randoriIdsV510),'?'));
            $paramsDelV510 = array_merge([$kontingenId], array_map('intval',$randoriIdsV510));

            $sqlDelV510 = "
                DELETE pa
                FROM pendaftaran_atlet pa
                INNER JOIN atlet a ON a.id=pa.atlet_id
                WHERE a.kontingen_id=?
                  AND (
                        pa.kelas_id IN ($phV510)
                        OR (
                            COALESCE(pa.kelas_id,0)=0
                            AND EXISTS (
                                SELECT 1
                                FROM master_kelas mk
                                WHERE LOWER(TRIM(COALESCE(mk.jenis_lomba,'')))='randori'
                                  AND LOWER(TRIM(mk.nama_kategori))
                                      = LOWER(TRIM(COALESCE(pa.nama_kategori,'')))
                            )
                        )
                      )
            ";
            $pdo->prepare($sqlDelV510)->execute($paramsDelV510);
        }

        // Bangun ulang Randori sesuai By Name authoritative saat ini.
        if ($desiredRandoriV510) {
            $insPaV510 = $pdo->prepare("
                INSERT INTO pendaftaran_atlet (atlet_id,kelas_id,nama_kategori)
                VALUES (?,?,?)
            ");
            foreach ($desiredRandoriV510 as $dV510) {
                $insPaV510->execute([
                    (int)$dV510['atlet_id'],
                    (int)$dV510['kelas_id'],
                    (string)$dV510['nama_kategori']
                ]);
            }
        }
    }

    if(function_exists('mkRegSaveEligibilityAudit')) {
        mkRegSaveEligibilityAudit($pdo,$kategori,$eligibility);
    }

    mkRegBatalkanFinalisasi($pdo,$kontingenId);

    if (!$pdo->inTransaction()) {
        throw new RuntimeException(
            'Transaksi penyimpanan terputus sebelum commit. Data belum dianggap berhasil disimpan.'
        );
    }

    $pdo->commit();

    $warn=(array)($eligibility['warnings']??[]);
    if($intentionalDeleteV511 && $submittedAthleteCountV59===0){
        $_SESSION['notif_pesan']='Nomor pada kelas '.$kategori.' berhasil dihapus. Kelas lain dan data utama tidak diubah. Status finalisasi dikembalikan ke DRAFT.'
            .($warn?' PERLU VERIFIKASI: '.implode(' | ',$warn):'');
    }else{
        $_SESSION['notif_pesan']='Pendaftaran '.$kategori.' berhasil disimpan. '.($entryNo>0?$entryNo.' entri aktif.':'Kelas dikosongkan.').' Status finalisasi dikembalikan ke DRAFT.'
            .($warn?' PERLU VERIFIKASI: '.implode(' | ',$warn):'');
    }
    $_SESSION['notif_tipe']='sukses';

} catch(Throwable $e){
    if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();
    $_SESSION['notif_pesan']='Gagal menyimpan: '.$e->getMessage();
    $_SESSION['notif_tipe']='gagal';
}

header('Location: pendaftaran_by_name.php'); exit;
