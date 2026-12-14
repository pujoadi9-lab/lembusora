<?php
/**
 * ==========================================================
 * MASSKENSHI V58
 * eligibility_engine.php
 * ==========================================================
 *
 * Tahap 1:
 * - Helper READ-ONLY untuk Eligibility Rule Engine.
 * - Default engine OFF.
 * - Belum memblokir pendaftaran.
 * - Belum mengubah Drawing.
 * - Belum mengubah Penimbangan.
 */

if (!function_exists('mkEligibilityConfig')) {

    function mkEligibilityConfig(PDO $pdo): array
    {
        $default = [
            'enabled' => false,
            'mode_klasifikasi' => 'USIA',
            'tanggal_acuan_mode' => 'TANGGAL_KEJUARAAN',
            'tanggal_acuan_tetap' => null,
            'allow_age_up_default' => false,
            'allow_age_down_default' => false,
            'require_main_age_member_default' => true,
        ];

        try {
            $stmt = $pdo->query("
                SELECT *
                FROM config_eligibility_kejuaraan
                WHERE id = 1
                LIMIT 1
            ");

            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                return $default;
            }

            return [
                'enabled' =>
                    (int)($row['enabled'] ?? 0) === 1,

                'mode_klasifikasi' =>
                    strtoupper(
                        trim(
                            (string)(
                                $row['mode_klasifikasi']
                                ?? 'USIA'
                            )
                        )
                    ),

                'tanggal_acuan_mode' =>
                    strtoupper(
                        trim(
                            (string)(
                                $row['tanggal_acuan_mode']
                                ?? 'TANGGAL_KEJUARAAN'
                            )
                        )
                    ),

                'tanggal_acuan_tetap' =>
                    !empty($row['tanggal_acuan_tetap'])
                    ? (string)$row['tanggal_acuan_tetap']
                    : null,

                'allow_age_up_default' =>
                    (int)($row['allow_age_up_default'] ?? 0) === 1,

                'allow_age_down_default' =>
                    (int)($row['allow_age_down_default'] ?? 0) === 1,

                'require_main_age_member_default' =>
                    (int)($row['require_main_age_member_default'] ?? 1) === 1,
            ];

        } catch (Throwable $e) {
            return $default;
        }
    }


    function mkEligibilityEngineAktif(PDO $pdo): bool
    {
        $cfg = mkEligibilityConfig($pdo);

        return !empty($cfg['enabled']);
    }


    function mkEligibilityRuleKelas(
        PDO $pdo,
        int $kelasId
    ): array {

        $global = mkEligibilityConfig($pdo);

        $default = [
            'kelas_id' => $kelasId,
            'enabled' => false,
            'mode_klasifikasi' => 'INHERIT',

            'usia_min' => null,
            'usia_max' => null,

            'kelas_sekolah_min' => null,
            'kelas_sekolah_max' => null,

            'allow_age_up' =>
                $global['allow_age_up_default'],

            'allow_age_down' =>
                $global['allow_age_down_default'],

            'require_main_age_member' =>
                $global['require_main_age_member_default'],

            'gender_rule' => 'ANY',

            'tingkatan_min' => null,
            'tingkatan_max' => null,

            'status_rule' => 'AKTIF',
            'catatan' => null,
        ];


        if ($kelasId <= 0) {
            return $default;
        }


        try {

            $stmt =
                $pdo->prepare("
                    SELECT *
                    FROM kelas_eligibility_rule
                    WHERE kelas_id = ?
                    LIMIT 1
                ");

            $stmt->execute([
                $kelasId
            ]);

            $row =
                $stmt->fetch(
                    PDO::FETCH_ASSOC
                );


            if (!$row) {
                return $default;
            }


            $mode =
                strtoupper(
                    trim(
                        (string)(
                            $row['mode_klasifikasi']
                            ?? 'INHERIT'
                        )
                    )
                );


            if (
                !in_array(
                    $mode,
                    [
                        'INHERIT',
                        'USIA',
                        'EDU',
                        'USIA_EDU'
                    ],
                    true
                )
            ) {
                $mode = 'INHERIT';
            }


            return [
                'kelas_id' =>
                    $kelasId,

                'enabled' =>
                    (int)($row['enabled'] ?? 0) === 1,

                'mode_klasifikasi' =>
                    $mode,

                'usia_min' =>
                    $row['usia_min'] !== null
                    ? (int)$row['usia_min']
                    : null,

                'usia_max' =>
                    $row['usia_max'] !== null
                    ? (int)$row['usia_max']
                    : null,

                'kelas_sekolah_min' =>
                    $row['kelas_sekolah_min'] !== null
                    ? (int)$row['kelas_sekolah_min']
                    : null,

                'kelas_sekolah_max' =>
                    $row['kelas_sekolah_max'] !== null
                    ? (int)$row['kelas_sekolah_max']
                    : null,

                'allow_age_up' =>
                    $row['allow_age_up'] !== null
                    ? (int)$row['allow_age_up'] === 1
                    : $global['allow_age_up_default'],

                'allow_age_down' =>
                    $row['allow_age_down'] !== null
                    ? (int)$row['allow_age_down'] === 1
                    : $global['allow_age_down_default'],

                'require_main_age_member' =>
                    $row['require_main_age_member'] !== null
                    ? (int)$row['require_main_age_member'] === 1
                    : $global['require_main_age_member_default'],

                'gender_rule' =>
                    strtoupper(
                        trim(
                            (string)(
                                $row['gender_rule']
                                ?? 'ANY'
                            )
                        )
                    ),

                'tingkatan_min' =>
                    !empty($row['tingkatan_min'])
                    ? trim((string)$row['tingkatan_min'])
                    : null,

                'tingkatan_max' =>
                    !empty($row['tingkatan_max'])
                    ? trim((string)$row['tingkatan_max'])
                    : null,

                'status_rule' =>
                    strtoupper(
                        trim(
                            (string)(
                                $row['status_rule']
                                ?? 'AKTIF'
                            )
                        )
                    ),

                'catatan' =>
                    !empty($row['catatan'])
                    ? trim((string)$row['catatan'])
                    : null,
            ];

        } catch (Throwable $e) {

            return $default;
        }
    }


    function mkEligibilityModeEfektif(
        PDO $pdo,
        int $kelasId
    ): string {

        $global =
            mkEligibilityConfig(
                $pdo
            );

        $rule =
            mkEligibilityRuleKelas(
                $pdo,
                $kelasId
            );


        if (
            $rule['mode_klasifikasi']
            !==
            'INHERIT'
        ) {

            return
                $rule[
                    'mode_klasifikasi'
                ];
        }


        return
            $global[
                'mode_klasifikasi'
            ];
    }


    function mkHitungUsiaPadaTanggal(
        ?string $tanggalLahir,
        ?string $tanggalAcuan
    ): ?int {

        if (
            empty($tanggalLahir)
            ||
            empty($tanggalAcuan)
        ) {
            return null;
        }


        try {

            $lahir =
                new DateTimeImmutable(
                    $tanggalLahir
                );

            $acuan =
                new DateTimeImmutable(
                    $tanggalAcuan
                );


            if ($acuan < $lahir) {
                return null;
            }


            return
                (int)$lahir
                    ->diff($acuan)
                    ->y;

        } catch (Throwable $e) {

            return null;
        }
    }


    function mkEligibilityTanggalAcuan(
        PDO $pdo,
        ?string $tanggalKejuaraan = null
    ): ?string {

        $cfg =
            mkEligibilityConfig(
                $pdo
            );


        if (
            $cfg['tanggal_acuan_mode']
            ===
            'TANGGAL_TETAP'
        ) {

            return
                $cfg[
                    'tanggal_acuan_tetap'
                ];
        }


        if (!empty($tanggalKejuaraan)) {

            return
                $tanggalKejuaraan;
        }


        return null;
    }


    function mkEligibilityPreview(
        PDO $pdo,
        array $atlet,
        int $kelasId,
        ?string $tanggalKejuaraan = null
    ): array {

        /**
         * Engine OFF:
         * selalu lolos kompatibilitas lama.
         */
        if (
            !mkEligibilityEngineAktif(
                $pdo
            )
        ) {

            return [
                'engine_active' => false,
                'status' => 'BELUM_DINILAI',
                'blocking' => false,
                'messages' => [
                    'Eligibility Rule Engine belum diaktifkan.'
                ]
            ];
        }


        $rule =
            mkEligibilityRuleKelas(
                $pdo,
                $kelasId
            );


        if (
            empty(
                $rule['enabled']
            )
            ||
            $rule['status_rule']
            !==
            'AKTIF'
        ) {

            return [
                'engine_active' => true,
                'status' => 'BELUM_DINILAI',
                'blocking' => false,
                'messages' => [
                    'Kelas belum menggunakan aturan eligibility khusus.'
                ]
            ];
        }


        $mode =
            mkEligibilityModeEfektif(
                $pdo,
                $kelasId
            );


        $messages = [];

        $status =
            'SESUAI';


        /**
         * USIA
         */
        if (
            in_array(
                $mode,
                [
                    'USIA',
                    'USIA_EDU'
                ],
                true
            )
        ) {

            $tanggalAcuan =
                mkEligibilityTanggalAcuan(
                    $pdo,
                    $tanggalKejuaraan
                );

            $usia =
                mkHitungUsiaPadaTanggal(
                    $atlet['tanggal_lahir']
                    ?? null,
                    $tanggalAcuan
                );


            if ($usia === null) {

                $status =
                    'PERLU_VERIFIKASI';

                $messages[] =
                    'Tanggal lahir atau tanggal acuan usia belum lengkap.';

            } else {

                if (
                    $rule['usia_min'] !== null
                    &&
                    $usia < $rule['usia_min']
                ) {

                    if (
                        !empty(
                            $rule[
                                'allow_age_up'
                            ]
                        )
                    ) {

                        $status =
                            'NAIK_KATEGORI';

                        $messages[] =
                            'Usia atlet berada di bawah kelompok utama, namun naik kategori diizinkan.';

                    } else {

                        $status =
                            'TIDAK_MEMENUHI';

                        $messages[] =
                            'Usia atlet berada di bawah batas minimal kategori.';
                    }
                }


                if (
                    $rule['usia_max'] !== null
                    &&
                    $usia > $rule['usia_max']
                ) {

                    if (
                        !empty(
                            $rule[
                                'allow_age_down'
                            ]
                        )
                    ) {

                        $status =
                            'PERLU_VERIFIKASI';

                        $messages[] =
                            'Usia atlet melewati batas maksimum, namun down-scaling diizinkan oleh konfigurasi.';

                    } else {

                        $status =
                            'TIDAK_MEMENUHI';

                        $messages[] =
                            'Usia atlet melewati batas maksimum kategori.';
                    }
                }
            }
        }


        /**
         * EDU
         * Tahap 1 hanya preview.
         * Field kelas sekolah akan kita sambungkan pada tahap berikutnya.
         */
        if (
            in_array(
                $mode,
                [
                    'EDU',
                    'USIA_EDU'
                ],
                true
            )
        ) {

            $kelasSekolah =
                isset(
                    $atlet[
                        'kelas_sekolah'
                    ]
                )
                ? (int)$atlet[
                    'kelas_sekolah'
                ]
                : null;


            if (
                empty(
                    $kelasSekolah
                )
            ) {

                if (
                    $status
                    !==
                    'TIDAK_MEMENUHI'
                ) {

                    $status =
                        'PERLU_VERIFIKASI';
                }

                $messages[] =
                    'Data kelas sekolah belum tersedia.';
            }
        }


        if (empty($messages)) {
            $messages[] =
                'Atlet memenuhi aturan eligibility yang aktif.';
        }


        return [
            'engine_active' => true,
            'status' => $status,
            'blocking' =>
                $status
                ===
                'TIDAK_MEMENUHI',
            'mode' => $mode,
            'rule' => $rule,
            'messages' => $messages
        ];
    }

}
