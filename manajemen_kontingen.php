<?php
// V74 DOWNLOAD WAZA EMBU
// - Export CSV Excel: Kontingen, Kelas Embu, Komposisi/Regu, Peserta, Waza 1-6.
// - Data read-only dari pemetaan_by_name; tidak mengubah fungsi Manajemen Kontingen.
/**
 * manajemen_kontingen.php
 * V73 RESET DATA KONTINGEN — FK AWARE
 * Perbaikan: penghapusan mengikuti dependency Foreign Key child → parent.
 * Halaman Manajemen Kontingen, PIN Akses, Logo Dojo, Import Masal, dan ID Card Official
 * Tambahan: hapus semua kontingen + atlet + data pendaftaran + logo/foto official secara aman.
 */

require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config.php';

// Validasi akses khusus admin (Telah diperbaiki simbol logikanya)
if (!isset($_SESSION['admin_logged_in']) ||$_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ============================================================
 * V72 — HAPUS SEMUA KONTINGEN + DATA TURUNAN
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'hapus_semua_kontingen_v72') {

    try {
        $csrfPostV72 = (string)($_POST['csrf_token'] ?? '');
        $csrfSessV72 = (string)($_SESSION['csrf_token'] ?? '');

        if ($csrfPostV72 === '' || $csrfSessV72 === ''
            || !hash_equals($csrfSessV72, $csrfPostV72)) {
            throw new RuntimeException('Token keamanan CSRF tidak valid.');
        }

        if (trim((string)($_POST['konfirmasi_hapus_semua'] ?? ''))
            !== 'HAPUS SEMUA KONTINGEN') {
            throw new RuntimeException(
                'Konfirmasi tidak sesuai. Ketik persis: HAPUS SEMUA KONTINGEN'
            );
        }

        $tableExistsV72 = static function(PDO $pdo, string $table): bool {
            try {
                $st = $pdo->prepare("
                    SELECT 1
                    FROM information_schema.tables
                    WHERE table_schema = DATABASE()
                      AND table_name = ?
                    LIMIT 1
                ");
                $st->execute([$table]);
                return (bool)$st->fetchColumn();
            } catch (Throwable $e) {
                return false;
            }
        };

        $columnExistsV72 = static function(PDO $pdo, string $table, string $column): bool {
            try {
                $st = $pdo->prepare("
                    SELECT 1
                    FROM information_schema.columns
                    WHERE table_schema = DATABASE()
                      AND table_name = ?
                      AND column_name = ?
                    LIMIT 1
                ");
                $st->execute([$table, $column]);
                return (bool)$st->fetchColumn();
            } catch (Throwable $e) {
                return false;
            }
        };

        $logoFilesV72 = [];
        $officialFilesV72 = [];

        if ($tableExistsV72($pdo, 'kontingen')
            && $columnExistsV72($pdo, 'kontingen', 'logo_kontingen')) {
            try {
                $logoFilesV72 = $pdo->query("
                    SELECT logo_kontingen
                    FROM kontingen
                    WHERE logo_kontingen IS NOT NULL
                      AND TRIM(logo_kontingen) <> ''
                ")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } catch (Throwable $e) {}
        }

        if ($tableExistsV72($pdo, 'manajer_official')
            && $columnExistsV72($pdo, 'manajer_official', 'foto_profil')) {
            try {
                $officialFilesV72 = $pdo->query("
                    SELECT foto_profil
                    FROM manajer_official
                    WHERE foto_profil IS NOT NULL
                      AND TRIM(foto_profil) <> ''
                ")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } catch (Throwable $e) {}
        }

        $jumlahKontingenV72 = $tableExistsV72($pdo, 'kontingen')
            ? (int)$pdo->query("SELECT COUNT(*) FROM kontingen")->fetchColumn()
            : 0;
        $jumlahAtletV72 = $tableExistsV72($pdo, 'atlet')
            ? (int)$pdo->query("SELECT COUNT(*) FROM atlet")->fetchColumn()
            : 0;

        $pdo->beginTransaction();

        // ============================================================
        // V73 — FK AWARE PURGE
        // ============================================================
        // Seed:
        // - tabel yang mempunyai kontingen_id
        // - tabel yang mempunyai atlet_id / *_atlet_id
        // - master peserta legacy + master peserta Event V3
        //
        // Lalu secara rekursif tambahkan seluruh CHILD table yang
        // mempunyai FK ke salah satu tabel seed. Setelah itu tentukan
        // urutan DELETE child -> parent dari metadata FK MySQL.
        $purgeSetV73 = [];

        $addTableV73 = static function(string $table) use (&$purgeSetV73, $tableExistsV72, $pdo): void {
            $table = trim($table);
            if ($table === '') return;
            if (!$tableExistsV72($pdo, $table)) return;
            $purgeSetV73[$table] = true;
        };

        // Root/master peserta yang memang harus kosong saat reset kontingen.
        foreach ([
            'kontingen',
            'atlet',
            'mk_event_kontingen',
            'mk_event_atlet',
            'pemetaan_by_name',
            'pendaftaran_atlet',
            'pendaftaran_by_number',
            'pendaftaran_rule_finalisasi',
            'manajer_official',
        ] as $rootV73) {
            $addTableV73($rootV73);
        }

        // Semua tabel yang secara semantik menyimpan referensi kontingen/atlet.
        try {
            $st = $pdo->query("
                SELECT DISTINCT table_name
                FROM information_schema.columns
                WHERE table_schema = DATABASE()
                  AND (
                        column_name = 'kontingen_id'
                     OR column_name = 'atlet_id'
                     OR column_name LIKE '%\_atlet_id' ESCAPE '\\\\'
                  )
                ORDER BY table_name
            ");
            foreach (($st->fetchAll(PDO::FETCH_COLUMN) ?: []) as $tableV73) {
                $addTableV73((string)$tableV73);
            }
        } catch (Throwable $e) {}

        // Tambahkan child FK secara rekursif.
        // Contoh kasus yang memicu bug:
        // mk_event_pendaftaran_anggota.atlet_id -> mk_event_atlet.id
        $changedV73 = true;
        $guardV73 = 0;

        while ($changedV73 && $guardV73 < 50) {
            $changedV73 = false;
            $guardV73++;

            $parentsV73 = array_keys($purgeSetV73);
            if (!$parentsV73) break;

            $phV73 = implode(',', array_fill(0, count($parentsV73), '?'));

            $sqlChildV73 = "
                SELECT DISTINCT TABLE_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                  AND REFERENCED_TABLE_SCHEMA = DATABASE()
                  AND REFERENCED_TABLE_NAME IN ($phV73)
                  AND TABLE_NAME IS NOT NULL
            ";

            $stChildV73 = $pdo->prepare($sqlChildV73);
            $stChildV73->execute($parentsV73);

            foreach (($stChildV73->fetchAll(PDO::FETCH_COLUMN) ?: []) as $childV73) {
                $childV73 = (string)$childV73;
                if (!isset($purgeSetV73[$childV73]) && $tableExistsV72($pdo, $childV73)) {
                    $purgeSetV73[$childV73] = true;
                    $changedV73 = true;
                }
            }
        }

        $purgeTablesV73 = array_keys($purgeSetV73);

        // Ambil relasi FK di dalam set purge.
        $edgesV73 = [];       // child => [parent => true]
        $incomingV73 = [];    // parent => jumlah child yang belum dihapus

        foreach ($purgeTablesV73 as $tV73) {
            $edgesV73[$tV73] = [];
            $incomingV73[$tV73] = 0;
        }

        if ($purgeTablesV73) {
            $phV73 = implode(',', array_fill(0, count($purgeTablesV73), '?'));
            $sqlFkV73 = "
                SELECT TABLE_NAME AS child_table,
                       REFERENCED_TABLE_NAME AS parent_table
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                  AND REFERENCED_TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME IN ($phV73)
                  AND REFERENCED_TABLE_NAME IN ($phV73)
                  AND REFERENCED_TABLE_NAME IS NOT NULL
            ";

            $paramsFkV73 = array_merge($purgeTablesV73, $purgeTablesV73);
            $stFkV73 = $pdo->prepare($sqlFkV73);
            $stFkV73->execute($paramsFkV73);

            foreach (($stFkV73->fetchAll(PDO::FETCH_ASSOC) ?: []) as $fkV73) {
                $childV73 = (string)$fkV73['child_table'];
                $parentV73 = (string)$fkV73['parent_table'];

                if ($childV73 === '' || $parentV73 === '' || $childV73 === $parentV73) {
                    continue;
                }

                if (!isset($edgesV73[$childV73][$parentV73])) {
                    $edgesV73[$childV73][$parentV73] = true;
                    $incomingV73[$parentV73] = ($incomingV73[$parentV73] ?? 0) + 1;
                }
            }
        }

        // Topological order child -> parent.
        // Tabel tanpa child yang mengarah kepadanya aman dihapus terlebih dahulu.
        $queueV73 = [];
        foreach ($purgeTablesV73 as $tV73) {
            if (($incomingV73[$tV73] ?? 0) === 0) {
                $queueV73[] = $tV73;
            }
        }

        sort($queueV73, SORT_STRING);

        $deleteOrderV73 = [];
        while ($queueV73) {
            $tableV73 = array_shift($queueV73);
            $deleteOrderV73[] = $tableV73;

            foreach (array_keys($edgesV73[$tableV73] ?? []) as $parentV73) {
                $incomingV73[$parentV73]--;
                if ($incomingV73[$parentV73] === 0) {
                    $queueV73[] = $parentV73;
                    sort($queueV73, SORT_STRING);
                }
            }
        }

        // Bila ada cycle FK, jangan matikan FOREIGN_KEY_CHECKS.
        // Gunakan retry delete untuk sisa tabel; jika benar-benar cyclic,
        // exception akan menjelaskan tabel mana yang belum dapat dibersihkan.
        $remainingV73 = array_values(array_diff($purgeTablesV73, $deleteOrderV73));
        $deleteOrderV73 = array_values(array_unique(array_merge($deleteOrderV73, $remainingV73)));

        $deletedTablesV73 = [];
        $pendingV73 = $deleteOrderV73;
        $lastErrorsV73 = [];
        $passV73 = 0;

        while ($pendingV73 && $passV73 < max(5, count($pendingV73) + 2)) {
            $passV73++;
            $nextPendingV73 = [];
            $progressV73 = false;

            foreach ($pendingV73 as $tableV73) {
                if (!$tableExistsV72($pdo, $tableV73)) continue;

                $safeTableV73 = str_replace('`', '``', $tableV73);

                try {
                    $pdo->exec("DELETE FROM `{$safeTableV73}`");
                    $deletedTablesV73[] = $tableV73;
                    $progressV73 = true;
                    unset($lastErrorsV73[$tableV73]);
                } catch (PDOException $e) {
                    // FK constraint: tunda sampai child-nya terhapus.
                    if ((string)$e->getCode() === '23000') {
                        $nextPendingV73[] = $tableV73;
                        $lastErrorsV73[$tableV73] = $e->getMessage();
                        continue;
                    }
                    throw $e;
                }
            }

            if (!$nextPendingV73) {
                $pendingV73 = [];
                break;
            }

            if (!$progressV73) {
                $pendingV73 = $nextPendingV73;
                break;
            }

            $pendingV73 = $nextPendingV73;
        }

        if ($pendingV73) {
            $firstBlockedV73 = (string)$pendingV73[0];
            $detailBlockedV73 = (string)($lastErrorsV73[$firstBlockedV73] ?? 'Foreign key masih aktif.');

            throw new RuntimeException(
                'Reset tertahan oleh relasi database pada tabel '
                . $firstBlockedV73
                . '. Detail: '
                . $detailBlockedV73
            );
        }

        if (!$pdo->inTransaction()) {
            throw new RuntimeException('Transaksi terputus sebelum commit.');
        }

        $pdo->commit();

        // Hapus file fisik sesudah database sukses.
        $deletedFilesV72 = 0;
        $failedFilesV72 = 0;

        $safeUnlinkV72 = static function(string $relativePath) use (&$deletedFilesV72, &$failedFilesV72): void {
            $relativePath = trim($relativePath);
            if ($relativePath === '') return;

            $normalized = str_replace('\\', '/', $relativePath);
            if (!str_starts_with($normalized, 'uploads/logo/')
                && !str_starts_with($normalized, 'uploads/official/')) {
                return;
            }

            $full = __DIR__ . '/' . ltrim($normalized, '/');
            if (is_file($full)) {
                if (@unlink($full)) $deletedFilesV72++;
                else $failedFilesV72++;
            }
        };

        foreach ($logoFilesV72 as $f) $safeUnlinkV72((string)$f);
        foreach ($officialFilesV72 as $f) $safeUnlinkV72((string)$f);

        // Bersihkan logo orphan lama dengan pola standar MassKenshi.
        $logoDirV72 = __DIR__ . '/uploads/logo';
        if (is_dir($logoDirV72)) {
            foreach (glob($logoDirV72 . '/logo_kontingen_*') ?: [] as $fileV72) {
                if (is_file($fileV72)) {
                    if (@unlink($fileV72)) $deletedFilesV72++;
                    else $failedFilesV72++;
                }
            }
        }

        $msgV72 = "Reset data kontingen berhasil. "
            . $jumlahKontingenV72 . " kontingen dan "
            . $jumlahAtletV72 . " atlet telah dihapus. "
            . count(array_unique($deletedTablesV73 ?? [])) . " tabel data peserta dibersihkan. "
            . $deletedFilesV72 . " file logo/foto ikut dibersihkan.";

        if ($failedFilesV72 > 0) {
            $msgV72 .= " {$failedFilesV72} file tidak dapat dihapus karena izin file.";
        }

        $_SESSION['notif_pesan'] = $msgV72;
        $_SESSION['notif_tipe'] = 'sukses';

    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $ignore) {}
        }

        $_SESSION['notif_pesan'] =
            'Gagal menghapus semua kontingen: ' . $e->getMessage();
        $_SESSION['notif_tipe'] = 'gagal';
    }

    header('Location: manajemen_kontingen.php');
    exit;
}

// 1. KESIAPAN TABEL OFFICIAL (READ-ONLY, TANPA RUNTIME DDL)
$manajerOfficialReady = false;
try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stReady = $pdo->query("SHOW TABLES LIKE 'manajer_official'");
        $manajerOfficialReady = (bool)($stReady && $stReady->fetchColumn());
    }
} catch (\Throwable $e) {
    $manajerOfficialReady = false;
}

// 2. AMBIL DATA KONTINGEN & OFFICIAL
$daftar_kontingen = [];
try {
    if (isset($pdo) &&$pdo instanceof PDO) {
        $stmt =$pdo->query("
            SELECT k.*, 
                   (SELECT COUNT(*) FROM atlet a WHERE a.kontingen_id = k.id) as jumlah_atlet 
            FROM kontingen k 
            ORDER BY k.nama_kontingen ASC
        ");
        $daftar_kontingen =$stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {}

// 2A. DOWNLOAD DATA KONTINGEN (HANYA NAMA KONTINGEN & PIN AKSES)
if (isset($_GET['download']) && $_GET['download'] === 'kontingen_pin') {
    $filename = 'nama_kontingen_dan_pin_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');

    // BOM UTF-8 agar karakter Indonesia terbaca baik saat dibuka di Excel
    fwrite($output, "\xEF\xBB\xBF");

    // Gunakan titik koma agar pemisahan kolom lebih nyaman pada Excel regional Indonesia
    fputcsv($output, ['NAMA KONTINGEN', 'PIN AKSES'], ';');

    $csvSafe = static function ($value): string {
        $value = (string)$value;
        // Cegah formula injection saat CSV dibuka di Excel/LibreOffice.
        if ($value !== '' && preg_match('/^[=+\-@]/u', $value)) {
            return "'" . $value;
        }
        return $value;
    };

    foreach ($daftar_kontingen as $kontingen) {
        fputcsv($output, [
            $csvSafe($kontingen['nama_kontingen'] ?? ''),
            $csvSafe($kontingen['pin_akses'] ?? '')
        ], ';');
    }

    fclose($output);
    exit;
}


// 2B. DOWNLOAD WAZA / KOMPOSISI WAZA EMBU (CSV EXCEL)
// READ ONLY: hanya membaca data pendaftaran pemetaan_by_name.
if (isset($_GET['download']) && $_GET['download'] === 'waza_embu') {
    try {
        // Kompatibel dengan schema lama/baru: kelas_id dan nama_komposisi
        // pernah ditambahkan pada versi berbeda.
        $colsWazaV74 = [];
        $stColsWazaV74 = $pdo->query("SHOW COLUMNS FROM pemetaan_by_name");
        foreach (($stColsWazaV74 ? $stColsWazaV74->fetchAll(PDO::FETCH_ASSOC) : []) as $cV74) {
            $colsWazaV74[strtolower((string)($cV74['Field'] ?? ''))] = true;
        }

        $hasKelasIdWazaV74 = isset($colsWazaV74['kelas_id']);
        $hasKomposisiWazaV74 = isset($colsWazaV74['nama_komposisi']);

        $selectKelasWazaV74 = $hasKelasIdWazaV74
            ? "COALESCE(NULLIF(TRIM(mk.nama_kategori),''), p.kategori_tanding) AS kelas_embu"
            : "p.kategori_tanding AS kelas_embu";

        $selectKomposisiWazaV74 = $hasKomposisiWazaV74
            ? "COALESCE(NULLIF(TRIM(p.nama_komposisi),''), '-') AS nama_komposisi"
            : "'-' AS nama_komposisi";

        $joinKelasWazaV74 = $hasKelasIdWazaV74
            ? "LEFT JOIN master_kelas mk ON mk.id = p.kelas_id"
            : "";

        $whereEmbuWazaV74 = $hasKelasIdWazaV74
            ? "(LOWER(TRIM(COALESCE(mk.jenis_lomba,''))) = 'embu' OR UPPER(TRIM(p.kategori_tanding)) LIKE 'EMBU%')"
            : "UPPER(TRIM(p.kategori_tanding)) LIKE 'EMBU%'";

        $sqlWazaV74 = "
            SELECT
                p.id AS mapping_id,
                p.kontingen_id,
                p.atlet_id,
                p.kategori_tanding,
                {$selectKelasWazaV74},
                {$selectKomposisiWazaV74},
                COALESCE(k.nama_kontingen,'-') AS nama_kontingen,
                COALESCE(a.nama_lengkap, CONCAT('ATLET ID ', p.atlet_id)) AS nama_atlet,
                COALESCE(p.waza_1,'') AS waza_1,
                COALESCE(p.waza_2,'') AS waza_2,
                COALESCE(p.waza_3,'') AS waza_3,
                COALESCE(p.waza_4,'') AS waza_4,
                COALESCE(p.waza_5,'') AS waza_5,
                COALESCE(p.waza_6,'') AS waza_6
            FROM pemetaan_by_name p
            LEFT JOIN kontingen k ON k.id = p.kontingen_id
            LEFT JOIN atlet a ON a.id = p.atlet_id
            {$joinKelasWazaV74}
            WHERE {$whereEmbuWazaV74}
            ORDER BY
                k.nama_kontingen ASC,
                kelas_embu ASC,
                nama_komposisi ASC,
                p.id ASC
        ";

        $stWazaV74 = $pdo->query($sqlWazaV74);
        $rawWazaV74 = $stWazaV74 ? ($stWazaV74->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        // Satu komposisi/regu = satu baris.
        // Atlet pasangan/beregu digabung agar tidak terjadi duplikasi Waza.
        $groupedWazaV74 = [];
        foreach ($rawWazaV74 as $rowWazaV74) {
            $wazasV74 = [];
            for ($iWazaV74 = 1; $iWazaV74 <= 6; $iWazaV74++) {
                $wazasV74[$iWazaV74] = trim((string)($rowWazaV74['waza_'.$iWazaV74] ?? ''));
            }

            $komposisiV74 = trim((string)($rowWazaV74['nama_komposisi'] ?? '-'));

            // Pada schema lama yang belum punya nama_komposisi, kelompokkan
            // berdasarkan kontingen + kelas + paket Waza yang sama.
            $keyPartsV74 = [
                (int)($rowWazaV74['kontingen_id'] ?? 0),
                mb_strtolower(trim((string)($rowWazaV74['kelas_embu'] ?? '')), 'UTF-8'),
                $hasKomposisiWazaV74
                    ? mb_strtolower($komposisiV74, 'UTF-8')
                    : hash('sha256', implode("\x1F", $wazasV74)),
            ];
            $keyWazaV74 = implode('|', $keyPartsV74);

            if (!isset($groupedWazaV74[$keyWazaV74])) {
                $groupedWazaV74[$keyWazaV74] = [
                    'nama_kontingen' => trim((string)($rowWazaV74['nama_kontingen'] ?? '-')),
                    'kelas_embu' => trim((string)($rowWazaV74['kelas_embu'] ?? $rowWazaV74['kategori_tanding'] ?? '-')),
                    'nama_komposisi' => $komposisiV74 !== '' ? $komposisiV74 : '-',
                    'peserta' => [],
                    'waza' => $wazasV74,
                ];
            }

            $namaAtletV74 = trim((string)($rowWazaV74['nama_atlet'] ?? ''));
            if ($namaAtletV74 !== '' && !in_array($namaAtletV74, $groupedWazaV74[$keyWazaV74]['peserta'], true)) {
                $groupedWazaV74[$keyWazaV74]['peserta'][] = $namaAtletV74;
            }
        }

        $filenameWazaV74 = 'data_waza_embu_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filenameWazaV74 . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $outputWazaV74 = fopen('php://output', 'w');
        fwrite($outputWazaV74, "\xEF\xBB\xBF");

        $csvSafeWazaV74 = static function ($value): string {
            $value = trim((string)$value);
            if ($value !== '' && preg_match('/^[=+\-@]/u', $value)) {
                return "'" . $value;
            }
            return $value;
        };

        fputcsv($outputWazaV74, [
            'NO',
            'NAMA KONTINGEN',
            'KELAS PERTANDINGAN EMBU',
            'KOMPOSISI / REGU',
            'PESERTA',
            'WAZA 1',
            'WAZA 2',
            'WAZA 3',
            'WAZA 4',
            'WAZA 5',
            'WAZA 6'
        ], ';');

        $noWazaV74 = 1;
        foreach ($groupedWazaV74 as $itemWazaV74) {
            $pesertaWazaV74 = implode(' | ', $itemWazaV74['peserta'] ?? []);
            $wazaListV74 = $itemWazaV74['waza'] ?? [];

            fputcsv($outputWazaV74, [
                $noWazaV74++,
                $csvSafeWazaV74($itemWazaV74['nama_kontingen'] ?? '-'),
                $csvSafeWazaV74($itemWazaV74['kelas_embu'] ?? '-'),
                $csvSafeWazaV74($itemWazaV74['nama_komposisi'] ?? '-'),
                $csvSafeWazaV74($pesertaWazaV74),
                $csvSafeWazaV74($wazaListV74[1] ?? ''),
                $csvSafeWazaV74($wazaListV74[2] ?? ''),
                $csvSafeWazaV74($wazaListV74[3] ?? ''),
                $csvSafeWazaV74($wazaListV74[4] ?? ''),
                $csvSafeWazaV74($wazaListV74[5] ?? ''),
                $csvSafeWazaV74($wazaListV74[6] ?? '')
            ], ';');
        }

        fclose($outputWazaV74);
        exit;

    } catch (Throwable $e) {
        $_SESSION['notif_pesan'] = 'Download Waza Embu gagal: ' . $e->getMessage();
        $_SESSION['notif_tipe'] = 'gagal';
        header('Location: manajemen_kontingen.php');
        exit;
    }
}

$daftar_official = [];
try {
    if (isset($pdo) &&$pdo instanceof PDO) {
        $stmt_off =$pdo->query("
            SELECT o.*, k.nama_kontingen 
            FROM manajer_official o 
            LEFT JOIN kontingen k ON o.kontingen_id = k.id 
            ORDER BY k.nama_kontingen ASC
        ");
        $daftar_official =$stmt_off->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {}

// 3. AMBIL DATA IDENTITAS KEJUARAAN (UNTUK CETAK KARTU)
try {
    $stmt_lk =$pdo->query("SELECT file_path FROM pengaturan_logo WHERE logo_key = 'logo_kejuaraan' LIMIT 1");
    $logo_kejuaraan =$stmt_lk->fetchColumn() ?: 'assets/img/logo_default_kejuaraan.png';

    $stmt_lp =$pdo->query("SELECT file_path FROM pengaturan_logo WHERE logo_key = 'logo_penyelenggara' LIMIT 1");
    $logo_penyelenggara =$stmt_lp->fetchColumn() ?: 'assets/img/logo_default_penyelenggara.png';

    $stmt_nk =$pdo->query("SELECT setting_value FROM pengaturan_sistem WHERE setting_key = 'nama_kejuaraan' LIMIT 1");
    $nama_kejuaraan =$stmt_nk->fetchColumn() ?: "KEJUARAAN SHORINJI KEMPO";
} catch (Exception $e) {$logo_kejuaraan = 'assets/img/logo_default_kejuaraan.png';
    $logo_penyelenggara = 'assets/img/logo_default_penyelenggara.png';$nama_kejuaraan = "KEJUARAAN SHORINJI KEMPO";
}
// MASSKENSHI_V71_UNIFIED_IMPORT
$v71PendingImport = 0;
try {
    $t = $pdo->query("SHOW TABLES LIKE 'v71_import_row'");
    if ($t && $t->fetchColumn()) {
        $v71PendingImport = (int)$pdo->query("SELECT COUNT(*) FROM v71_import_row WHERE import_status <> 'IMPORTED'")->fetchColumn();
    }
} catch (Throwable $e) { $v71PendingImport = 0; }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Kontingen & Atlet - Panitia Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Pustaka QRious untuk QR Code -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrious/4.0.2/qrious.min.js"></script>
    
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        adminbg: '#0f172a', cardbg: '#1e293b', inputbg: '#0f172a',
                        bordergray: '#334155', kempo_red: '#b91c1c', kempo_red_hover: '#991b1b'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-adminbg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">

    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-adminbg border border-bordergray">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
            </button>
            <span class="font-bold text-white text-sm tracking-wide">KONTINGEN & ATLET</span>
        </div>
        <div class="bg-red-950/40 text-red-400 border border-red-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full">PANITIA</div>
    </header>

    <div id="toast-container" class="fixed bottom-6 right-6 z-50 flex flex-col gap-2 pointer-events-none"></div>

    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static">
        <?php include 'sidebar.php'; ?>
    </div>

    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm transition-opacity"></div>

    <main class="flex-1 p-4 sm:p-6 md:p-8 overflow-y-auto space-y-6 md:space-y-8 w-full max-w-full">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center border-b border-bordergray pb-6 gap-4">
            <div>
                <h1 class="text-xl sm:text-2xl font-black text-white tracking-wide">MANAJEMEN DATA KONTINGEN & ATLET</h1>
                <p class="text-gray-400 text-xs mt-1">Kelola pendaftaran dojo, atur PIN akses, unggah logo, & ID Card Official.</p>
            </div>

            <div class="flex flex-wrap gap-2 sm:gap-3 w-full lg:w-auto">
                <a href="?download=kontingen_pin" class="flex-1 sm:flex-none bg-amber-700 hover:bg-amber-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-amber-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer">
                    <span>DOWNLOAD NAMA & PIN</span>
                </a>
                <a href="?download=waza_embu" class="flex-1 sm:flex-none bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-emerald-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer" title="Download data peserta dan komposisi Waza seluruh kelas Embu">
                    <span>🥋 DOWNLOAD WAZA EMBU</span>
                </a>
                <button id="btnManajerOfficial" class="flex-1 sm:flex-none bg-sky-700 hover:bg-sky-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-sky-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14H5.236a2 2 0 01-1.789-1.053l-2-4a2 2 0 01.033-1.97A2.004 2.004 0 013.236 6h1.528A4.98 4.98 0 019 4a5.002 5.002 0 014.992 4.675M19 12h-4.5M19 16h-4.5M19 8h-4.5M3 8v10a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2z"/></svg>
                    <span>DATA OFFICIAL</span>
                </button>
                <a href="import_data_pertandingan.php" class="flex-1 sm:flex-none bg-violet-700 hover:bg-violet-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-violet-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer"><span>📥 IMPORT DATA PERTANDINGAN<?= $v71PendingImport > 0 ? " (".$v71PendingImport.")" : "" ?></span></a>\n                <a href="download_template_data_pertandingan.php?type=empty" class="flex-1 sm:flex-none bg-cyan-700 hover:bg-cyan-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-cyan-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer"><span>📄 TEMPLATE PERTANDINGAN</span></a>\n                <!-- MASSKENSHI_SAFE_IMPORT_ZIP_KONTINGEN_LOGO -->
                <?php if (is_file(__DIR__ . '/import_kontingen_logo_zip.php')): ?>
                <a href="import_kontingen_logo_zip.php" class="flex-1 sm:flex-none bg-teal-700 hover:bg-teal-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-teal-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer">
                    <span>📦 IMPORT ZIP KONTINGEN + LOGO</span>
                </a>
                <?php endif; ?>
                <button id="btnImportKontingen" class="flex-1 sm:flex-none bg-indigo-700 hover:bg-indigo-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-indigo-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer">
                    <span>IMPORT KONTINGEN</span>
                </button>
                <button id="btnImportAtlet" class="flex-1 sm:flex-none bg-green-700 hover:bg-green-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-green-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer">
                    <span>IMPORT ATLET</span>
                </button>
                <button id="btnHapusSemuaKontingen"
                        type="button"
                        class="w-full sm:w-auto bg-red-950 hover:bg-red-900 border border-red-700 text-red-200 text-xs font-black py-3 px-4 rounded-xl transition-colors shadow-lg shadow-red-950/40 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer">
                    <span>🗑️ HAPUS SEMUA KONTINGEN</span>
                </button>
                <button id="btnTambahKontingen" class="w-full sm:w-auto bg-kempo_red hover:bg-kempo_red_hover text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-red-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer">
                    <span>TAMBAH KONTINGEN</span>
                </button>
            </div>
        </div>

        <?php if (!$manajerOfficialReady): ?>
            <div class="p-4 rounded-xl text-xs sm:text-sm font-medium border bg-amber-900/30 border-amber-800 text-amber-300">
                Tabel <b>manajer_official</b> belum tersedia. Halaman ini tidak lagi membuat tabel otomatis saat dibuka. Jalankan installer/schema resmi satu kali sebelum menggunakan Data Official.
            </div>
        <?php endif; ?>

        <?php if(isset($_SESSION['notif_pesan'])): ?>
            <div class="p-4 rounded-xl text-xs sm:text-sm font-medium border <?= $_SESSION['notif_tipe'] == 'sukses' ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>">
                <?= htmlspecialchars($_SESSION['notif_pesan']); ?>
            </div>
            <?php unset($_SESSION['notif_pesan'],$_SESSION['notif_tipe']); ?>
        <?php endif; ?>

        <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl space-y-4">
            <h2 class="text-xs font-bold text-gray-400 uppercase tracking-widest border-b border-bordergray pb-3">DAFTAR KONTINGEN / DOJO TERDAFTAR</h2>
            <div class="overflow-x-auto w-full">
                <table class="w-full text-left border-collapse text-xs sm:text-sm whitespace-nowrap">
                    <thead>
                        <tr class="border-b border-bordergray text-gray-400 text-[10px] sm:text-xs uppercase tracking-wider">
                            <th class="py-3 px-3">NO</th>
                            <th class="py-3 px-3 text-center">LOGO</th>
                            <th class="py-3 px-3">NAMA KONTINGEN</th>
                            <th class="py-3 px-3">PIN AKSES</th>
                            <th class="py-3 px-3 text-center">JUMLAH ATLET</th>
                            <th class="py-3 px-3 text-center">AKSI & PENGELOLAAN</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-bordergray/50">
                        <?php if (count($daftar_kontingen) > 0): ?>
                            <?php $no = 1; foreach ($daftar_kontingen as$row): ?>
                            <tr class="hover:bg-inputbg/50 transition">
                                <td class="py-3 px-3 text-gray-500 font-bold"><?= $no++; ?></td>
                                <td class="py-3 px-3 text-center">
                                    <?php if (!empty($row['logo_kontingen']) && file_exists($row['logo_kontingen'])): ?>
                                        <img src="<?= htmlspecialchars($row['logo_kontingen']); ?>" class="w-9 h-9 sm:w-10 sm:h-10 object-cover rounded-xl mx-auto border border-bordergray bg-inputbg shadow">
                                    <?php else: ?>
                                        <span class="text-[10px] text-gray-500 italic">No Logo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-3 font-bold text-white uppercase"><?= htmlspecialchars(strtoupper($row['nama_kontingen'])); ?></td>
                                <td class="py-3 px-3 font-mono text-amber-400 font-semibold uppercase"><?= htmlspecialchars(strtoupper($row['pin_akses'])); ?></td>
                                <td class="py-3 px-3 text-center font-mono font-bold text-blue-400"><?= $row['jumlah_atlet']; ?> KENSHI</td>
                                <td class="py-3 px-3 text-center">
                                    <div class="inline-flex items-center gap-1.5 flex-wrap justify-center">
                                        <form class="form-upload-logo inline-block" enctype="multipart/form-data">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="kontingen_id" value="<?= (int)$row['id']; ?>">
                                            <input type="file" name="logo" id="file-logo-<?= $row['id']; ?>" accept="image/jpeg, image/png, image/webp" class="hidden" onchange="prosesUploadLogo(this)">
                                            <label for="file-logo-<?= $row['id']; ?>" class="bg-indigo-950/60 border border-indigo-900 hover:bg-indigo-900 text-indigo-300 text-[10px] font-bold py-1.5 px-2.5 rounded-lg cursor-pointer">LOGO</label>
                                        </form>
                                        <form action="proses_impersonate.php" method="POST" class="inline-block" onsubmit="return confirm('Masuk ke PANEL kontingen ini sebagai Admin?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="kontingen_id" value="<?= (int)$row['id']; ?>">
                                            <button type="submit" class="bg-emerald-950/60 border border-emerald-900 hover:bg-emerald-900 text-emerald-300 text-[10px] font-bold py-1.5 px-2.5 rounded-lg">PANEL</button>
                                        </form>
                                        <button type="button" class="btn-edit-kontingen bg-blue-950/60 border border-blue-900 hover:bg-blue-900 text-blue-300 text-[10px] font-bold py-1.5 px-2.5 rounded-lg cursor-pointer" data-id="<?= $row['id']; ?>" data-nama="<?= htmlspecialchars($row['nama_kontingen'], ENT_QUOTES); ?>" data-pin="<?= htmlspecialchars($row['pin_akses'], ENT_QUOTES); ?>">EDIT</button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="py-6 text-center text-gray-500 italic">BELUM ADA DATA KONTINGEN YANG TERDAFTAR.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- V72: MODAL HAPUS SEMUA KONTINGEN -->
    <div id="modalHapusSemuaKontingen"
         class="fixed inset-0 bg-black/85 backdrop-blur-sm z-[80] flex items-center justify-center p-4 hidden">
        <div class="bg-slate-950 border border-red-800 rounded-2xl w-full max-w-2xl shadow-2xl overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-red-900/60 bg-red-950/20">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <div class="text-red-400 text-[10px] font-black tracking-[0.22em] uppercase mb-2">⚠ ZONA BERBAHAYA</div>
                        <h3 class="text-xl sm:text-2xl font-black text-white uppercase">Hapus Semua Kontingen</h3>
                        <p class="text-slate-400 text-xs mt-2">Gunakan sebelum import ulang data kontingen terbaru.</p>
                    </div>
                    <button type="button" class="btnTutupHapusSemuaKontingen text-slate-400 hover:text-white text-2xl font-bold">&times;</button>
                </div>
            </div>

            <form method="POST" action="manajemen_kontingen.php" class="p-5 sm:p-6 space-y-5">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="hapus_semua_kontingen_v72">

                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-xl border border-red-900/60 bg-red-950/20 p-4">
                        <div class="text-[10px] uppercase tracking-widest text-red-400 font-bold">Kontingen</div>
                        <div class="text-3xl font-black text-white mt-1"><?= (int)count($daftar_kontingen) ?></div>
                    </div>
                    <div class="rounded-xl border border-amber-900/60 bg-amber-950/20 p-4">
                        <div class="text-[10px] uppercase tracking-widest text-amber-400 font-bold">Total Atlet</div>
                        <div class="text-3xl font-black text-white mt-1"><?= (int)array_sum(array_map(static fn($r)=>(int)($r['jumlah_atlet'] ?? 0), $daftar_kontingen)) ?></div>
                    </div>
                </div>

                <div class="rounded-xl border border-red-900/60 bg-red-950/20 p-4 text-xs text-slate-300 leading-relaxed">
                    <div class="font-black text-red-300 mb-2">DATA YANG AKAN DIHAPUS:</div>
                    <ul class="list-disc pl-5 space-y-1">
                        <li>Seluruh kontingen dan PIN akses.</li>
                        <li>Seluruh atlet milik kontingen.</li>
                        <li>By Number, By Name, pendaftaran atlet, dan status finalisasi.</li>
                        <li>Manager/official terkait kontingen.</li>
                        <li>Logo kontingen dan foto official di server.</li>
                        <li>Data lain yang langsung memakai kontingen_id atau atlet_id.</li>
                    </ul>
                </div>

                <div class="rounded-xl border border-emerald-900/50 bg-emerald-950/20 p-4 text-xs text-slate-300">
                    <b class="text-emerald-300">TETAP DIPERTAHANKAN:</b>
                    master kelas, pengaturan pertandingan, daftar wasit, court,
                    pengaturan sistem, logo kejuaraan, dan logo penyelenggara.
                </div>

                <div class="rounded-xl border border-amber-900/50 bg-amber-950/20 p-4 text-xs text-amber-300">
                    Jika drawing/jadwal sudah pernah dibuat dari peserta lama, generate ulang setelah import data terbaru.
                </div>

                <div>
                    <label class="block text-xs font-black text-slate-300 mb-2">
                        Ketik <span class="text-red-400">HAPUS SEMUA KONTINGEN</span>:
                    </label>
                    <input type="text"
                           id="konfirmasiHapusSemuaKontingen"
                           name="konfirmasi_hapus_semua"
                           autocomplete="off"
                           class="w-full bg-black border border-red-900 rounded-xl px-4 py-3 text-sm text-white font-bold"
                           placeholder="HAPUS SEMUA KONTINGEN">
                </div>

                <div class="flex flex-col sm:flex-row justify-end gap-3">
                    <button type="button"
                            class="btnTutupHapusSemuaKontingen px-5 py-3 rounded-xl border border-slate-700 bg-slate-900 text-slate-300 text-xs font-black uppercase">
                        Batal
                    </button>
                    <button type="submit"
                            id="submitHapusSemuaKontingen"
                            disabled
                            class="px-5 py-3 rounded-xl bg-red-700 text-white text-xs font-black uppercase disabled:opacity-30 disabled:cursor-not-allowed hover:bg-red-600">
                        🗑️ Hapus Permanen Semua Kontingen
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL OFFICIAL & CETAK ID CARD -->
    <div id="modalOfficial" class="fixed inset-0 bg-black/85 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-cardbg border border-bordergray rounded-2xl w-full max-w-5xl h-[85vh] flex flex-col shadow-2xl">
            <div class="flex justify-between items-center border-b border-bordergray p-5 sm:p-6">
                <h3 class="text-sm sm:text-base font-extrabold text-white uppercase">DATA MANAJER & OFFICIAL KONTINGEN</h3>
                <div class="flex gap-3">
                    <button onclick="cetakSemuaIDCard()" class="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold py-2 px-4 rounded-lg shadow uppercase cursor-pointer">
                        🖨️ Download / Cetak Kartu
                    </button>
                    <button class="btnTutupModalOfficial text-gray-400 hover:text-white font-bold text-xl cursor-pointer">&times;</button>
                </div>
            </div>
            
            <div class="flex-1 overflow-y-auto p-5 sm:p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6" id="daftarIdCardContainer">
                    <?php if (count($daftar_official) > 0): ?>
                        <?php foreach ($daftar_official as$off): 
                            $barcode_val = !empty($off['kode_barcode']) ? $off['kode_barcode'] : 'OFF-'.$off['id'];
                            $foto_profil = !empty($off['foto_profil']) ? htmlspecialchars($off['foto_profil']) : 'https://ui-avatars.com/api/?name='.urlencode($off['nama']).'&background=random';
                        ?>
                        <div class="bg-adminbg border border-bordergray rounded-xl p-5 flex flex-col items-center text-center relative official-card-data" 
                             data-nama="<?= htmlspecialchars($off['nama']) ?>" 
                             data-kontingen="<?= htmlspecialchars($off['nama_kontingen'] ?? 'Tidak Diketahui') ?>" 
                             data-jabatan="<?= htmlspecialchars($off['jabatan'] ?? 'Official') ?>" 
                             data-foto="<?= $foto_profil ?>">
                             
                            <img src="<?= $foto_profil ?>" class="w-24 h-28 object-cover rounded-lg border-2 border-bordergray mb-3 bg-gray-800">
                            <h4 class="text-white font-bold text-base uppercase mb-1"><?= htmlspecialchars($off['nama']) ?></h4>
                            <p class="text-kempo_red text-xs font-black uppercase tracking-widest mb-1"><?= htmlspecialchars($off['jabatan'] ?? 'Official') ?></p>
                            <p class="text-gray-400 text-[10px] font-bold uppercase tracking-wider"><?= htmlspecialchars($off['nama_kontingen'] ?? 'Tidak Diketahui') ?></p>
                            
                            <div class="mt-4 bg-white p-2 rounded flex justify-center">
                                <canvas class="qrcode-canvas" data-val="<?= $barcode_val ?>"></canvas>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="col-span-full py-10 text-center text-gray-500 italic text-sm">Belum ada data official.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL FORM TAMBAH / EDIT KONTINGEN -->
    <div id="modalKontingen" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-cardbg border border-bordergray rounded-2xl w-full max-w-lg p-5 shadow-2xl">
            <div class="flex justify-between items-center border-b border-bordergray pb-4 mb-4">
                <h3 id="modalTitle" class="text-sm font-extrabold text-white uppercase">TAMBAH KONTINGEN BARU</h3>
                <button class="btnTutupModal text-gray-400 hover:text-white font-bold text-xl cursor-pointer">&times;</button>
            </div>
            <form action="proses_manajemen_kontingen.php" method="POST" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="action" id="formAction" value="tambah">
                <input type="hidden" name="id" id="kontingenId">
                <div>
                    <label class="block text-xs font-bold text-gray-400 mb-2">NAMA KONTINGEN</label>
                    <input type="text" name="nama_kontingen" id="namaKontingen" required oninput="this.value = this.value.toUpperCase()" class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white uppercase">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-400 mb-2">PIN AKSES</label>
                    <input type="text" name="pin_akses" id="pinAkses" required oninput="this.value = this.value.toUpperCase()" class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white uppercase font-mono">
                </div>
                <div class="flex justify-end gap-3 pt-4 border-t border-bordergray">
                    <button type="button" class="btnTutupModal bg-cardbg border border-bordergray text-gray-300 px-5 py-3 rounded-xl font-bold">BATAL</button>
                    <button type="submit" class="bg-kempo_red text-white px-6 py-3 rounded-xl font-bold">SIMPAN</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- MODAL IMPORT CSV KONTINGEN -->
    <div id="modalImport" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-cardbg border border-bordergray rounded-2xl w-full max-w-lg p-5 sm:p-6 shadow-2xl space-y-6">
            <div class="flex justify-between items-center border-b border-bordergray pb-4">
                <h3 class="text-sm font-extrabold text-white uppercase">IMPORT KONTINGEN MASAL</h3>
                <button class="btnTutupModalImport text-gray-400 hover:text-white font-bold text-xl cursor-pointer">&times;</button>
            </div>
            <a href="download_template_csv.php" class="block w-full text-center bg-inputbg border border-bordergray text-white text-xs font-bold py-3 px-5 rounded-xl uppercase">📥 DOWNLOAD TEMPLATE CSV KONTINGEN</a>
            <form action="proses_manajemen_kontingen.php" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="action" value="import_csv">
                <div>
                    <label class="block text-xs font-bold text-gray-400 mb-2">PILIH FILE CSV</label>
                    <input type="file" name="file_csv" accept=".csv" required class="w-full text-xs text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-gray-800 file:text-white cursor-pointer">
                </div>
                <button type="submit" class="w-full bg-indigo-700 text-white text-xs font-extrabold py-3 px-6 rounded-xl uppercase">MULAI IMPORT</button>
            </form>
        </div>
    </div>

    <!-- MODAL IMPORT CSV ATLET -->
    <div id="modalImportAtlet" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-cardbg border border-bordergray rounded-2xl w-full max-w-lg p-5 sm:p-6 shadow-2xl space-y-6">
            <div class="flex justify-between items-center border-b border-bordergray pb-4">
                <h3 class="text-sm font-extrabold text-white uppercase">IMPORT DATA ATLET MASAL</h3>
                <button class="btnTutupModalImportAtlet text-gray-400 hover:text-white font-bold text-xl cursor-pointer">&times;</button>
            </div>
            <a href="download_template_atlet_csv.php" class="block w-full text-center bg-inputbg border border-bordergray text-white text-xs font-bold py-3 px-5 rounded-xl uppercase">📥 DOWNLOAD TEMPLATE CSV ATLET</a>
            <form action="proses_import_atlet.php" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                <div>
                    <label class="block text-xs font-bold text-gray-400 mb-2">PILIH FILE CSV ATLET</label>
                    <input type="file" name="file_csv" accept=".csv" required class="w-full text-xs text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-gray-800 file:text-white cursor-pointer">
                </div>
                <button type="submit" class="w-full bg-green-700 text-white text-xs font-extrabold py-3 px-6 rounded-xl uppercase">UNGGAH & PROSES</button>
            </form>
        </div>
    </div>

    <!-- SCRIPT INTERAKTIF & AJAX -->
    <script>
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = `pointer-events-auto flex items-center gap-3 px-4 py-3 rounded-xl shadow-2xl text-xs font-bold text-white transition-all transform translate-y-2 opacity-0 ${type === 'success' ? 'bg-emerald-600' : 'bg-red-600'}`;
            const icon = document.createElement('span');
            icon.textContent = type === 'success' ? '🚀' : '⚠️';
            const text = document.createElement('span');
            text.textContent = String(message ?? '');
            toast.append(icon, text);
            container.appendChild(toast);
            setTimeout(() => toast.classList.remove('translate-y-2', 'opacity-0'), 10);
            setTimeout(() => { toast.classList.add('translate-y-2', 'opacity-0'); setTimeout(() => toast.remove(), 300); }, 3500);
        }

        // FUNGSI UNTUK MENGUNGGAH LOGO SECARA AJAX
        function prosesUploadLogo(inputElement) {
            if (!inputElement.files || inputElement.files.length === 0) return;
            const formData = new FormData(inputElement.closest('form'));
            showToast('Mengunggah logo kontingen...', 'success');
            fetch('proses_upload_logo.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else { showToast(data.message, 'error'); }
            }).catch(err => showToast('Kesalahan jaringan.', 'error'));
        }

        function escapeHtml(value) {
            return String(value ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
        }

        // FUNGSI CETAK KARTU DENGAN QR & IDENTITAS DINAMIS
        function cetakSemuaIDCard() {
            const cards = document.querySelectorAll('.official-card-data');
            if(cards.length === 0) {
                showToast('Tiada data official untuk dicetak.', 'error');
                return;
            }

            const namaKejuaraan = <?= json_encode(str_replace(["\r", "\n"], " ", $nama_kejuaraan)) ?>; 
            const urlLogoKiri   = <?= json_encode($logo_penyelenggara) ?>; 
            const urlLogoKanan  = <?= json_encode($logo_kejuaraan) ?>;

            let printContent = `
                <html>
                <head>
                    <title>Cetak ID Card Official</title>
                    <style>
                        * { box-sizing: border-box; }
                        body { font-family: 'Arial', sans-serif; margin: 0; padding: 0; background: #fff; }
                        .print-page {
                            width: 297mm; height: 210mm;
                            padding: 5mm;
                            display: grid;
                            grid-template-columns: repeat(3, 65mm);
                            grid-template-rows: repeat(2, 96mm);
                            column-gap: 10mm;
                            row-gap: 8mm;
                            justify-content: center;
                            align-content: center;
                            page-break-after: always;
                            break-after: page;
                            overflow: hidden;
                        }
                        .print-page:last-child { page-break-after: auto; break-after: auto; }
                        .id-card { 
                            width: 65mm; height: 96mm; border: 0.5mm solid #111; border-radius: 3mm; 
                            padding: 4mm 4mm 3mm; box-sizing: border-box; text-align: center; 
                            page-break-inside: avoid; break-inside: avoid; position: relative; background-color: #fff;
                            overflow: hidden;
                        }
                        .card-header-wrapper { 
                            display: flex; justify-content: space-between; align-items: center; 
                            border-bottom: 0.6mm solid #b91c1c; padding-bottom: 2mm; margin-bottom: 3mm; 
                        }
                        .header-logo { width: 10mm; height: 10mm; object-fit: contain; }
                        .header-text-container { flex-grow: 1; padding: 0 1.5mm; display: flex; flex-direction: column; justify-content: center; }
                        .championship-name { font-size: 7pt; font-weight: 900; color: #111; text-transform: uppercase; line-height: 1.15; }
                        .header-title { font-size: 12pt; font-weight: 900; color: #b91c1c; text-transform: uppercase; margin-top: 1mm; }
                        .photo { width: 27mm; height: 31mm; object-fit: cover; border: 0.8mm solid #1e293b; margin-bottom: 1.5mm; border-radius: 1.5mm; }
                        .name { font-size: 11pt; font-weight: 900; text-transform: uppercase; margin: 1mm 0 0.8mm; color: #111; line-height: 1.05; }
                        .role { font-size: 9pt; font-weight: bold; color: #b91c1c; text-transform: uppercase; margin: 0; }
                        .contingent { font-size: 7.5pt; font-weight: bold; margin: 1mm 0; text-transform: uppercase; color: #444; line-height: 1.05; }
                        .barcode { width: 100%; display: flex; justify-content: center; margin-top: 1mm; }
                        .barcode img { width: 20mm; height: 20mm; }
                        @page { size: A4 landscape; margin: 0; }
                        @media print { 
                            html, body { width: 297mm; margin: 0; padding: 0; }
                            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                            .print-page { width: 297mm; height: 210mm; }
                            .id-card { width: 65mm; height: 96mm; }
                        }
                    </style>
                </head>
                <body>
            `;

            cards.forEach((card, index) => {
                if (index % 6 === 0) {
                    printContent += `<div class="print-page">`;
                }

                const nama = escapeHtml(card.getAttribute('data-nama'));
                const jabatan = escapeHtml(card.getAttribute('data-jabatan'));
                const kontingen = escapeHtml(card.getAttribute('data-kontingen'));
                const foto = escapeHtml(card.getAttribute('data-foto'));
                
                const canvas = card.querySelector('.qrcode-canvas');
                const qrImage = canvas ? canvas.toDataURL("image/png") : "";

                printContent += `
                    <div class="id-card">
                        <div class="card-header-wrapper">
                            <img src="${urlLogoKiri}" class="header-logo">
                            <div class="header-text-container">
                                <div class="championship-name">${namaKejuaraan}</div>
                                <div class="header-title">OFFICIAL ID</div>
                            </div>
                            <img src="${urlLogoKanan}" class="header-logo">
                        </div>
                        <img src="${foto}" class="photo">
                        <div class="name">${nama}</div>
                        <div class="role">${jabatan}</div>
                        <div class="contingent">${kontingen}</div>
                        <div class="barcode"><img src="${qrImage}"></div>
                    </div>
                `;

                if ((index + 1) % 6 === 0 || index === cards.length - 1) {
                    printContent += `</div>`;
                }
            });

            printContent += `<script>window.onload = function(){ setTimeout(()=>{window.print();}, 500); }<\/script></body></html>`;
            const printWindow = window.open('', '_blank');
            printWindow.document.write(printContent);
            printWindow.document.close();
        }

        document.addEventListener('DOMContentLoaded', function() {
            // V72 — Modal Hapus Semua Kontingen
            const modalHapusSemua = document.getElementById('modalHapusSemuaKontingen');
            const btnHapusSemua = document.getElementById('btnHapusSemuaKontingen');
            const inputKonfirmasiHapusSemua = document.getElementById('konfirmasiHapusSemuaKontingen');
            const submitHapusSemua = document.getElementById('submitHapusSemuaKontingen');

            const closeHapusSemua = () => {
                if (modalHapusSemua) modalHapusSemua.classList.add('hidden');
                if (inputKonfirmasiHapusSemua) inputKonfirmasiHapusSemua.value = '';
                if (submitHapusSemua) submitHapusSemua.disabled = true;
            };

            btnHapusSemua?.addEventListener('click', () => {
                modalHapusSemua?.classList.remove('hidden');
                setTimeout(() => inputKonfirmasiHapusSemua?.focus(), 100);
            });

            document.querySelectorAll('.btnTutupHapusSemuaKontingen').forEach(btn => {
                btn.addEventListener('click', closeHapusSemua);
            });

            inputKonfirmasiHapusSemua?.addEventListener('input', () => {
                if (submitHapusSemua) {
                    submitHapusSemua.disabled =
                        inputKonfirmasiHapusSemua.value.trim() !== 'HAPUS SEMUA KONTINGEN';
                }
            });

            modalHapusSemua?.addEventListener('click', (e) => {
                if (e.target === modalHapusSemua) closeHapusSemua();
            });

            // Logika Pembuka Modal Official & Inisiasi QR Code
            const modalOfficial = document.getElementById('modalOfficial');
            const btnManajerOfficial = document.getElementById('btnManajerOfficial');
            
            if(btnManajerOfficial) {
                btnManajerOfficial.addEventListener('click', () => {
                    modalOfficial.classList.remove('hidden');
                    document.querySelectorAll('.qrcode-canvas').forEach(canvas => {
                        const val = canvas.getAttribute('data-val');
                        if(val && !canvas.hasAttribute('data-rendered')) {
                            new QRious({
                                element: canvas,
                                value: val,
                                size: 85,
                                level: 'M'
                            });
                            canvas.setAttribute('data-rendered', 'true');
                        }
                    });
                });
            }
            
            document.querySelectorAll('.btnTutupModalOfficial').forEach(btn => {
                btn.addEventListener('click', () => modalOfficial.classList.add('hidden'));
            });

            // Logika Modal Kontingen (Manual Tambah/Edit)
            const modalManual = document.getElementById('modalKontingen');
            document.getElementById('btnTambahKontingen').addEventListener('click', () => {
                document.getElementById('modalTitle').innerText = "TAMBAH KONTINGEN BARU";
                document.getElementById('formAction').value = "tambah";
                document.getElementById('kontingenId').value = "";
                document.getElementById('namaKontingen').value = "";
                document.getElementById('pinAkses').value = "KMP" + Math.floor(1000 + Math.random() * 9000);
                modalManual.classList.remove('hidden');
            });

            document.querySelectorAll('.btn-edit-kontingen').forEach(btn => {
                btn.addEventListener('click', function() {
                    document.getElementById('modalTitle').innerText = "EDIT KONTINGEN";
                    document.getElementById('formAction').value = "edit";
                    document.getElementById('kontingenId').value = this.getAttribute('data-id');
                    document.getElementById('namaKontingen').value = this.getAttribute('data-nama');
                    document.getElementById('pinAkses').value = this.getAttribute('data-pin');
                    modalManual.classList.remove('hidden');
                });
            });

            document.querySelectorAll('.btnTutupModal').forEach(btn => btn.addEventListener('click', () => modalManual.classList.add('hidden')));

            // Logika Modal Import Kontingen
            const modalImport = document.getElementById('modalImport');
            document.getElementById('btnImportKontingen').addEventListener('click', () => modalImport.classList.remove('hidden'));
            document.querySelectorAll('.btnTutupModalImport').forEach(btn => btn.addEventListener('click', () => modalImport.classList.add('hidden')));

            // Logika Modal Import Atlet
            const modalImportAtlet = document.getElementById('modalImportAtlet');
            document.getElementById('btnImportAtlet').addEventListener('click', () => modalImportAtlet.classList.remove('hidden'));
            document.querySelectorAll('.btnTutupModalImportAtlet').forEach(btn => btn.addEventListener('click', () => modalImportAtlet.classList.add('hidden')));

            // Logika Mobile Drawer Sidebar
            const menuBtn = document.getElementById('mobile-menu-btn');
            const sidebarContainer = document.getElementById('sidebar-container');
            const backdrop = document.getElementById('sidebar-backdrop');
            function toggleSidebar() {
                sidebarContainer.classList.toggle('-translate-x-full');
                backdrop.classList.toggle('hidden');
            }
            if(menuBtn) menuBtn.addEventListener('click', toggleSidebar);
            if(backdrop) backdrop.addEventListener('click', toggleSidebar);
        });
    </script>
</body>
</html>