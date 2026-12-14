<?php
/**
 * MASSKENSHI V73 - FULL ELIGIBILITY ENFORCEMENT INSTALLER
 * Run: PATCH_V73_ELIGIBILITY_FULL.php?run=V73
 */
header('Content-Type: text/plain; charset=UTF-8');
if (session_status() === PHP_SESSION_NONE) @session_start();

if (($_GET['run'] ?? '') !== 'V73') {
    echo "MassKenshi V73 - Full Eligibility Enforcement\n";
    echo "Tambahkan ?run=V73 untuk memasang patch.\n";
    exit;
}

require_once __DIR__ . '/config.php';
if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(503);
    exit("[GAGAL] Koneksi PDO MassKenshi tidak tersedia.\n");
}

function v73_table_exists(PDO $pdo, string $table): bool {
    $st=$pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");
    $st->execute([$table]);
    return (int)$st->fetchColumn() === 1;
}
function v73_column_exists(PDO $pdo, string $table, string $column): bool {
    $st=$pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?");
    $st->execute([$table,$column]);
    return (int)$st->fetchColumn() === 1;
}
function v73_index_exists(PDO $pdo, string $table, string $index): bool {
    $st=$pdo->prepare("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?");
    $st->execute([$table,$index]);
    return (int)$st->fetchColumn() > 0;
}
function v73_add_column(PDO $pdo, string $table, string $column, string $ddl): void {
    if (!v73_column_exists($pdo,$table,$column)) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$ddl}");
        echo "[OK] Kolom {$table}.{$column} ditambahkan.\n";
    }
}
function v73_install_file(string $payload, string $target, string $stamp): void {
    $src=__DIR__.'/'.$payload;
    $dst=__DIR__.'/'.$target;
    if (!is_file($src)) throw new RuntimeException("Payload {$payload} tidak ditemukan.");
    if (is_file($dst)) {
        $bak=$dst.'.bak_v73_'.$stamp;
        if (!copy($dst,$bak)) throw new RuntimeException("Gagal backup {$target}.");
        echo "[BACKUP] ".basename($bak)."\n";
    }
    $tmp=$dst.'.v73tmp';
    if (!copy($src,$tmp)) throw new RuntimeException("Gagal menyalin payload {$target}.");
    if (is_file($dst) && !unlink($dst)) { @unlink($tmp); throw new RuntimeException("Gagal mengganti {$target}."); }
    if (!rename($tmp,$dst)) throw new RuntimeException("Gagal mengaktifkan {$target}.");
    echo "[OK] {$target} diperbarui.\n";
}

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Global config - additive only.
    $pdo->exec("CREATE TABLE IF NOT EXISTS config_eligibility_kejuaraan (
        id INT NOT NULL PRIMARY KEY,
        enabled TINYINT(1) NOT NULL DEFAULT 0,
        mode_klasifikasi VARCHAR(20) NOT NULL DEFAULT 'USIA',
        tanggal_acuan_mode VARCHAR(30) NOT NULL DEFAULT 'TANGGAL_KEJUARAAN',
        tanggal_acuan_tetap DATE NULL,
        tanggal_kejuaraan DATE NULL,
        allow_age_up_default TINYINT(1) NOT NULL DEFAULT 0,
        allow_age_down_default TINYINT(1) NOT NULL DEFAULT 0,
        require_main_age_member_default TINYINT(1) NOT NULL DEFAULT 1,
        require_edu_verified_default TINYINT(1) NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    v73_add_column($pdo,'config_eligibility_kejuaraan','tanggal_kejuaraan','DATE NULL AFTER `tanggal_acuan_tetap`');
    v73_add_column($pdo,'config_eligibility_kejuaraan','require_edu_verified_default','TINYINT(1) NOT NULL DEFAULT 0 AFTER `require_main_age_member_default`');
    $pdo->exec("INSERT IGNORE INTO config_eligibility_kejuaraan (id,enabled,mode_klasifikasi,tanggal_acuan_mode) VALUES (1,0,'USIA','TANGGAL_KEJUARAAN')");

    // 2. Rule per class.
    $pdo->exec("CREATE TABLE IF NOT EXISTS kelas_eligibility_rule (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        kelas_id INT NOT NULL,
        enabled TINYINT(1) NOT NULL DEFAULT 0,
        mode_klasifikasi VARCHAR(20) NOT NULL DEFAULT 'INHERIT',
        usia_min INT NULL,
        usia_max INT NULL,
        kelas_sekolah_min INT NULL,
        kelas_sekolah_max INT NULL,
        jenjang_pendidikan_rule VARCHAR(30) NOT NULL DEFAULT 'ANY',
        require_edu_verified TINYINT(1) NULL DEFAULT NULL,
        allow_age_up TINYINT(1) NULL DEFAULT NULL,
        allow_age_down TINYINT(1) NULL DEFAULT NULL,
        require_main_age_member TINYINT(1) NULL DEFAULT NULL,
        gender_rule VARCHAR(20) NOT NULL DEFAULT 'ANY',
        tingkatan_min VARCHAR(50) NULL,
        tingkatan_max VARCHAR(50) NULL,
        status_rule VARCHAR(20) NOT NULL DEFAULT 'AKTIF',
        catatan VARCHAR(255) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_kelas_eligibility (kelas_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    v73_add_column($pdo,'kelas_eligibility_rule','jenjang_pendidikan_rule',"VARCHAR(30) NOT NULL DEFAULT 'ANY' AFTER `kelas_sekolah_max`");
    v73_add_column($pdo,'kelas_eligibility_rule','require_edu_verified','TINYINT(1) NULL DEFAULT NULL AFTER `jenjang_pendidikan_rule`');
    if (!v73_index_exists($pdo,'kelas_eligibility_rule','uq_kelas_eligibility')) {
        $dups=(int)$pdo->query("SELECT COUNT(*) FROM (SELECT kelas_id FROM kelas_eligibility_rule GROUP BY kelas_id HAVING COUNT(*)>1) x")->fetchColumn();
        if ($dups===0) {
            $pdo->exec("ALTER TABLE kelas_eligibility_rule ADD UNIQUE KEY uq_kelas_eligibility (kelas_id)");
            echo "[OK] Unique rule per kelas dipastikan.\n";
        } else {
            throw new RuntimeException('kelas_eligibility_rule memiliki duplikat kelas_id. Rapikan duplikat sebelum V73 dipasang.');
        }
    }

    // 3. Education profile - keep/edit existing records.
    $pdo->exec("CREATE TABLE IF NOT EXISTS atlet_education_profile (
        atlet_id INT NOT NULL PRIMARY KEY,
        jenjang_pendidikan VARCHAR(30) NULL,
        kelas_sekolah TINYINT NULL,
        nama_sekolah VARCHAR(150) NULL,
        nisn VARCHAR(30) NULL,
        status_verifikasi VARCHAR(30) NOT NULL DEFAULT 'BELUM_DIVERIFIKASI',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    v73_add_column($pdo,'atlet_education_profile','jenjang_pendidikan','VARCHAR(30) NULL');
    v73_add_column($pdo,'atlet_education_profile','kelas_sekolah','TINYINT NULL');
    v73_add_column($pdo,'atlet_education_profile','nama_sekolah','VARCHAR(150) NULL');
    v73_add_column($pdo,'atlet_education_profile','nisn','VARCHAR(30) NULL');
    v73_add_column($pdo,'atlet_education_profile','status_verifikasi',"VARCHAR(30) NOT NULL DEFAULT 'BELUM_DIVERIFIKASI'");

    // 4. Audit tables used by current pendaftaran_rules.php.
    $pdo->exec("CREATE TABLE IF NOT EXISTS eligibility_validation_log (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        atlet_id INT NOT NULL,
        kelas_id INT NOT NULL,
        pendaftaran_id BIGINT NULL,
        status_validasi VARCHAR(30) NOT NULL,
        usia_hasil INT NULL,
        kelas_sekolah_hasil INT NULL,
        detail_json LONGTEXT NULL,
        sumber_validasi VARCHAR(30) NOT NULL DEFAULT 'OTOMATIS',
        validated_at DATETIME NOT NULL,
        KEY idx_elig_atlet_kelas (atlet_id,kelas_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS eligibility_rule_snapshot (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        pendaftaran_id BIGINT NULL,
        atlet_id INT NOT NULL,
        kelas_id INT NOT NULL,
        config_json LONGTEXT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_elig_snap_atlet_kelas (atlet_id,kelas_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    echo "[OK] Struktur database Eligibility V73 siap.\n";

    // 5. Install PHP payloads.
    $stamp=date('Ymd_His');
    $files=[
        ['V73_PAYLOAD_eligibility_engine.php','eligibility_engine.php'],
        ['V73_PAYLOAD_pengaturan_eligibility.php','pengaturan_eligibility.php'],
        ['V73_PAYLOAD_proses_pengaturan_eligibility.php','proses_pengaturan_eligibility.php'],
        ['V73_PAYLOAD_database_atlet.php','database_atlet.php'],
        ['V73_PAYLOAD_pendaftaran_by_name.php','pendaftaran_by_name.php'],
    ];
    foreach($files as [$src,$dst]) v73_install_file($src,$dst,$stamp);

    echo "\n[OK] MassKenshi V73 FULL ELIGIBILITY ENFORCEMENT berhasil dipasang.\n";
    echo "\nFungsi aktif:\n";
    echo "- By Name: TIDAK_MEMENUHI diblokir; PERLU_VERIFIKASI boleh disimpan tetapi menahan Finalisasi.\n";
    echo "- Usia: batas min/maks + tanggal acuan kejuaraan/tanggal tetap.\n";
    echo "- EDU: jenjang + kelas sekolah min/maks + verifikasi EDU opsional.\n";
    echo "- Gender dan tingkatan dapat ditegakkan per kelas.\n";
    echo "- Database Kenshi menampilkan kesiapan data eligibility.\n";
    echo "- Drawing/Jadwal/Scoring tidak diubah.\n";
    echo "\nSelanjutnya buka CHECK_V73_ELIGIBILITY_FULL.php lalu konfigurasi pengaturan_eligibility.php.\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo "[GAGAL] ".$e->getMessage()."\n";
}
