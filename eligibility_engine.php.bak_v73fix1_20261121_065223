<?php
/**
 * MASSKENSHI V73 FIX1 - AUTO EVENT DATE + ADMIN ELIGIBILITY QUEUE
 * - Usia berdasarkan tanggal acuan resmi
 * - EDU: jenjang + kelas sekolah + verifikasi opsional
 * - Gender dan tingkatan per kelas
 * - Helper readiness untuk Database Kenshi
 * - Read-only terhadap data pertandingan; hanya evaluasi eligibility
 * - V73 FIX1: tanggal kejuaraan otomatis dari event aktif/persiapan yang tidak ambigu
 * - V73 FIX1: metadata sumber tanggal untuk UI/admin checker
 */

if (!function_exists('mkEligibilityConfig')) {

    function mkEligibilityConfig(PDO $pdo): array
    {
        $default = [
            'enabled' => false,
            'mode_klasifikasi' => 'USIA',
            'tanggal_acuan_mode' => 'TANGGAL_KEJUARAAN',
            'tanggal_acuan_tetap' => null,
            'tanggal_kejuaraan' => null,
            'allow_age_up_default' => false,
            'allow_age_down_default' => false,
            'require_main_age_member_default' => true,
            'require_edu_verified_default' => false,
        ];

        try {
            $stmt = $pdo->query("SELECT * FROM config_eligibility_kejuaraan WHERE id = 1 LIMIT 1");
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
            if (!$row) return $default;

            $mode = strtoupper(trim((string)($row['mode_klasifikasi'] ?? 'USIA')));
            if (!in_array($mode, ['USIA','EDU','USIA_EDU'], true)) $mode = 'USIA';
            $tanggalMode = strtoupper(trim((string)($row['tanggal_acuan_mode'] ?? 'TANGGAL_KEJUARAAN')));
            if (!in_array($tanggalMode, ['TANGGAL_KEJUARAAN','TANGGAL_TETAP'], true)) $tanggalMode = 'TANGGAL_KEJUARAAN';

            return [
                'enabled' => (int)($row['enabled'] ?? 0) === 1,
                'mode_klasifikasi' => $mode,
                'tanggal_acuan_mode' => $tanggalMode,
                'tanggal_acuan_tetap' => !empty($row['tanggal_acuan_tetap']) ? (string)$row['tanggal_acuan_tetap'] : null,
                'tanggal_kejuaraan' => !empty($row['tanggal_kejuaraan']) ? (string)$row['tanggal_kejuaraan'] : null,
                'allow_age_up_default' => (int)($row['allow_age_up_default'] ?? 0) === 1,
                'allow_age_down_default' => (int)($row['allow_age_down_default'] ?? 0) === 1,
                'require_main_age_member_default' => (int)($row['require_main_age_member_default'] ?? 1) === 1,
                'require_edu_verified_default' => (int)($row['require_edu_verified_default'] ?? 0) === 1,
            ];
        } catch (Throwable $e) {
            return $default;
        }
    }

    function mkEligibilityEngineAktif(PDO $pdo): bool
    {
        return !empty(mkEligibilityConfig($pdo)['enabled']);
    }

    function mkEligibilityNormalizeGender($value): string
    {
        $v = strtoupper(trim((string)$value));
        if (in_array($v, ['PUTRA','L','PRIA','LAKI-LAKI','LAKI LAKI'], true)) return 'PUTRA';
        if (in_array($v, ['PUTRI','P','WANITA','PEREMPUAN'], true)) return 'PUTRI';
        return '';
    }

    function mkEligibilityNormalizeJenjang($value): string
    {
        $v = strtoupper(trim((string)$value));
        $v = preg_replace('/\s+/u', '_', $v);
        $map = [
            'SEKOLAH_DASAR'=>'SD','MI'=>'SD','SD_SEDERAJAT'=>'SD',
            'SEKOLAH_MENENGAH_PERTAMA'=>'SMP','MTS'=>'SMP','SMP_SEDERAJAT'=>'SMP',
            'SEKOLAH_MENENGAH_ATAS'=>'SMA','SMK'=>'SMA','MA'=>'SMA','SMA_SEDERAJAT'=>'SMA','SMK_SEDERAJAT'=>'SMA',
            'PT'=>'PERGURUAN_TINGGI','KULIAH'=>'PERGURUAN_TINGGI','UNIVERSITAS'=>'PERGURUAN_TINGGI',
        ];
        if (isset($map[$v])) $v = $map[$v];
        if (in_array($v, ['SD','SMP','SMA','PERGURUAN_TINGGI','LAINNYA'], true)) return $v;
        return $v;
    }

    function mkEligibilityTingkatanScore($value): ?int
    {
        $v = strtoupper(trim((string)$value));
        if ($v === '') return null;
        $v = str_replace(['KYU KENSHI','KYUKENSHI'], 'KYU', $v);
        if (preg_match('/(?:KYU\s*(\d+)|(\d+)\s*KYU)/u', $v, $m)) {
            $n = (int)(!empty($m[1]) ? $m[1] : ($m[2] ?? 0));
            if ($n < 1 || $n > 20) return null;
            return 100 - $n; // Kyu 6 < Kyu 1 < Dan 1
        }
        if (preg_match('/(?:DAN\s*(\d+)|(\d+)\s*DAN)/u', $v, $m)) {
            $n = (int)(!empty($m[1]) ? $m[1] : ($m[2] ?? 0));
            if ($n < 1 || $n > 20) return null;
            return 100 + $n;
        }
        if (strpos($v, 'YUDANSHA') !== false) return 101;
        return null;
    }

    function mkEligibilityResolveKelasByKategori(PDO $pdo, string $kategori): ?array
    {
        $kategori = trim($kategori);
        if ($kategori === '') return null;
        try {
            $st = $pdo->prepare("SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,jumlah_atlet,status_aktif FROM master_kelas WHERE LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 1");
            $st->execute([$kategori]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if ($r) return $r;

            $norm = static function(string $s): string {
                $s = function_exists('mb_strtoupper') ? mb_strtoupper(trim($s), 'UTF-8') : strtoupper(trim($s));
                $s = str_replace(['–','—','−'], '-', $s);
                $s = preg_replace('/\s+/u', ' ', $s);
                $s = preg_replace('/\s*-\s*/u', '-', $s);
                return $s;
            };
            $needle = $norm($kategori);
            $rows = $pdo->query("SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,jumlah_atlet,status_aktif FROM master_kelas WHERE COALESCE(status_aktif,1)=1")
                ->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $found = [];
            foreach ($rows as $row) {
                if ($norm((string)$row['nama_kategori']) === $needle) $found[] = $row;
            }
            return count($found) === 1 ? $found[0] : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    function mkEligibilityRuleKelas(PDO $pdo, int $kelasId): array
    {
        $global = mkEligibilityConfig($pdo);
        $default = [
            'kelas_id' => $kelasId,
            'enabled' => false,
            'mode_klasifikasi' => 'INHERIT',
            'usia_min' => null,
            'usia_max' => null,
            'kelas_sekolah_min' => null,
            'kelas_sekolah_max' => null,
            'jenjang_pendidikan_rule' => 'ANY',
            'require_edu_verified' => $global['require_edu_verified_default'],
            'allow_age_up' => $global['allow_age_up_default'],
            'allow_age_down' => $global['allow_age_down_default'],
            'require_main_age_member' => $global['require_main_age_member_default'],
            'gender_rule' => 'ANY',
            'tingkatan_min' => null,
            'tingkatan_max' => null,
            'status_rule' => 'AKTIF',
            'catatan' => null,
        ];
        if ($kelasId <= 0) return $default;

        try {
            $st = $pdo->prepare("SELECT * FROM kelas_eligibility_rule WHERE kelas_id=? LIMIT 1");
            $st->execute([$kelasId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) return $default;

            $mode = strtoupper(trim((string)($row['mode_klasifikasi'] ?? 'INHERIT')));
            if (!in_array($mode, ['INHERIT','USIA','EDU','USIA_EDU'], true)) $mode = 'INHERIT';
            $gender = strtoupper(trim((string)($row['gender_rule'] ?? 'ANY')));
            if (!in_array($gender, ['ANY','PUTRA','PUTRI','CAMPURAN'], true)) $gender = 'ANY';
            $jenjang = mkEligibilityNormalizeJenjang($row['jenjang_pendidikan_rule'] ?? 'ANY');
            if (!in_array($jenjang, ['ANY','SD','SMP','SMA','PERGURUAN_TINGGI','LAINNYA'], true)) $jenjang = 'ANY';

            return [
                'kelas_id' => $kelasId,
                'enabled' => (int)($row['enabled'] ?? 0) === 1,
                'mode_klasifikasi' => $mode,
                'usia_min' => $row['usia_min'] !== null ? (int)$row['usia_min'] : null,
                'usia_max' => $row['usia_max'] !== null ? (int)$row['usia_max'] : null,
                'kelas_sekolah_min' => $row['kelas_sekolah_min'] !== null ? (int)$row['kelas_sekolah_min'] : null,
                'kelas_sekolah_max' => $row['kelas_sekolah_max'] !== null ? (int)$row['kelas_sekolah_max'] : null,
                'jenjang_pendidikan_rule' => $jenjang,
                'require_edu_verified' => array_key_exists('require_edu_verified',$row) && $row['require_edu_verified'] !== null
                    ? (int)$row['require_edu_verified'] === 1
                    : $global['require_edu_verified_default'],
                'allow_age_up' => $row['allow_age_up'] !== null ? (int)$row['allow_age_up'] === 1 : $global['allow_age_up_default'],
                'allow_age_down' => $row['allow_age_down'] !== null ? (int)$row['allow_age_down'] === 1 : $global['allow_age_down_default'],
                'require_main_age_member' => $row['require_main_age_member'] !== null ? (int)$row['require_main_age_member'] === 1 : $global['require_main_age_member_default'],
                'gender_rule' => $gender,
                'tingkatan_min' => !empty($row['tingkatan_min']) ? trim((string)$row['tingkatan_min']) : null,
                'tingkatan_max' => !empty($row['tingkatan_max']) ? trim((string)$row['tingkatan_max']) : null,
                'status_rule' => strtoupper(trim((string)($row['status_rule'] ?? 'AKTIF'))),
                'catatan' => !empty($row['catatan']) ? trim((string)$row['catatan']) : null,
            ];
        } catch (Throwable $e) {
            return $default;
        }
    }

    function mkEligibilityModeEfektif(PDO $pdo, int $kelasId): string
    {
        $global = mkEligibilityConfig($pdo);
        $rule = mkEligibilityRuleKelas($pdo, $kelasId);
        return $rule['mode_klasifikasi'] !== 'INHERIT' ? $rule['mode_klasifikasi'] : $global['mode_klasifikasi'];
    }

    function mkHitungUsiaPadaTanggal(?string $tanggalLahir, ?string $tanggalAcuan): ?int
    {
        if (empty($tanggalLahir) || empty($tanggalAcuan)) return null;
        try {
            $lahir = new DateTimeImmutable($tanggalLahir);
            $acuan = new DateTimeImmutable($tanggalAcuan);
            if ($acuan < $lahir) return null;
            return (int)$lahir->diff($acuan)->y;
        } catch (Throwable $e) {
            return null;
        }
    }

    function mkEligibilityEventContext(PDO $pdo): array
    {
        $empty = [
            'event_id'=>null, 'nama'=>null, 'kode'=>null, 'status'=>null,
            'tanggal_mulai'=>null, 'tanggal_selesai'=>null,
            'source'=>'NONE', 'ambiguous'=>false, 'message'=>'Event kejuaraan belum terdeteksi.'
        ];

        try {
            $exists=$pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='mk_events'");
            $exists->execute();
            if ((int)$exists->fetchColumn() !== 1) return $empty;
        } catch (Throwable $e) { return $empty; }

        $fetchId = static function(PDO $pdo, int $id): ?array {
            if ($id <= 0) return null;
            try {
                $st=$pdo->prepare("SELECT id,nama,kode,status,tanggal_mulai,tanggal_selesai FROM mk_events WHERE id=? AND status<>'arsip' LIMIT 1");
                $st->execute([$id]);
                $r=$st->fetch(PDO::FETCH_ASSOC);
                return $r ?: null;
            } catch (Throwable $e) { return null; }
        };

        // Bila halaman berjalan di portal Admin Event, event user adalah sumber paling kuat.
        try {
            if (isset($_SESSION) && !empty($_SESSION['mke_user_id'])) {
                $st=$pdo->prepare("SELECT e.id,e.nama,e.kode,e.status,e.tanggal_mulai,e.tanggal_selesai FROM mk_event_users u JOIN mk_events e ON e.id=u.event_id WHERE u.id=? AND u.is_active=1 AND e.status<>'arsip' LIMIT 1");
                $st->execute([(int)$_SESSION['mke_user_id']]);
                if ($r=$st->fetch(PDO::FETCH_ASSOC)) {
                    return array_merge($empty,$r,['event_id'=>(int)$r['id'],'source'=>'EVENT_LOGIN','message'=>'Tanggal mengikuti event pada sesi Admin Event.']);
                }
            }
        } catch (Throwable $e) {}

        // Kompatibilitas bila modul lain menyimpan event aktif di session.
        foreach (['mk_event_id','current_event_id','event_id'] as $key) {
            if (isset($_SESSION) && !empty($_SESSION[$key])) {
                $r=$fetchId($pdo,(int)$_SESSION[$key]);
                if ($r) return array_merge($empty,$r,['event_id'=>(int)$r['id'],'source'=>'EVENT_SESSION','message'=>'Tanggal mengikuti event aktif pada sesi aplikasi.']);
            }
        }

        $selectByStatus = static function(PDO $pdo, string $status): array {
            try {
                $st=$pdo->prepare("SELECT id,nama,kode,status,tanggal_mulai,tanggal_selesai FROM mk_events WHERE status=? ORDER BY id DESC");
                $st->execute([$status]);
                return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) { return []; }
        };

        // Prioritas pertama: tepat satu event berstatus aktif.
        $active=$selectByStatus($pdo,'aktif');
        if (count($active) === 1) {
            $r=$active[0];
            return array_merge($empty,$r,['event_id'=>(int)$r['id'],'source'=>'EVENT_AKTIF','message'=>'Tanggal mengikuti satu-satunya event berstatus aktif.']);
        }
        if (count($active) > 1) {
            return array_merge($empty,['source'=>'AMBIGUOUS_ACTIVE','ambiguous'=>true,'message'=>'Terdapat lebih dari satu event berstatus aktif; tanggal event tidak dipilih otomatis.']);
        }

        // MassKenshi legacy umumnya memakai status persiapan sebelum event dijalankan.
        $prep=$selectByStatus($pdo,'persiapan');
        if (count($prep) === 1) {
            $r=$prep[0];
            return array_merge($empty,$r,['event_id'=>(int)$r['id'],'source'=>'EVENT_PERSIAPAN','message'=>'Tanggal mengikuti satu-satunya event berstatus persiapan.']);
        }
        if (count($prep) > 1) {
            return array_merge($empty,['source'=>'AMBIGUOUS_PREP','ambiguous'=>true,'message'=>'Terdapat lebih dari satu event persiapan; tanggal event tidak dipilih otomatis.']);
        }

        // Fallback terakhir: tepat satu event non-arsip.
        try {
            $q=$pdo->query("SELECT id,nama,kode,status,tanggal_mulai,tanggal_selesai FROM mk_events WHERE status<>'arsip' ORDER BY id DESC");
            $rows=$q ? ($q->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            if (count($rows) === 1) {
                $r=$rows[0];
                return array_merge($empty,$r,['event_id'=>(int)$r['id'],'source'=>'EVENT_UNIK','message'=>'Tanggal mengikuti satu-satunya event non-arsip.']);
            }
            if (count($rows) > 1) {
                return array_merge($empty,['source'=>'AMBIGUOUS_EVENT','ambiguous'=>true,'message'=>'Terdapat beberapa event non-arsip; gunakan status aktif atau tanggal manual.']);
            }
        } catch (Throwable $e) {}

        return $empty;
    }

    function mkEligibilityTanggalAcuanInfo(PDO $pdo, ?string $tanggalKejuaraan = null): array
    {
        $cfg = mkEligibilityConfig($pdo);

        if ($cfg['tanggal_acuan_mode'] === 'TANGGAL_TETAP') {
            return [
                'tanggal'=>$cfg['tanggal_acuan_tetap'], 'source'=>'TANGGAL_TETAP',
                'event'=>null, 'message'=>'Menggunakan tanggal acuan tetap dari Pengaturan Eligibility.'
            ];
        }

        if (!empty($tanggalKejuaraan)) {
            return [
                'tanggal'=>$tanggalKejuaraan, 'source'=>'PARAMETER',
                'event'=>null, 'message'=>'Menggunakan tanggal kejuaraan yang diberikan oleh modul pemanggil.'
            ];
        }

        $event = mkEligibilityEventContext($pdo);
        if (empty($event['ambiguous']) && !empty($event['tanggal_mulai'])) {
            return [
                'tanggal'=>(string)$event['tanggal_mulai'], 'source'=>(string)$event['source'],
                'event'=>$event, 'message'=>(string)$event['message']
            ];
        }

        // Tanggal manual hanya menjadi fallback ketika event tidak dapat ditentukan dengan aman.
        if (!empty($cfg['tanggal_kejuaraan'])) {
            return [
                'tanggal'=>$cfg['tanggal_kejuaraan'], 'source'=>'MANUAL_CONFIG',
                'event'=>$event, 'message'=>'Event tidak dapat ditentukan otomatis; memakai tanggal kejuaraan manual.'
            ];
        }

        return [
            'tanggal'=>null, 'source'=>(string)($event['source'] ?? 'NONE'),
            'event'=>$event, 'message'=>(string)($event['message'] ?? 'Tanggal kejuaraan belum tersedia.')
        ];
    }

    function mkEligibilityTanggalAcuan(PDO $pdo, ?string $tanggalKejuaraan = null): ?string
    {
        $info=mkEligibilityTanggalAcuanInfo($pdo,$tanggalKejuaraan);
        return !empty($info['tanggal']) ? (string)$info['tanggal'] : null;
    }

    function mkEligibilityStatusMerge(string $current, string $incoming): string
    {
        $rank = ['BELUM_DINILAI'=>0,'SESUAI'=>1,'NAIK_KATEGORI'=>2,'PERLU_VERIFIKASI'=>3,'TIDAK_MEMENUHI'=>4];
        return ($rank[$incoming] ?? 0) > ($rank[$current] ?? 0) ? $incoming : $current;
    }

    function mkEligibilityEduVerified($value): bool
    {
        $v = strtoupper(trim((string)$value));
        return in_array($v, ['VALID','TERVERIFIKASI','VERIFIED','OK','APPROVED'], true);
    }

    function mkEligibilityDataReadiness(PDO $pdo, array $atlet): array
    {
        $cfg = mkEligibilityConfig($pdo);
        if (empty($cfg['enabled'])) return ['status'=>'OFF','messages'=>['Eligibility Engine OFF.'],'usia'=>null,'tanggal_acuan'=>null];

        $mode = $cfg['mode_klasifikasi'];
        $messages = [];
        $status = 'READY';
        $tanggal = mkEligibilityTanggalAcuan($pdo, null);
        $usia = null;

        if (in_array($mode, ['USIA','USIA_EDU'], true)) {
            $usia = mkHitungUsiaPadaTanggal($atlet['tanggal_lahir'] ?? null, $tanggal);
            if ($tanggal === null) { $status='INCOMPLETE'; $messages[]='Tanggal acuan eligibility belum diatur.'; }
            if (empty($atlet['tanggal_lahir'])) { $status='INCOMPLETE'; $messages[]='Tanggal lahir belum diisi.'; }
        }
        if (in_array($mode, ['EDU','USIA_EDU'], true)) {
            if (empty($atlet['jenjang_pendidikan'])) { $status='INCOMPLETE'; $messages[]='Jenjang pendidikan belum diisi.'; }
            if (empty($atlet['kelas_sekolah']) && mkEligibilityNormalizeJenjang($atlet['jenjang_pendidikan'] ?? '') !== 'PERGURUAN_TINGGI') {
                $status='INCOMPLETE'; $messages[]='Kelas sekolah belum diisi.';
            }
            if (!empty($cfg['require_edu_verified_default']) && !mkEligibilityEduVerified($atlet['status_edu'] ?? '')) {
                $status='INCOMPLETE'; $messages[]='Profil pendidikan belum diverifikasi.';
            }
        }
        if (!$messages) $messages[]='Data dasar eligibility lengkap.';
        return ['status'=>$status,'messages'=>$messages,'usia'=>$usia,'tanggal_acuan'=>$tanggal];
    }

    function mkEligibilityPreview(PDO $pdo, array $atlet, int $kelasId, ?string $tanggalKejuaraan = null): array
    {
        if (!mkEligibilityEngineAktif($pdo)) {
            return ['engine_active'=>false,'status'=>'BELUM_DINILAI','blocking'=>false,'messages'=>['Eligibility Rule Engine belum diaktifkan.'],'usia'=>null,'tanggal_acuan'=>null];
        }

        $rule = mkEligibilityRuleKelas($pdo, $kelasId);
        if (empty($rule['enabled']) || $rule['status_rule'] !== 'AKTIF') {
            return ['engine_active'=>true,'status'=>'BELUM_DINILAI','blocking'=>false,'messages'=>['Kelas belum menggunakan aturan eligibility khusus.'],'usia'=>null,'tanggal_acuan'=>mkEligibilityTanggalAcuan($pdo,$tanggalKejuaraan),'rule'=>$rule];
        }

        $mode = mkEligibilityModeEfektif($pdo, $kelasId);
        $messages = [];
        $status = 'SESUAI';
        $tanggalAcuan = null;
        $usia = null;

        // USIA
        if (in_array($mode, ['USIA','USIA_EDU'], true)) {
            $tanggalAcuan = mkEligibilityTanggalAcuan($pdo, $tanggalKejuaraan);
            $usia = mkHitungUsiaPadaTanggal($atlet['tanggal_lahir'] ?? null, $tanggalAcuan);
            if ($tanggalAcuan === null) {
                $status = mkEligibilityStatusMerge($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Tanggal acuan kejuaraan belum diatur.';
            } elseif ($usia === null) {
                $status = mkEligibilityStatusMerge($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Tanggal lahir atlet belum lengkap atau tidak valid.';
            } else {
                if ($rule['usia_min'] !== null && $usia < $rule['usia_min']) {
                    if (!empty($rule['allow_age_up'])) {
                        $status = mkEligibilityStatusMerge($status, 'NAIK_KATEGORI');
                        $messages[] = 'Usia '.$usia.' tahun di bawah usia utama '.$rule['usia_min'].' tahun; naik kategori diizinkan.';
                    } else {
                        $status = mkEligibilityStatusMerge($status, 'TIDAK_MEMENUHI');
                        $messages[] = 'Usia '.$usia.' tahun di bawah batas minimum '.$rule['usia_min'].' tahun.';
                    }
                }
                if ($rule['usia_max'] !== null && $usia > $rule['usia_max']) {
                    if (!empty($rule['allow_age_down'])) {
                        $status = mkEligibilityStatusMerge($status, 'PERLU_VERIFIKASI');
                        $messages[] = 'Usia '.$usia.' tahun di atas batas '.$rule['usia_max'].' tahun; turun kategori memerlukan verifikasi.';
                    } else {
                        $status = mkEligibilityStatusMerge($status, 'TIDAK_MEMENUHI');
                        $messages[] = 'Usia '.$usia.' tahun melewati batas maksimum '.$rule['usia_max'].' tahun.';
                    }
                }
            }
        }

        // EDU / SEKOLAH
        if (in_array($mode, ['EDU','USIA_EDU'], true)) {
            $jenjang = mkEligibilityNormalizeJenjang($atlet['jenjang_pendidikan'] ?? '');
            $kelasSekolah = !empty($atlet['kelas_sekolah']) ? (int)$atlet['kelas_sekolah'] : null;
            $targetJenjang = strtoupper((string)($rule['jenjang_pendidikan_rule'] ?? 'ANY'));

            if ($targetJenjang !== 'ANY') {
                if ($jenjang === '') {
                    $status = mkEligibilityStatusMerge($status, 'PERLU_VERIFIKASI');
                    $messages[] = 'Jenjang pendidikan belum diisi.';
                } elseif ($jenjang !== $targetJenjang) {
                    $status = mkEligibilityStatusMerge($status, 'TIDAK_MEMENUHI');
                    $messages[] = 'Jenjang pendidikan '.$jenjang.' tidak sesuai syarat '.$targetJenjang.'.';
                }
            }

            if ($rule['kelas_sekolah_min'] !== null || $rule['kelas_sekolah_max'] !== null) {
                if ($kelasSekolah === null) {
                    $status = mkEligibilityStatusMerge($status, 'PERLU_VERIFIKASI');
                    $messages[] = 'Kelas sekolah belum tersedia.';
                } else {
                    if ($rule['kelas_sekolah_min'] !== null && $kelasSekolah < $rule['kelas_sekolah_min']) {
                        $status = mkEligibilityStatusMerge($status, 'TIDAK_MEMENUHI');
                        $messages[] = 'Kelas sekolah '.$kelasSekolah.' di bawah batas minimum '.$rule['kelas_sekolah_min'].'.';
                    }
                    if ($rule['kelas_sekolah_max'] !== null && $kelasSekolah > $rule['kelas_sekolah_max']) {
                        $status = mkEligibilityStatusMerge($status, 'TIDAK_MEMENUHI');
                        $messages[] = 'Kelas sekolah '.$kelasSekolah.' di atas batas maksimum '.$rule['kelas_sekolah_max'].'.';
                    }
                }
            }

            if (!empty($rule['require_edu_verified']) && !mkEligibilityEduVerified($atlet['status_edu'] ?? '')) {
                $status = mkEligibilityStatusMerge($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Profil pendidikan belum diverifikasi panitia.';
            }
        }

        // GENDER INDIVIDUAL. CAMPURAN diverifikasi pada level pasangan/regu oleh pendaftaran_rules.php.
        $genderRule = strtoupper((string)($rule['gender_rule'] ?? 'ANY'));
        if (in_array($genderRule, ['PUTRA','PUTRI'], true)) {
            $g = mkEligibilityNormalizeGender($atlet['jenis_kelamin'] ?? '');
            if ($g === '') {
                $status = mkEligibilityStatusMerge($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Jenis kelamin atlet belum dapat diverifikasi.';
            } elseif ($g !== $genderRule) {
                $status = mkEligibilityStatusMerge($status, 'TIDAK_MEMENUHI');
                $messages[] = 'Jenis kelamin atlet tidak sesuai kategori '.$genderRule.'.';
            }
        }

        // TINGKATAN
        if (!empty($rule['tingkatan_min']) || !empty($rule['tingkatan_max'])) {
            $score = mkEligibilityTingkatanScore($atlet['tingkatan_sabuk'] ?? '');
            $minScore = mkEligibilityTingkatanScore($rule['tingkatan_min'] ?? '');
            $maxScore = mkEligibilityTingkatanScore($rule['tingkatan_max'] ?? '');
            if ($score === null) {
                $status = mkEligibilityStatusMerge($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Tingkatan atlet belum dapat dibaca oleh sistem.';
            } else {
                if ($minScore !== null && $score < $minScore) {
                    $status = mkEligibilityStatusMerge($status, 'TIDAK_MEMENUHI');
                    $messages[] = 'Tingkatan atlet di bawah syarat minimum '.$rule['tingkatan_min'].'.';
                }
                if ($maxScore !== null && $score > $maxScore) {
                    $status = mkEligibilityStatusMerge($status, 'TIDAK_MEMENUHI');
                    $messages[] = 'Tingkatan atlet di atas syarat maksimum '.$rule['tingkatan_max'].'.';
                }
            }
        }

        if (!$messages) $messages[] = 'Atlet memenuhi seluruh aturan eligibility yang aktif.';

        return [
            'engine_active' => true,
            'status' => $status,
            'blocking' => $status === 'TIDAK_MEMENUHI',
            'mode' => $mode,
            'rule' => $rule,
            'usia' => $usia,
            'tanggal_acuan' => $tanggalAcuan,
            'jenjang_pendidikan' => $atlet['jenjang_pendidikan'] ?? null,
            'kelas_sekolah' => $atlet['kelas_sekolah'] ?? null,
            'messages' => $messages,
        ];
    }
}
// MASSKENSHI V73 ELIGIBILITY FULL ENFORCEMENT
