<?php
/**
 * MASSKENSHI V74 SAFE RESET
 * proses_hapus_semua_atlet.php
 *
 * RESET SEMUA DATA KENSHI
 *
 * DIPERTAHANKAN:
 * - master_kelas
 * - kontingen
 * - konfigurasi pertandingan
 * - pengaturan sistem
 * - pengaturan logo
 * - user/admin
 *
 * DIHAPUS:
 * - atlet
 * - pendaftaran
 * - pemetaan peserta
 * - drawing
 * - snapshot drawing
 * - rundown
 * - hasil pertandingan
 * - scoring
 * - outcome
 * - medali
 * - state pertandingan
 */

require_once 'auth_check.php';


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


require_once __DIR__ . '/config.php';



/**
 * ==========================================================
 * LOGIN
 * ==========================================================
 */

if (
    !isset($_SESSION['admin_logged_in']) ||
    $_SESSION['admin_logged_in'] !== true
) {

    header(
        'Location: login_admin.php'
    );

    exit;
}



/**
 * ==========================================================
 * REDIRECT MESSAGE
 * ==========================================================
 */

function resetKenshiRedirect(
    string $tipe,
    string $pesan
): void {

    $_SESSION['notif_tipe'] =
        $tipe;


    $_SESSION['notif_pesan'] =
        $pesan;


    header(
        'Location: manajemen_atlet.php'
    );


    exit;
}



/**
 * ==========================================================
 * REQUEST
 * ==========================================================
 */

if (
    $_SERVER['REQUEST_METHOD']
    !==
    'POST'
) {

    resetKenshiRedirect(
        'gagal',
        'Metode request tidak diizinkan.'
    );

}



/**
 * ==========================================================
 * CSRF
 * ==========================================================
 */

$csrf =
    (string)(
        $_POST['csrf_token']
        ?? ''
    );


if (
    empty(
        $_SESSION['csrf_token']
    )

    ||

    $csrf === ''

    ||

    !hash_equals(
        (string)$_SESSION['csrf_token'],
        $csrf
    )
) {

    resetKenshiRedirect(
        'gagal',
        'Token keamanan tidak valid. '
        . 'Silakan refresh halaman dan coba kembali.'
    );

}



/**
 * ==========================================================
 * KONFIRMASI
 * ==========================================================
 */

$konfirmasi =
    trim(
        (string)(
            $_POST['konfirmasi']
            ?? ''
        )
    );


if (
    $konfirmasi !==
    'HAPUS SEMUA KENSHI'
) {

    resetKenshiRedirect(
        'gagal',
        'Konfirmasi penghapusan tidak sesuai.'
    );

}



/**
 * ==========================================================
 * TABLE EXISTS
 * ==========================================================
 */

function resetKenshiTableExists(
    PDO $pdo,
    string $table
): bool {

    try {


        $stmt =
            $pdo->prepare(
                'SHOW TABLES LIKE ?'
            );


        $stmt->execute(
            [$table]
        );


        return
            (bool)$stmt
                ->fetchColumn();


    } catch (Throwable $e) {


        return false;

    }

}



/**
 * ==========================================================
 * COLUMN LIST
 * ==========================================================
 */

function resetKenshiColumns(
    PDO $pdo,
    string $table
): array {

    $hasil = [];


    try {


        $safeTable =
            str_replace(
                '`',
                '',
                $table
            );


        $stmt =
            $pdo->query(
                "
                SHOW COLUMNS
                FROM `{$safeTable}`
                "
            );


        foreach (
            $stmt->fetchAll(
                PDO::FETCH_ASSOC
            )
            as $row
        ) {


            $field =
                strtolower(
                    trim(
                        (string)(
                            $row['Field']
                            ?? ''
                        )
                    )
                );


            if ($field !== '') {

                $hasil[
                    $field
                ] = $row;

            }

        }


    } catch (Throwable $e) {
    }


    return $hasil;

}



/**
 * ==========================================================
 * DELETE TABLE CONTENT
 * ==========================================================
 */

function resetKenshiDeleteTable(
    PDO $pdo,
    string $table,
    array &$log
): void {


    if (
        !resetKenshiTableExists(
            $pdo,
            $table
        )
    ) {

        return;

    }



    $safeTable =
        str_replace(
            '`',
            '',
            $table
        );



    $jumlah =
        $pdo->exec(
            "
            DELETE
            FROM `{$safeTable}`
            "
        );



    $log[
        $safeTable
    ] =
        (int)$jumlah;

}



/**
 * ==========================================================
 * START RESET
 * ==========================================================
 */

try {


    /**
     * Hitung atlet sebelum dihapus
     */

    $jumlahAtlet = 0;


    if (
        resetKenshiTableExists(
            $pdo,
            'atlet'
        )
    ) {


        $jumlahAtlet =
            (int)$pdo
                ->query(
                    "
                    SELECT
                        COUNT(*)

                    FROM
                        atlet
                    "
                )
                ->fetchColumn();

    }



    /**
     * ======================================================
     * TRANSACTION
     * ======================================================
     */

    $pdo->beginTransaction();


    $logHapus = [];



    /**
     * ======================================================
     * DAFTAR DATA TURUNAN
     * ======================================================
     *
     * Diurutkan dari data hasil paling hilir
     * menuju data peserta.
     */

    // V74 SAFE RESET: whitelist eksplisit.
    // Tabel yang tidak tercantum di sini TIDAK akan dihapus otomatis.
    // Urutan disusun dari data paling hilir menuju data peserta.
    $daftarTabel = [

        // HASIL AKHIR / KLASIFIKASI
        'perolehan_medali',
        'klasemen_juara',

        // EMBU / SCORING FINAL & SEMENTARA
        'penilaian_embu_disahkan',
        'hasil_embu',
        'penilaian_sementara',
        'audit_trail_nilai',

        // RANDORI / PELANGGARAN / OUTCOME
        'randori_score_breakdown',
        'randori_warning_log',
        'sinyal_pelanggaran',
        'log_pelanggaran',
        'log_skor_bagan',
        'randori_match_outcome',
        'randori_disqualification',

        // PENILAIAN LEGACY / KOMPATIBILITAS
        'nilai_juri',
        'penilaian_embu',
        'penilaian_randori',
        'hasil_penilaian',

        // PENGESAHAN
        'pengesahan_pertandingan',
        'pengesahan_penilaian',
        'pengesahan_scan_log',
        'pengesahan_integrity_log',

        // LIVE / STATE / TV
        'panitera_assignment_state',
        'live_tv_state',
        'matras_live_state',
        'session_matras',
        'drawing_live_state',
        'tv_presensi_state',

        // VAR / SESSION
        'var_pertandingan',
        'rekaman_var',

        // PERTANDINGAN & PANGGILAN
        // Log/panggilan harus dibersihkan sebelum tabel pertandingan.
        'pertandingan_log',
        'pertandingan_panggilan',
        'pertandingan',

        // JADWAL / RUNDOWN
        'rundown_detail',
        'rundown_hari',
        'jadwal_pertandingan',

        // FESTIVAL
        'festival_pool_peserta',
        'festival_drawing_audit',
        'festival_drawing_state',

        // DRAWING PROTOCOL / AUDIT
        'drawing_protocol_state',
        'drawing_protocol_audit',
        'drawing_audit_log',
        'drawing_audit_log_v2',

        // HASIL DRAWING
        'hasil_drawing',

        // RULE SNAPSHOT
        'kelas_rule_snapshot',
        'drawing_rule_snapshot',

        // PENDAFTARAN / PEMETAAN
        'pendaftaran_atlet',
        'pemetaan_by_name',
    ];



    /**
     * ======================================================
     * DELETE DATA TURUNAN
     * ======================================================
     */

    foreach (
        $daftarTabel
        as $namaTabel
    ) {


        resetKenshiDeleteTable(
            $pdo,
            $namaTabel,
            $logHapus
        );

    }



    /**
     * ======================================================
     * V74 - TIDAK ADA AUTO-DELETE BERDASARKAN FOREIGN KEY
     * ======================================================
     *
     * Alasan keamanan:
     * tabel baru/arsip/audit tidak boleh ikut terhapus hanya karena
     * mempunyai relasi ke atlet.id. Semua tabel yang boleh dibersihkan
     * harus masuk whitelist $daftarTabel di atas secara eksplisit.
     */

    // Bersihkan pending perpindahan Panel Wasit yang mengacu peserta lama,
    // tetapi pertahankan roster W1-W5 aktif dan histori audit wasit.
    if (resetKenshiTableExists($pdo, 'wasit_panel_assignment')) {
        $kolomPanel = resetKenshiColumns($pdo, 'wasit_panel_assignment');
        $setPanel = [];
        if (isset($kolomPanel['pending_wasit_id'])) {
            $setPanel[] = 'pending_wasit_id = NULL';
        }
        if (isset($kolomPanel['pending_after_peserta_id'])) {
            $setPanel[] = 'pending_after_peserta_id = NULL';
        }
        if (isset($kolomPanel['pending_requested_at'])) {
            $setPanel[] = 'pending_requested_at = NULL';
        }
        if (isset($kolomPanel['pending_requested_by'])) {
            $setPanel[] = 'pending_requested_by = NULL';
        }
        if (!empty($setPanel)) {
            $pdo->exec('UPDATE wasit_panel_assignment SET ' . implode(', ', $setPanel));
        }
    }


    /**
     * ======================================================
     * HAPUS ATLET
     * ======================================================
     */

    resetKenshiDeleteTable(
        $pdo,
        'atlet',
        $logHapus
    );



    /**
     * ======================================================
     * RESET MASTER KELAS
     * ======================================================
     *
     * Master kelas TIDAK dihapus.
     *
     * Yang dilakukan:
     * - status drawing kembali Belum Diundi
     * - snapshot unlock
     *
     * FOLLOW / OVERRIDE kelas tetap dipertahankan.
     */

    if (
        resetKenshiTableExists(
            $pdo,
            'master_kelas'
        )
    ) {


        $kolom =
            resetKenshiColumns(
                $pdo,
                'master_kelas'
            );


        $set = [];



        if (
            isset(
                $kolom[
                    'status_drawing'
                ]
            )
        ) {

            $set[] =
                "
                status_drawing =
                'Belum Diundi'
                ";

        }



        if (
            isset(
                $kolom[
                    'aturan_snapshot_locked'
                ]
            )
        ) {

            $set[] =
                "
                aturan_snapshot_locked = 0
                ";

        }



        if (
            !empty($set)
        ) {


            $pdo->exec(
                "
                UPDATE
                    master_kelas

                SET
                    "
                    .
                    implode(
                        ', ',
                        $set
                    )
            );

        }

    }



    /**
     * ======================================================
     * COMMIT
     * ======================================================
     */

    $pdo->commit();



    /**
     * TOKEN BARU
     */

    $_SESSION['csrf_token'] =
        bin2hex(
            random_bytes(32)
        );



    /**
     * ======================================================
     * DETAIL JUMLAH DATA TERHAPUS
     * ======================================================
     */

    $detail = [];


    foreach (
        $logHapus
        as $table => $jumlah
    ) {


        if (
            $jumlah > 0
        ) {


            $detail[] =
                $table
                .
                ': '
                .
                $jumlah;

        }

    }



    /**
     * ======================================================
     * PESAN SUKSES
     * ======================================================
     */

    $pesan =
        'RESET BERHASIL. '
        .
        $jumlahAtlet
        .
        ' data Kenshi telah dihapus. '
        .
        'Master kelas, kontingen, konfigurasi pertandingan, '
        .
        'logo, user/admin dan pengaturan sistem tetap dipertahankan.';



    if (
        !empty($detail)
    ) {


        $pesan .=
            ' Data turunan yang dibersihkan: '
            .
            implode(
                ', ',
                array_slice(
                    $detail,
                    0,
                    10
                )
            );


        if (
            count($detail) > 10
        ) {

            $pesan .=
                ', dan tabel terkait lainnya';

        }


        $pesan .= '.';

    }



    resetKenshiRedirect(
        'sukses',
        $pesan
    );



} catch (Throwable $e) {


    /**
     * ======================================================
     * ROLLBACK
     * ======================================================
     */

    if (
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }



    /**
     * LOG SERVER
     */

    error_log(
        '[RESET SEMUA KENSHI] '
        .
        $e->getMessage()
    );



    resetKenshiRedirect(

        'gagal',

        'Reset data Kenshi gagal. '
        .
        'Seluruh transaksi telah dibatalkan sehingga '
        .
        'tidak ada penghapusan setengah jalan. '
        .
        'Silakan cek error_debug.log / error log server.'

    );

}