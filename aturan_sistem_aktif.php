<?php
/**
 * ============================================================
 * MASSKENSHI V58
 * ATURAN SISTEM PERTANDINGAN AKTIF
 * ============================================================
 *
 * Sumber aturan bersama untuk:
 * - pengaturan_pertandingan.php
 * - manajemen_kelas.php
 * - drawing_bagan.php
 * - proses_simpan_drawing.php
 *
 * Tujuan:
 * 1. Pengaturan Pertandingan Aktif = sumber utama.
 * 2. Kelas dapat FOLLOW atau OVERRIDE.
 * 3. Embu FOLLOW dapat menentukan sistem berdasarkan peserta.
 * 4. Drawing yang sudah terkunci memakai snapshot.
 *
 * FILE INI TIDAK MELAKUKAN PERUBAHAN DATABASE.
 * ============================================================
 */

if (!function_exists('mkV58NormalizeSistem')) {

    /**
     * Normalisasi nama sistem.
     */
    function mkV58NormalizeSistem($value)
    {
        $value = trim((string)$value);
        $lower = strtolower($value);

        if (
            strpos($lower, 'double') !== false
        ) {
            return 'Double Eliminasi';
        }

        if (
            strpos($lower, 'gugur') !== false ||
            strpos($lower, 'single') !== false
        ) {
            return 'Sistem Gugur (Single Elimination)';
        }

        if (
            strpos($lower, 'babak 1') !== false ||
            strpos($lower, 'non pool') !== false ||
            strpos($lower, 'dua kali') !== false ||
            strpos($lower, '2 kali') !== false
        ) {
            return 'Babak 1 Babak 2 (Non Pool)';
        }

        if (
            strpos($lower, 'pool') !== false
        ) {
            return 'Babak Penyisihan (Pool)';
        }

        if (
            strpos($lower, '1 x main') !== false ||
            strpos($lower, 'final langsung') !== false
        ) {
            return '1 x Main';
        }

        return $value;
    }


    /**
     * Mapping teks sistem ke kode internal drawing.
     */
    function mkV58SistemToCode($value, $jenisLomba = '')
    {
        $sistem = mkV58NormalizeSistem($value);

        switch ($sistem) {
            case 'Double Eliminasi':
                return 'double_elim';

            case 'Sistem Gugur (Single Elimination)':
                return 'gugur';

            case 'Babak 1 Babak 2 (Non Pool)':
                return 'dua_kali';

            case 'Babak Penyisihan (Pool)':
                return 'pool';

            case '1 x Main':
                return 'final_langsung';
        }

        return strtolower(trim((string)$jenisLomba)) === 'randori'
            ? 'gugur'
            : 'dua_kali';
    }


    /**
     * Mapping kode drawing ke nama sistem.
     */
    function mkV58CodeToSistem($code)
    {
        switch (trim((string)$code)) {
            case 'double_elim':
                return 'Double Eliminasi';

            case 'gugur':
                return 'Sistem Gugur (Single Elimination)';

            case 'dua_kali':
                return 'Babak 1 Babak 2 (Non Pool)';

            case 'pool':
                return 'Babak Penyisihan (Pool)';

            case 'final_langsung':
                return '1 x Main';

            default:
                return '';
        }
    }


    /**
     * Ambil setting sederhana dari pengaturan_sistem.
     *
     * Bila tabel/key belum ada, gunakan default.
     */
    function mkV58GetSetting(PDO $pdo, $key, $default = null)
    {
        static $cache = [];

        $key = trim((string)$key);

        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT setting_value
                FROM pengaturan_sistem
                WHERE setting_key = ?
                LIMIT 1
            ");

            $stmt->execute([$key]);

            $result = $stmt->fetchColumn();

            if ($result !== false && $result !== null) {
                $cache[$key] = $result;
                return $result;
            }

        } catch (Throwable $e) {
            // Kompatibilitas instalasi lama.
        }

        $cache[$key] = $default;

        return $default;
    }


    /**
     * Simpan setting ke pengaturan_sistem.
     *
     * Compatible MySQL 5.7.
     */
    function mkV58SetSetting(PDO $pdo, $key, $value)
    {
        $key   = trim((string)$key);
        $value = (string)$value;

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM pengaturan_sistem
            WHERE setting_key = ?
        ");

        $stmt->execute([$key]);

        $exists = ((int)$stmt->fetchColumn() > 0);

        if ($exists) {

            $stmt = $pdo->prepare("
                UPDATE pengaturan_sistem
                SET setting_value = ?
                WHERE setting_key = ?
            ");

            return $stmt->execute([
                $value,
                $key
            ]);
        }

        $stmt = $pdo->prepare("
            INSERT INTO pengaturan_sistem
            (
                setting_key,
                setting_value
            )
            VALUES (?, ?)
        ");

        return $stmt->execute([
            $key,
            $value
        ]);
    }


    /**
     * Sistem utama Randori aktif.
     */
    function mkV58GetRandoriDefault(PDO $pdo)
    {
        $default = mkV58GetSetting(
            $pdo,
            'rule_sistem_randori',
            ''
        );

        /**
         * Kompatibilitas dengan config_sistem_kejuaraan lama.
         */
        if (trim((string)$default) === '') {
            try {
                $stmt = $pdo->prepare("
                    SELECT sistem_default
                    FROM config_sistem_kejuaraan
                    WHERE LOWER(TRIM(jenis_lomba)) = 'randori'
                    LIMIT 1
                ");

                $stmt->execute();

                $legacy = $stmt->fetchColumn();

                if ($legacy) {
                    $default = $legacy;
                }

            } catch (Throwable $e) {
                // Abaikan.
            }
        }

        if (trim((string)$default) === '') {
            $default = 'Sistem Gugur (Single Elimination)';
        }

        return mkV58NormalizeSistem($default);
    }


    /**
     * Mode aturan Embu aktif.
     *
     * AUTO_PESERTA:
     * sistem mengikuti jumlah peserta.
     *
     * MANUAL:
     * seluruh kelas Embu memakai sistem default manual.
     */
    function mkV58GetEmbuMode(PDO $pdo)
    {
        $mode = strtoupper(trim((string)mkV58GetSetting(
            $pdo,
            'rule_sistem_embu_mode',
            'AUTO_PESERTA'
        )));

        if (!in_array($mode, [
            'AUTO_PESERTA',
            'MANUAL'
        ], true)) {
            $mode = 'AUTO_PESERTA';
        }

        return $mode;
    }


    /**
     * Sistem Embu manual.
     */
    function mkV58GetEmbuManualDefault(PDO $pdo)
    {
        $default = mkV58GetSetting(
            $pdo,
            'rule_sistem_embu_manual',
            ''
        );

        /**
         * Compatibility config lama.
         */
        if (trim((string)$default) === '') {
            try {
                $stmt = $pdo->prepare("
                    SELECT sistem_default
                    FROM config_sistem_kejuaraan
                    WHERE LOWER(TRIM(jenis_lomba)) = 'embu'
                    LIMIT 1
                ");

                $stmt->execute();

                $legacy = $stmt->fetchColumn();

                if ($legacy) {
                    $default = $legacy;
                }

            } catch (Throwable $e) {
                // Abaikan.
            }
        }

        if (trim((string)$default) === '') {
            $default = 'Babak 1 Babak 2 (Non Pool)';
        }

        return mkV58NormalizeSistem($default);
    }


    /**
     * ============================================================
     * RULE OTOMATIS EMBU
     * ============================================================
     *
     * Kesepakatan:
     *
     * 1–9
     * → Babak 1 + Babak 2
     *
     * 10–18
     * → 2 Pool
     *
     * 19–27
     * → 3 Pool
     *
     * 28–36
     * → 4 Pool
     *
     * >36
     * → perlu telaah/manual.
     */
    function mkV58ResolveEmbuByPeserta($jumlahPeserta)
    {
        $jumlahPeserta = max(
            0,
            (int)$jumlahPeserta
        );

        if ($jumlahPeserta <= 9) {
            return [
                'valid'          => true,
                'sistem'         => 'Babak 1 Babak 2 (Non Pool)',
                'kode'           => 'dua_kali',
                'jumlah_pool'    => 0,
                'lolos_per_pool' => 0,
                'finalis'        => 0,
                'status'         => 'AUTO',
                'keterangan'     => '1–9 peserta: Babak 1 dan Babak 2.'
            ];
        }

        if ($jumlahPeserta <= 18) {
            return [
                'valid'          => true,
                'sistem'         => 'Babak Penyisihan (Pool)',
                'kode'           => 'pool',
                'jumlah_pool'    => 2,
                'lolos_per_pool' => 4,
                'finalis'        => 8,
                'status'         => 'AUTO',
                'keterangan'     => '10–18 peserta: 2 pool, masing-masing 4 peserta terbaik menuju final.'
            ];
        }

        if ($jumlahPeserta <= 27) {
            return [
                'valid'          => true,
                'sistem'         => 'Babak Penyisihan (Pool)',
                'kode'           => 'pool',
                'jumlah_pool'    => 3,
                'lolos_per_pool' => 3,
                'finalis'        => 9,
                'status'         => 'AUTO',
                'keterangan'     => '19–27 peserta: 3 pool, masing-masing 3 peserta terbaik menuju final.'
            ];
        }

        if ($jumlahPeserta <= 36) {
            return [
                'valid'          => true,
                'sistem'         => 'Babak Penyisihan (Pool)',
                'kode'           => 'pool',
                'jumlah_pool'    => 4,
                'lolos_per_pool' => 2,
                'finalis'        => 8,
                'status'         => 'AUTO',
                'keterangan'     => '28–36 peserta: 4 pool, masing-masing 2 peserta terbaik menuju final.'
            ];
        }

        return [
            'valid'          => false,
            'sistem'         => '',
            'kode'           => '',
            'jumlah_pool'    => 0,
            'lolos_per_pool' => 0,
            'finalis'        => 0,
            'status'         => 'PERLU_TELAAH',
            'keterangan'     => 'Peserta lebih dari 36. Sistem pertandingan harus ditentukan melalui override/manual.'
        ];
    }


    /**
     * Ambil snapshot kelas bila sudah pernah terkunci.
     */
    function mkV58GetSnapshot(PDO $pdo, $kelasId)
    {
        $kelasId = (int)$kelasId;

        if ($kelasId <= 0) {
            return null;
        }

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM kelas_rule_snapshot
                WHERE kelas_id = ?
                LIMIT 1
            ");

            $stmt->execute([$kelasId]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return $row ?: null;

        } catch (Throwable $e) {
            return null;
        }
    }


    /**
     * Hitung sistem pertandingan efektif sebuah kelas.
     *
     * Prioritas:
     *
     * 1. SNAPSHOT
     * 2. OVERRIDE KELAS
     * 3. FOLLOW PENGATURAN AKTIF
     */
    function mkV58ResolveSistemKelas(
        PDO $pdo,
        array $kelas,
        $jumlahPeserta = 0
    ) {
        $kelasId = (int)($kelas['id'] ?? 0);

        /**
         * 1. SNAPSHOT
         */
        if ($kelasId > 0) {
            $snapshot = mkV58GetSnapshot(
                $pdo,
                $kelasId
            );

            if ($snapshot) {
                return [
                    'valid'       => true,
                    'locked'      => true,
                    'sumber'      => 'SNAPSHOT',
                    'sistem'      => mkV58NormalizeSistem(
                        $snapshot['sistem_efektif'] ?? ''
                    ),
                    'kode'        => mkV58SistemToCode(
                        $snapshot['sistem_efektif'] ?? '',
                        $snapshot['jenis_lomba'] ?? ''
                    ),
                    'jumlah_pool' => (int)($snapshot['jumlah_pool'] ?? 0),
                    'keterangan'  => 'Menggunakan snapshot aturan saat drawing dibuat.'
                ];
            }
        }

        $jenis = strtolower(trim(
            (string)($kelas['jenis_lomba'] ?? '')
        ));

        $mode = strtoupper(trim(
            (string)($kelas['aturan_sistem_mode'] ?? 'FOLLOW')
        ));

        if (!in_array($mode, [
            'FOLLOW',
            'OVERRIDE'
        ], true)) {
            $mode = 'FOLLOW';
        }

        /**
         * 2. OVERRIDE
         */
        if ($mode === 'OVERRIDE') {

            $override = trim((string)(
                $kelas['sistem_pertandingan_override']
                ?? ''
            ));

            /**
             * Compatibility bila data override lama
             * masih berada di sistem_pertandingan.
             */
            if ($override === '') {
                $override = trim((string)(
                    $kelas['sistem_pertandingan']
                    ?? ''
                ));
            }

            if ($override !== '') {
                return [
                    'valid'       => true,
                    'locked'      => false,
                    'sumber'      => 'OVERRIDE',
                    'sistem'      => mkV58NormalizeSistem($override),
                    'kode'        => mkV58SistemToCode(
                        $override,
                        $jenis
                    ),
                    'jumlah_pool' => (
                        mkV58SistemToCode(
                            $override,
                            $jenis
                        ) === 'pool'
                    ) ? max(
                        1,
                        (int)($kelas['max_peserta_pool'] ?? 0)
                    ) : 0,
                    'keterangan' => 'Menggunakan override khusus kelas.'
                ];
            }
        }

        /**
         * 3A. FOLLOW RANDORI
         */
        if ($jenis === 'randori') {

            $sistem = mkV58GetRandoriDefault($pdo);

            return [
                'valid'       => true,
                'locked'      => false,
                'sumber'      => 'FOLLOW',
                'sistem'      => $sistem,
                'kode'        => mkV58SistemToCode(
                    $sistem,
                    'Randori'
                ),
                'jumlah_pool' => 0,
                'keterangan'  => 'Mengikuti Pengaturan Pertandingan Aktif Randori.'
            ];
        }

        /**
         * 3B. FOLLOW EMBU
         */
        if ($jenis === 'embu') {

            $embuMode = mkV58GetEmbuMode($pdo);

            if ($embuMode === 'MANUAL') {

                $sistem = mkV58GetEmbuManualDefault($pdo);

                return [
                    'valid'       => true,
                    'locked'      => false,
                    'sumber'      => 'FOLLOW',
                    'sistem'      => $sistem,
                    'kode'        => mkV58SistemToCode(
                        $sistem,
                        'Embu'
                    ),
                    'jumlah_pool' => 0,
                    'keterangan'  => 'Mengikuti sistem Embu manual pada Pengaturan Pertandingan Aktif.'
                ];
            }

            $rule = mkV58ResolveEmbuByPeserta(
                $jumlahPeserta
            );

            $rule['locked'] = false;
            $rule['sumber'] = 'FOLLOW_AUTO';

            return $rule;
        }

        /**
         * Fallback.
         */
        return [
            'valid'       => false,
            'locked'      => false,
            'sumber'      => 'UNKNOWN',
            'sistem'      => '',
            'kode'        => '',
            'jumlah_pool' => 0,
            'keterangan'  => 'Jenis lomba tidak dikenali.'
        ];
    }


    /**
     * Simpan snapshot saat drawing dikunci.
     */
    function mkV58LockSnapshot(
        PDO $pdo,
        array $kelas,
        $jumlahPeserta,
        array $resolved
    ) {
        $kelasId = (int)($kelas['id'] ?? 0);

        if ($kelasId <= 0) {
            throw new RuntimeException(
                'ID kelas tidak valid untuk snapshot.'
            );
        }

        /**
         * Snapshot immutable.
         * Kalau sudah ada, jangan ditimpa.
         */
        $existing = mkV58GetSnapshot(
            $pdo,
            $kelasId
        );

        if ($existing) {
            return $existing;
        }

        $jenis = trim((string)(
            $kelas['jenis_lomba'] ?? ''
        ));

        $sistem = trim((string)(
            $resolved['sistem'] ?? ''
        ));

        if ($sistem === '') {
            throw new RuntimeException(
                'Sistem pertandingan efektif belum dapat ditentukan.'
            );
        }

        $sumber = trim((string)(
            $resolved['sumber'] ?? 'FOLLOW'
        ));

        $jumlahPool = max(
            0,
            (int)($resolved['jumlah_pool'] ?? 0)
        );

        $maxPool = max(
            0,
            (int)($kelas['max_peserta_pool'] ?? 0)
        );

        $aturanJson = json_encode(
            $resolved,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        );

        $stmt = $pdo->prepare("
            INSERT INTO kelas_rule_snapshot
            (
                kelas_id,
                jenis_lomba,
                sistem_efektif,
                sumber_sistem,
                jumlah_peserta,
                jumlah_pool,
                maksimal_peserta_pool,
                aturan_json,
                locked_at
            )
            VALUES
            (
                :kelas_id,
                :jenis_lomba,
                :sistem,
                :sumber,
                :jumlah_peserta,
                :jumlah_pool,
                :maksimal_pool,
                :aturan_json,
                NOW()
            )
        ");

        $stmt->execute([
            ':kelas_id'       => $kelasId,
            ':jenis_lomba'    => $jenis,
            ':sistem'         => $sistem,
            ':sumber'         => $sumber,
            ':jumlah_peserta' => (int)$jumlahPeserta,
            ':jumlah_pool'    => $jumlahPool,
            ':maksimal_pool'  => $maxPool,
            ':aturan_json'    => $aturanJson
        ]);

        /**
         * Tandai kelas sudah terkunci.
         */
        $stmt = $pdo->prepare("
            UPDATE master_kelas
            SET aturan_snapshot_locked = 1
            WHERE id = ?
        ");

        $stmt->execute([$kelasId]);

        return mkV58GetSnapshot(
            $pdo,
            $kelasId
        );
    }
}