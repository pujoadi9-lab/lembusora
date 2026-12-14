<?php
/**
 * ==========================================================
 * MASSKENSHI V85 - ELIGIBILITY INTEGRATION SAFE GUARD
 * eligibility_engine.php
 * ==========================================================
 *
 * Tujuan:
 * - Satu sumber rule Eligibility untuk Database Atlet, By Name, dan Finalisasi.
 * - Memperbaiki tanggal acuan TANGGAL_KEJUARAAN.
 * - Enforcement usia, EDU/sekolah, verifikasi EDU, gender, dan tingkatan.
 * - Menyediakan mapping kategori -> master_kelas yang konservatif.
 * - Menyediakan readiness data atlet untuk Database Atlet.
 * - Menjaga kompatibilitas pendaftaran_rules.php existing.
 *
 * SAFE GUARD:
 * - READ ONLY terhadap konfigurasi/atlet/master kelas.
 * - Tidak CREATE/ALTER/DROP tabel.
 * - Tidak mengubah Drawing, Jadwal, Penilaian, Pengesahan, Podium, atau Hasil.
 * - TIDAK_MEMENUHI memblokir simpan By Name melalui validator existing.
 * - PERLU_VERIFIKASI boleh disimpan, tetapi ditahan pada Finalisasi existing.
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
            if (!in_array($mode, ['USIA', 'EDU', 'USIA_EDU'], true)) $mode = 'USIA';

            $tanggalMode = strtoupper(trim((string)($row['tanggal_acuan_mode'] ?? 'TANGGAL_KEJUARAAN')));
            if (!in_array($tanggalMode, ['TANGGAL_KEJUARAAN', 'TANGGAL_TETAP'], true)) {
                $tanggalMode = 'TANGGAL_KEJUARAAN';
            }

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
            $stmt = $pdo->prepare("SELECT * FROM kelas_eligibility_rule WHERE kelas_id = ? LIMIT 1");
            $stmt->execute([$kelasId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) return $default;

            $mode = strtoupper(trim((string)($row['mode_klasifikasi'] ?? 'INHERIT')));
            if (!in_array($mode, ['INHERIT', 'USIA', 'EDU', 'USIA_EDU'], true)) $mode = 'INHERIT';

            $gender = strtoupper(trim((string)($row['gender_rule'] ?? 'ANY')));
            if (!in_array($gender, ['ANY', 'PUTRA', 'PUTRI', 'CAMPURAN'], true)) $gender = 'ANY';

            $jenjang = strtoupper(trim((string)($row['jenjang_pendidikan_rule'] ?? 'ANY')));
            if (!in_array($jenjang, ['ANY', 'SD', 'SMP', 'SMA', 'PERGURUAN_TINGGI', 'LAINNYA'], true)) {
                $jenjang = 'ANY';
            }

            $statusRule = strtoupper(trim((string)($row['status_rule'] ?? 'AKTIF')));
            if (!in_array($statusRule, ['AKTIF', 'NONAKTIF'], true)) $statusRule = 'AKTIF';

            return [
                'kelas_id' => $kelasId,
                'enabled' => (int)($row['enabled'] ?? 0) === 1,
                'mode_klasifikasi' => $mode,
                'usia_min' => $row['usia_min'] !== null ? (int)$row['usia_min'] : null,
                'usia_max' => $row['usia_max'] !== null ? (int)$row['usia_max'] : null,
                'kelas_sekolah_min' => $row['kelas_sekolah_min'] !== null ? (int)$row['kelas_sekolah_min'] : null,
                'kelas_sekolah_max' => $row['kelas_sekolah_max'] !== null ? (int)$row['kelas_sekolah_max'] : null,
                'jenjang_pendidikan_rule' => $jenjang,
                'require_edu_verified' => array_key_exists('require_edu_verified', $row) && $row['require_edu_verified'] !== null
                    ? ((int)$row['require_edu_verified'] === 1)
                    : $global['require_edu_verified_default'],
                'allow_age_up' => array_key_exists('allow_age_up', $row) && $row['allow_age_up'] !== null
                    ? ((int)$row['allow_age_up'] === 1)
                    : $global['allow_age_up_default'],
                'allow_age_down' => array_key_exists('allow_age_down', $row) && $row['allow_age_down'] !== null
                    ? ((int)$row['allow_age_down'] === 1)
                    : $global['allow_age_down_default'],
                'require_main_age_member' => array_key_exists('require_main_age_member', $row) && $row['require_main_age_member'] !== null
                    ? ((int)$row['require_main_age_member'] === 1)
                    : $global['require_main_age_member_default'],
                'gender_rule' => $gender,
                'tingkatan_min' => !empty($row['tingkatan_min']) ? trim((string)$row['tingkatan_min']) : null,
                'tingkatan_max' => !empty($row['tingkatan_max']) ? trim((string)$row['tingkatan_max']) : null,
                'status_rule' => $statusRule,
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
        return ($rule['mode_klasifikasi'] ?? 'INHERIT') !== 'INHERIT'
            ? (string)$rule['mode_klasifikasi']
            : (string)$global['mode_klasifikasi'];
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

    function mkEligibilityTanggalAcuan(PDO $pdo, ?string $tanggalKejuaraan = null): ?string
    {
        $cfg = mkEligibilityConfig($pdo);
        if (($cfg['tanggal_acuan_mode'] ?? '') === 'TANGGAL_TETAP') {
            return !empty($cfg['tanggal_acuan_tetap']) ? (string)$cfg['tanggal_acuan_tetap'] : null;
        }

        // V85 FIX: parameter eksplisit menang; bila tidak dikirim, pakai tanggal_kejuaraan dari konfigurasi.
        if (!empty($tanggalKejuaraan)) return $tanggalKejuaraan;
        return !empty($cfg['tanggal_kejuaraan']) ? (string)$cfg['tanggal_kejuaraan'] : null;
    }

    function mkEligibilityNormalizeGender($value): string
    {
        $v = strtoupper(trim((string)$value));
        $v = str_replace(['-', '_'], ' ', $v);
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        if (in_array($v, ['L', 'LAKI LAKI', 'LAKI-LAKI', 'PRIA', 'PUTRA', 'MALE'], true)) return 'PUTRA';
        if (in_array($v, ['P', 'PEREMPUAN', 'WANITA', 'PUTRI', 'FEMALE'], true)) return 'PUTRI';
        return '';
    }

    function mkEligibilityNormalizeEdu($value): string
    {
        $v = strtoupper(trim((string)$value));
        $v = preg_replace('/[^A-Z0-9]+/', '_', $v) ?? $v;
        $v = trim($v, '_');
        $map = [
            'SD_SEDERAJAT' => 'SD',
            'MI' => 'SD',
            'SMP_SEDERAJAT' => 'SMP',
            'MTS' => 'SMP',
            'SMA_SMK_SEDERAJAT' => 'SMA',
            'SMA_SEDERAJAT' => 'SMA',
            'SMK' => 'SMA',
            'MA' => 'SMA',
            'PT' => 'PERGURUAN_TINGGI',
            'KULIAH' => 'PERGURUAN_TINGGI',
            'UNIVERSITAS' => 'PERGURUAN_TINGGI',
        ];
        return $map[$v] ?? $v;
    }

    function mkEligibilityEduVerified($value): bool
    {
        if (is_bool($value)) return $value;
        if (is_int($value) || is_float($value)) return (int)$value === 1;
        $v = strtoupper(trim((string)$value));
        return in_array($v, ['1', 'YA', 'YES', 'TRUE', 'VALID', 'VERIFIED', 'TERVERIFIKASI', 'LULUS', 'OK'], true);
    }

    function mkEligibilityRankScore($value): ?int
    {
        $raw = strtoupper(trim((string)$value));
        if ($raw === '') return null;
        $raw = str_replace(['-', '_'], ' ', $raw);
        $raw = preg_replace('/\s+/u', ' ', $raw) ?? $raw;

        $jp = [
            'SHODAN' => 1,
            'NIDAN' => 2,
            'SANDAN' => 3,
            'YONDAN' => 4,
            'GODAN' => 5,
            'ROKUDAN' => 6,
        ];
        foreach ($jp as $name => $dan) {
            if (strpos($raw, $name) !== false) return 1000 + $dan;
        }

        if (preg_match('/\bKYU\s*(\d{1,2})\b/u', $raw, $m) || preg_match('/\b(\d{1,2})\s*KYU\b/u', $raw, $m)) {
            $n = (int)$m[1];
            if ($n >= 1 && $n <= 20) return 1000 - $n;
        }
        if (preg_match('/\bDAN\s*(\d{1,2})\b/u', $raw, $m) || preg_match('/\b(\d{1,2})\s*DAN\b/u', $raw, $m)) {
            $n = (int)$m[1];
            if ($n >= 1 && $n <= 20) return 1000 + $n;
        }
        return null;
    }

    function mkEligibilityCompactCategory($value): string
    {
        $v = strtolower(trim((string)$value));
        if (function_exists('transliterator_transliterate')) {
            $tmp = @transliterator_transliterate('Any-Latin; Latin-ASCII', $v);
            if (is_string($tmp) && $tmp !== '') $v = $tmp;
        }
        $v = preg_replace('/[^a-z0-9]+/', '', $v) ?? $v;
        return $v;
    }

    function mkEligibilityResolveKelasByKategori(PDO $pdo, string $kategori): ?array
    {
        $kategori = trim($kategori);
        if ($kategori === '') return null;

        try {
            $st = $pdo->prepare("SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,jumlah_atlet,status_aktif FROM master_kelas WHERE LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 2");
            $st->execute([$kategori]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (count($rows) === 1) return $rows[0];
            if (count($rows) > 1) return null;
        } catch (Throwable $e) {
            // lanjut fallback konservatif
        }

        $needle = mkEligibilityCompactCategory($kategori);
        if ($needle === '') return null;
        try {
            $st = $pdo->query("SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,jumlah_atlet,status_aktif FROM master_kelas ORDER BY id ASC");
            $matches = [];
            foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                if (mkEligibilityCompactCategory($row['nama_kategori'] ?? '') === $needle) $matches[] = $row;
            }
            return count($matches) === 1 ? $matches[0] : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    function mkEligibilityMergeStatus(string $current, string $candidate): string
    {
        $rank = [
            'BELUM_DINILAI' => -1,
            'SESUAI' => 0,
            'NAIK_KATEGORI' => 1,
            'PERLU_VERIFIKASI' => 2,
            'TIDAK_MEMENUHI' => 3,
        ];
        return (($rank[$candidate] ?? 0) > ($rank[$current] ?? 0)) ? $candidate : $current;
    }

    function mkEligibilityDataReadiness(PDO $pdo, array $atlet): array
    {
        if (!mkEligibilityEngineAktif($pdo)) {
            return ['status' => 'OFF', 'messages' => ['Eligibility Engine OFF.']];
        }

        $cfg = mkEligibilityConfig($pdo);
        $messages = [];
        $mode = (string)($cfg['mode_klasifikasi'] ?? 'USIA');

        if (in_array($mode, ['USIA', 'USIA_EDU'], true)) {
            if (empty($atlet['tanggal_lahir'])) $messages[] = 'Tanggal lahir belum diisi.';
            if (empty(mkEligibilityTanggalAcuan($pdo, null))) $messages[] = 'Tanggal acuan usia belum diatur.';
        }

        if (in_array($mode, ['EDU', 'USIA_EDU'], true)) {
            $jenjang = mkEligibilityNormalizeEdu($atlet['jenjang_pendidikan'] ?? '');
            if ($jenjang === '') {
                $messages[] = 'Jenjang pendidikan belum diisi.';
            } elseif (in_array($jenjang, ['SD', 'SMP', 'SMA'], true) && empty($atlet['kelas_sekolah'])) {
                $messages[] = 'Kelas sekolah belum diisi.';
            }
            if (!empty($cfg['require_edu_verified_default']) && !mkEligibilityEduVerified($atlet['status_edu'] ?? null)) {
                $messages[] = 'Profil pendidikan belum terverifikasi.';
            }
        }

        if (mkEligibilityNormalizeGender($atlet['jenis_kelamin'] ?? '') === '') {
            $messages[] = 'Jenis kelamin belum valid.';
        }
        if (trim((string)($atlet['tingkatan_sabuk'] ?? '')) === '') {
            $messages[] = 'Tingkatan belum diisi.';
        }

        return [
            'status' => $messages ? 'INCOMPLETE' : 'READY',
            'messages' => $messages ?: ['Data dasar eligibility lengkap.'],
            'tanggal_acuan' => mkEligibilityTanggalAcuan($pdo, null),
        ];
    }

    function mkEligibilityPreview(PDO $pdo, array $atlet, int $kelasId, ?string $tanggalKejuaraan = null): array
    {
        if (!mkEligibilityEngineAktif($pdo)) {
            return [
                'engine_active' => false,
                'status' => 'BELUM_DINILAI',
                'blocking' => false,
                'messages' => ['Eligibility Rule Engine belum diaktifkan.'],
                'usia' => null,
                'age_relation' => 'NOT_APPLICABLE',
                'is_main_age' => false,
            ];
        }

        $rule = mkEligibilityRuleKelas($pdo, $kelasId);
        if (empty($rule['enabled']) || ($rule['status_rule'] ?? 'AKTIF') !== 'AKTIF') {
            return [
                'engine_active' => true,
                'status' => 'BELUM_DINILAI',
                'blocking' => false,
                'messages' => ['Kelas belum menggunakan aturan eligibility khusus.'],
                'usia' => null,
                'age_relation' => 'NOT_APPLICABLE',
                'is_main_age' => false,
                'rule' => $rule,
            ];
        }

        $mode = mkEligibilityModeEfektif($pdo, $kelasId);
        $messages = [];
        $status = 'SESUAI';
        $usia = null;
        $ageRelation = 'NOT_APPLICABLE';
        $isMainAge = false;

        // USIA
        if (in_array($mode, ['USIA', 'USIA_EDU'], true)) {
            $tanggalAcuan = mkEligibilityTanggalAcuan($pdo, $tanggalKejuaraan);
            $usia = mkHitungUsiaPadaTanggal($atlet['tanggal_lahir'] ?? null, $tanggalAcuan);
            if ($usia === null) {
                $status = mkEligibilityMergeStatus($status, 'PERLU_VERIFIKASI');
                $ageRelation = 'UNKNOWN';
                $messages[] = 'Tanggal lahir atau tanggal acuan usia belum lengkap/valid.';
            } else {
                $below = $rule['usia_min'] !== null && $usia < (int)$rule['usia_min'];
                $above = $rule['usia_max'] !== null && $usia > (int)$rule['usia_max'];
                if ($below) {
                    if (!empty($rule['allow_age_up'])) {
                        $status = mkEligibilityMergeStatus($status, 'NAIK_KATEGORI');
                        $ageRelation = 'NAIK_KATEGORI';
                        $messages[] = 'Usia atlet di bawah kelompok utama; naik kategori diizinkan.';
                    } else {
                        $status = mkEligibilityMergeStatus($status, 'TIDAK_MEMENUHI');
                        $ageRelation = 'DI_BAWAH_MINIMUM';
                        $messages[] = 'Usia atlet berada di bawah batas minimal kategori.';
                    }
                } elseif ($above) {
                    if (!empty($rule['allow_age_down'])) {
                        $status = mkEligibilityMergeStatus($status, 'PERLU_VERIFIKASI');
                        $ageRelation = 'TURUN_KATEGORI';
                        $messages[] = 'Usia atlet melewati batas maksimum; turun kategori memerlukan verifikasi.';
                    } else {
                        $status = mkEligibilityMergeStatus($status, 'TIDAK_MEMENUHI');
                        $ageRelation = 'DI_ATAS_MAKSIMUM';
                        $messages[] = 'Usia atlet melewati batas maksimum kategori.';
                    }
                } else {
                    $ageRelation = 'MAIN';
                    $isMainAge = true;
                }
            }
        }

        // EDU / SEKOLAH
        if (in_array($mode, ['EDU', 'USIA_EDU'], true)) {
            $jenjang = mkEligibilityNormalizeEdu($atlet['jenjang_pendidikan'] ?? '');
            $kelasSekolah = isset($atlet['kelas_sekolah']) && $atlet['kelas_sekolah'] !== '' && $atlet['kelas_sekolah'] !== null
                ? (int)$atlet['kelas_sekolah'] : null;
            $jenjangRule = (string)($rule['jenjang_pendidikan_rule'] ?? 'ANY');

            if ($jenjang === '') {
                $status = mkEligibilityMergeStatus($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Jenjang pendidikan belum tersedia.';
            } elseif ($jenjangRule !== 'ANY' && $jenjang !== $jenjangRule) {
                $status = mkEligibilityMergeStatus($status, 'TIDAK_MEMENUHI');
                $messages[] = 'Jenjang pendidikan atlet tidak sesuai kategori.';
            }

            $needsKelas = $rule['kelas_sekolah_min'] !== null || $rule['kelas_sekolah_max'] !== null;
            if ($needsKelas && $kelasSekolah === null) {
                $status = mkEligibilityMergeStatus($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Data kelas sekolah belum tersedia.';
            } elseif ($kelasSekolah !== null) {
                if ($rule['kelas_sekolah_min'] !== null && $kelasSekolah < (int)$rule['kelas_sekolah_min']) {
                    $status = mkEligibilityMergeStatus($status, 'TIDAK_MEMENUHI');
                    $messages[] = 'Kelas sekolah atlet berada di bawah batas minimal kategori.';
                }
                if ($rule['kelas_sekolah_max'] !== null && $kelasSekolah > (int)$rule['kelas_sekolah_max']) {
                    $status = mkEligibilityMergeStatus($status, 'TIDAK_MEMENUHI');
                    $messages[] = 'Kelas sekolah atlet melewati batas maksimum kategori.';
                }
            }

            if (!empty($rule['require_edu_verified']) && !mkEligibilityEduVerified($atlet['status_edu'] ?? null)) {
                $status = mkEligibilityMergeStatus($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Profil pendidikan wajib diverifikasi panitia.';
            }
        }

        // GENDER. CAMPURAN divalidasi pada level pasangan/regu oleh validator di bawah.
        $genderRule = (string)($rule['gender_rule'] ?? 'ANY');
        if ($genderRule !== 'ANY' && $genderRule !== 'CAMPURAN') {
            $gender = mkEligibilityNormalizeGender($atlet['jenis_kelamin'] ?? '');
            if ($gender === '') {
                $status = mkEligibilityMergeStatus($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Jenis kelamin atlet belum valid.';
            } elseif ($gender !== $genderRule) {
                $status = mkEligibilityMergeStatus($status, 'TIDAK_MEMENUHI');
                $messages[] = 'Gender atlet tidak sesuai kategori.';
            }
        }

        // TINGKATAN
        $minRankRaw = trim((string)($rule['tingkatan_min'] ?? ''));
        $maxRankRaw = trim((string)($rule['tingkatan_max'] ?? ''));
        if ($minRankRaw !== '' || $maxRankRaw !== '') {
            $athleteRank = mkEligibilityRankScore($atlet['tingkatan_sabuk'] ?? '');
            $minRank = $minRankRaw !== '' ? mkEligibilityRankScore($minRankRaw) : null;
            $maxRank = $maxRankRaw !== '' ? mkEligibilityRankScore($maxRankRaw) : null;

            if (($minRankRaw !== '' && $minRank === null) || ($maxRankRaw !== '' && $maxRank === null)) {
                $status = mkEligibilityMergeStatus($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Konfigurasi batas tingkatan kelas belum dapat dibaca; periksa format Kyu/Dan.';
            } elseif ($minRank !== null && $maxRank !== null && $minRank > $maxRank) {
                $status = mkEligibilityMergeStatus($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Konfigurasi tingkatan minimum/maksimum tidak konsisten.';
            } elseif ($athleteRank === null) {
                $status = mkEligibilityMergeStatus($status, 'PERLU_VERIFIKASI');
                $messages[] = 'Tingkatan atlet belum tersedia atau formatnya tidak dikenali.';
            } else {
                if ($minRank !== null && $athleteRank < $minRank) {
                    $status = mkEligibilityMergeStatus($status, 'TIDAK_MEMENUHI');
                    $messages[] = 'Tingkatan atlet berada di bawah batas minimum kategori.';
                }
                if ($maxRank !== null && $athleteRank > $maxRank) {
                    $status = mkEligibilityMergeStatus($status, 'TIDAK_MEMENUHI');
                    $messages[] = 'Tingkatan atlet melewati batas maksimum kategori.';
                }
            }
        }

        if (!$messages) $messages[] = 'Atlet memenuhi aturan eligibility yang aktif.';

        return [
            'engine_active' => true,
            'status' => $status,
            'blocking' => $status === 'TIDAK_MEMENUHI',
            'mode' => $mode,
            'rule' => $rule,
            'usia' => $usia,
            'tanggal_acuan' => mkEligibilityTanggalAcuan($pdo, $tanggalKejuaraan),
            'age_relation' => $ageRelation,
            'is_main_age' => $isMainAge,
            'messages' => $messages,
        ];
    }

    /**
     * Kompatibilitas langsung dengan pendaftaran_rules.php existing.
     * Didefinisikan di engine agar pendaftaran_rules tidak membuat versi lama lagi.
     */
    function mkRegEligibilityAtletData(PDO $pdo, int $atletId): ?array
    {
        try {
            $sql = "SELECT a.id,a.nama_lengkap,a.jenis_kelamin,a.tanggal_lahir,a.tingkatan_sabuk,
                           ep.jenjang_pendidikan,ep.kelas_sekolah,ep.nama_sekolah,ep.nisn,
                           ep.status_verifikasi AS status_edu
                    FROM atlet a
                    LEFT JOIN atlet_education_profile ep ON ep.atlet_id=a.id
                    WHERE a.id=? LIMIT 1";
            $st = $pdo->prepare($sql);
            $st->execute([$atletId]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if ($r) return $r;
        } catch (Throwable $e) {
            // fallback tanpa EDU
        }

        try {
            $st = $pdo->prepare("SELECT id,nama_lengkap,jenis_kelamin,tanggal_lahir,tingkatan_sabuk FROM atlet WHERE id=? LIMIT 1");
            $st->execute([$atletId]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r) return null;
            $r['jenjang_pendidikan'] = null;
            $r['kelas_sekolah'] = null;
            $r['nama_sekolah'] = null;
            $r['nisn'] = null;
            $r['status_edu'] = null;
            return $r;
        } catch (Throwable $e) {
            return null;
        }
    }

    function mkRegEligibilityStatusKategori(PDO $pdo, string $kategori, array $atlet): array
    {
        if (!mkEligibilityEngineAktif($pdo)) {
            return ['kelas' => null, 'preview' => [
                'engine_active' => false,
                'status' => 'BELUM_DINILAI',
                'blocking' => false,
                'messages' => ['Eligibility Engine OFF.'],
            ]];
        }

        $kelas = mkEligibilityResolveKelasByKategori($pdo, $kategori);
        if (!$kelas) {
            return ['kelas' => null, 'preview' => [
                'engine_active' => true,
                'status' => 'PERLU_VERIFIKASI',
                'blocking' => false,
                'messages' => ['Kategori belum dapat dipetakan secara unik ke master kelas.'],
            ]];
        }

        return [
            'kelas' => $kelas,
            'preview' => mkEligibilityPreview($pdo, $atlet, (int)$kelas['id'], null),
        ];
    }

    function mkRegValidateEligibilityEntries(PDO $pdo, string $kategori, array $entries): array
    {
        $out = ['results' => [], 'warnings' => [], 'kelas' => null];
        if (!mkEligibilityEngineAktif($pdo)) return $out;

        $kelas = mkEligibilityResolveKelasByKategori($pdo, $kategori);
        if (!$kelas) {
            // Mapping tidak jelas tidak boleh diam-diam lolos bila engine aktif.
            throw new RuntimeException('Kategori "'.$kategori.'" belum dapat dipetakan secara unik ke master kelas Eligibility.');
        }

        $rule = mkEligibilityRuleKelas($pdo, (int)$kelas['id']);
        if (empty($rule['enabled']) || ($rule['status_rule'] ?? 'AKTIF') !== 'AKTIF') return $out;
        $out['kelas'] = $kelas;
        $errors = [];

        foreach ($entries as $idx => $entry) {
            $ids = array_values(array_unique(array_map('intval', array_filter(
                (array)($entry['athletes'] ?? []),
                static fn($v) => (int)$v > 0
            ))));
            if (!$ids) continue;

            $genderSeen = [];
            $mainAgeCount = 0;
            $ageUpUsed = false;

            foreach ($ids as $aid) {
                $a = mkRegEligibilityAtletData($pdo, $aid);
                if (!$a) {
                    $errors[] = 'Atlet #'.$aid.' tidak ditemukan.';
                    continue;
                }

                $pv = mkEligibilityPreview($pdo, $a, (int)$kelas['id'], null);
                $status = (string)($pv['status'] ?? 'BELUM_DINILAI');
                $nama = (string)($a['nama_lengkap'] ?? ('Atlet #'.$aid));

                $out['results'][] = [
                    'atlet' => $a,
                    'preview' => $pv,
                    'kelas' => $kelas,
                    'entry_index' => $idx,
                ];

                $g = mkEligibilityNormalizeGender($a['jenis_kelamin'] ?? '');
                if ($g !== '') $genderSeen[$g] = 1;

                if (!empty($pv['is_main_age'])) $mainAgeCount++;
                if (($pv['age_relation'] ?? '') === 'NAIK_KATEGORI') $ageUpUsed = true;

                if ($status === 'TIDAK_MEMENUHI') {
                    $errors[] = $nama.': '.implode(' ', (array)($pv['messages'] ?? ['Tidak memenuhi rule eligibility.']));
                } elseif ($status === 'PERLU_VERIFIKASI') {
                    $out['warnings'][] = $nama.': '.implode(' ', (array)($pv['messages'] ?? ['Perlu verifikasi.']));
                }
            }

            if (($rule['gender_rule'] ?? 'ANY') === 'CAMPURAN' && count($ids) > 1) {
                if (empty($genderSeen['PUTRA']) || empty($genderSeen['PUTRI'])) {
                    $errors[] = 'Entri '.($idx + 1).' pada kelas campuran harus memiliki komposisi Putra dan Putri.';
                }
            }

            // V85 FIX: hitung dari relasi usia, tidak dari status akhir yang bisa berubah karena warning EDU.
            if (!empty($rule['require_main_age_member']) && count($ids) > 1 && $ageUpUsed && $mainAgeCount === 0) {
                $errors[] = 'Entri '.($idx + 1).' menggunakan naik kategori dan harus memiliki minimal 1 atlet pada kelompok usia utama.';
            }
        }

        if ($errors) {
            throw new RuntimeException('Eligibility tidak memenuhi: '.implode(' | ', $errors));
        }

        return $out;
    }
}
