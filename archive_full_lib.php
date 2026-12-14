<?php
/**
 * MASS KENSHI - FULL ARCHIVE V1
 * Helper arsip database + media. PHP 8.1+ / MySQL / ZipArchive.
 */

if (!function_exists('mkArchiveSafeTable')) {
    function mkArchiveSafeTable(string $name): bool {
        return (bool)preg_match('/^[A-Za-z0-9_]+$/', $name);
    }
}

if (!function_exists('mkArchiveExcludedTables')) {
    function mkArchiveExcludedTables(): array {
        // Kredensial administrator sengaja tidak masuk arsip turnamen.
        // Saat restore, akun admin pada instalasi aktif tetap dipertahankan.
        return ['admin', 'admins'];
    }
}

if (!function_exists('mkArchiveListTables')) {
    function mkArchiveListTables(PDO $pdo): array {
        $excluded = array_flip(mkArchiveExcludedTables());
        $tables = [];
        $st = $pdo->query('SHOW FULL TABLES');
        while ($row = $st->fetch(PDO::FETCH_NUM)) {
            $name = (string)($row[0] ?? '');
            $type = strtoupper((string)($row[1] ?? 'BASE TABLE'));
            if ($name === '' || $type !== 'BASE TABLE' || !mkArchiveSafeTable($name)) continue;
            if (isset($excluded[$name])) continue;
            $tables[] = $name;
        }
        sort($tables, SORT_STRING);
        return $tables;
    }
}

if (!function_exists('mkArchiveTableExists')) {
    function mkArchiveTableExists(PDO $pdo, string $table): bool {
        if (!mkArchiveSafeTable($table)) return false;
        $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? AND table_type = 'BASE TABLE'");
        $st->execute([$table]);
        return (int)$st->fetchColumn() > 0;
    }
}

if (!function_exists('mkArchiveTournamentName')) {
    function mkArchiveTournamentName(PDO $pdo): string {
        $fallback = 'MASS KENSHI';
        try {
            if (!mkArchiveTableExists($pdo, 'pengaturan_sistem')) return $fallback;
            $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='nama_kejuaraan' ORDER BY id DESC LIMIT 1");
            $st->execute();
            $v = trim((string)$st->fetchColumn());
            if ($v !== '') return preg_replace('/\s+/', ' ', $v);
        } catch (Throwable $e) {}
        return $fallback;
    }
}

if (!function_exists('mkArchiveSlug')) {
    function mkArchiveSlug(string $value): string {
        $value = trim($value);
        if (function_exists('iconv')) {
            $x = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if ($x !== false) $value = $x;
        }
        $value = preg_replace('/[^A-Za-z0-9]+/', '_', $value);
        $value = trim((string)$value, '_');
        return $value !== '' ? substr($value, 0, 80) : 'KEJUARAAN';
    }
}

if (!function_exists('mkArchiveTempDir')) {
    function mkArchiveTempDir(string $prefix = 'mk_archive_'): string {
        $base = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR);
        $dir = $base . DIRECTORY_SEPARATOR . $prefix . bin2hex(random_bytes(8));
        if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Gagal membuat folder sementara arsip.');
        }
        return $dir;
    }
}

if (!function_exists('mkArchiveRemoveTree')) {
    function mkArchiveRemoveTree(string $path): void {
        if ($path === '' || !file_exists($path)) return;
        if (is_file($path) || is_link($path)) { @unlink($path); return; }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $p = $item->getPathname();
            if ($item->isDir() && !$item->isLink()) @rmdir($p); else @unlink($p);
        }
        @rmdir($path);
    }
}

if (!function_exists('mkArchiveSafeEntryName')) {
    function mkArchiveSafeEntryName(string $name): bool {
        if ($name === '' || strpos($name, "\0") !== false) return false;
        $name = str_replace('\\', '/', $name);
        if ($name[0] === '/' || preg_match('/^[A-Za-z]:\//', $name)) return false;
        foreach (explode('/', $name) as $part) {
            if ($part === '..') return false;
        }
        return true;
    }
}

if (!function_exists('mkArchiveIsAllowedMediaRelative')) {
    function mkArchiveIsAllowedMediaRelative(string $relative): bool {
        $relative = str_replace('\\', '/', ltrim($relative, '/'));
        if ($relative === '' || !mkArchiveSafeEntryName($relative)) return false;
        $base = strtolower(basename($relative));
        if ($base === '.htaccess' || $base === 'index.php') return false;
        $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        // Jangan pernah mengarsipkan executable PHP dari area upload.
        if (in_array($ext, ['php','php3','php4','php5','phtml','phar','cgi','pl','sh'], true)) return false;
        return true;
    }
}

if (!function_exists('mkArchiveWriteTableNdjson')) {
    function mkArchiveWriteTableNdjson(PDO $pdo, string $table, string $dataPath): array {
        if (!mkArchiveSafeTable($table)) throw new InvalidArgumentException('Nama tabel tidak aman.');
        $fh = fopen($dataPath, 'wb');
        if (!$fh) throw new RuntimeException('Gagal membuat berkas data tabel ' . $table);

        $count = 0;
        $bufferChanged = false;
        try {
            // Untuk tabel besar (mis. VAR LONGTEXT), usahakan fetch tidak dibuffer
            // seluruhnya ke RAM. Jika driver tidak mendukung, fallback normal tetap jalan.
            if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
                try {
                    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                    $bufferChanged = true;
                } catch (Throwable $ignore) {}
            }
            $st = $pdo->query("SELECT * FROM `{$table}`");
            while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                if ($json === false) throw new RuntimeException('Gagal encode tabel ' . $table);
                fwrite($fh, $json . "\n");
                $count++;
            }
            $st->closeCursor();
        } finally {
            if ($bufferChanged) {
                try { $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true); } catch (Throwable $ignore) {}
            }
            fclose($fh);
        }
        return [
            'rows' => $count,
            'bytes' => (int)@filesize($dataPath),
            'sha256' => hash_file('sha256', $dataPath),
        ];
    }
}

if (!function_exists('mkArchiveShowCreate')) {
    function mkArchiveShowCreate(PDO $pdo, string $table): string {
        if (!mkArchiveSafeTable($table)) throw new InvalidArgumentException('Nama tabel tidak aman.');
        $st = $pdo->query("SHOW CREATE TABLE `{$table}`");
        $row = $st->fetch(PDO::FETCH_ASSOC);
        foreach ($row ?: [] as $k => $v) {
            if (stripos((string)$k, 'Create Table') !== false) return (string)$v;
        }
        $vals = array_values($row ?: []);
        return (string)($vals[1] ?? '');
    }
}

if (!function_exists('mkArchiveMediaSummary')) {
    function mkArchiveMediaSummary(string $appRoot): array {
        $root = rtrim($appRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads';
        $count = 0; $bytes = 0;
        if (!is_dir($root)) return ['count'=>0,'bytes'=>0];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $item) {
            if (!$item->isFile() || $item->isLink()) continue;
            $abs = $item->getPathname();
            $rel = substr($abs, strlen(rtrim($appRoot, DIRECTORY_SEPARATOR)) + 1);
            $rel = str_replace('\\', '/', $rel);
            if (!mkArchiveIsAllowedMediaRelative($rel)) continue;
            $count++;
            $bytes += (int)$item->getSize();
        }
        return ['count'=>$count,'bytes'=>$bytes];
    }
}

if (!function_exists('mkArchiveCollectMedia')) {
    function mkArchiveCollectMedia(string $appRoot): array {
        $root = rtrim($appRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads';
        $files = [];
        if (!is_dir($root)) return $files;

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $item) {
            if (!$item->isFile() || $item->isLink()) continue;
            $abs = $item->getPathname();
            $rel = substr($abs, strlen(rtrim($appRoot, DIRECTORY_SEPARATOR)) + 1);
            $rel = str_replace('\\', '/', $rel);
            if (!mkArchiveIsAllowedMediaRelative($rel)) continue;
            $files[] = [
                'absolute' => $abs,
                'relative' => $rel,
                'size' => (int)$item->getSize(),
                'sha256' => hash_file('sha256', $abs),
            ];
        }
        usort($files, fn($a,$b) => strcmp($a['relative'], $b['relative']));
        return $files;
    }
}

if (!function_exists('mkArchiveBuildFullZip')) {
    function mkArchiveBuildFullZip(PDO $pdo, string $appRoot): array {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi PHP ZipArchive belum aktif pada server. Aktifkan ext-zip agar Full Archive dapat dibuat.');
        }

        $tempDir = mkArchiveTempDir();
        $zipPath = $tempDir . DIRECTORY_SEPARATOR . 'archive.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            mkArchiveRemoveTree($tempDir);
            throw new RuntimeException('Gagal membuat berkas ZIP arsip.');
        }

        $tournamentName = mkArchiveTournamentName($pdo);
        $tables = mkArchiveListTables($pdo);
        $manifestTables = [];
        $checksums = [];
        $totalRows = 0;

        try {
            foreach ($tables as $table) {
                $dataPath = $tempDir . DIRECTORY_SEPARATOR . $table . '.ndjson';
                $stats = mkArchiveWriteTableNdjson($pdo, $table, $dataPath);
                $createSql = mkArchiveShowCreate($pdo, $table);
                $schemaEntry = 'database/schema/' . $table . '.sql';
                $dataEntry = 'database/tables/' . $table . '.ndjson';
                $zip->addFromString($schemaEntry, $createSql . ";\n");
                $zip->addFile($dataPath, $dataEntry);
                $schemaHash = hash('sha256', $createSql . ";\n");
                $checksums[$schemaEntry] = $schemaHash;
                $checksums[$dataEntry] = $stats['sha256'];
                $manifestTables[$table] = [
                    'rows' => $stats['rows'],
                    'bytes' => $stats['bytes'],
                    'data_entry' => $dataEntry,
                    'schema_entry' => $schemaEntry,
                    'data_sha256' => $stats['sha256'],
                    'schema_sha256' => $schemaHash,
                ];
                $totalRows += $stats['rows'];
            }

            $media = mkArchiveCollectMedia($appRoot);
            $manifestMedia = [];
            $totalMediaBytes = 0;
            foreach ($media as $m) {
                $entry = 'media/' . $m['relative'];
                $zip->addFile($m['absolute'], $entry);
                $checksums[$entry] = $m['sha256'];
                $manifestMedia[] = [
                    'entry' => $entry,
                    'path' => $m['relative'],
                    'bytes' => $m['size'],
                    'sha256' => $m['sha256'],
                ];
                $totalMediaBytes += $m['size'];
            }

            $manifest = [
                'archive_format' => 'mass_kenshi_full_archive_v1',
                'archive_version' => 1,
                'app_name' => 'MASS KENSHI',
                'tournament_name' => $tournamentName,
                'created_at' => date('c'),
                'php_version' => PHP_VERSION,
                'database' => [
                    'table_count' => count($manifestTables),
                    'total_rows' => $totalRows,
                    'excluded_tables' => mkArchiveExcludedTables(),
                    'tables' => $manifestTables,
                ],
                'media' => [
                    'root' => 'uploads',
                    'file_count' => count($manifestMedia),
                    'total_bytes' => $totalMediaBytes,
                    'files' => $manifestMedia,
                ],
                'restore_policy' => [
                    'admin_credentials_excluded' => true,
                    'database_restore_is_destructive' => true,
                    'media_restore_overwrites_matching_files' => true,
                ],
            ];

            $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($manifestJson === false) throw new RuntimeException('Gagal membuat manifest arsip.');
            $zip->addFromString('manifest.json', $manifestJson . "\n");

            ksort($checksums, SORT_STRING);
            $checksumText = '';
            foreach ($checksums as $entry => $hash) {
                $checksumText .= $hash . '  ' . $entry . "\n";
            }
            $zip->addFromString('checksums.sha256', $checksumText);
            $zip->addFromString('README_ARCHIVE.txt',
                "MASS KENSHI FULL ARCHIVE V1\n" .
                "Kejuaraan: {$tournamentName}\n" .
                "Dibuat: " . date('Y-m-d H:i:s') . "\n\n" .
                "Isi: database seluruh tabel turnamen (kecuali akun admin), schema tabel, media uploads, manifest dan checksum SHA-256.\n" .
                "Gunakan upload_seluruh_data.php versi FULL ARCHIVE V1 untuk restore.\n"
            );
        } catch (Throwable $e) {
            $zip->close();
            mkArchiveRemoveTree($tempDir);
            throw $e;
        }

        $zip->close();
        $filename = 'MASS_KENSHI_ARCHIVE_' . mkArchiveSlug($tournamentName) . '_' . date('Ymd_His') . '.zip';
        return [
            'zip_path' => $zipPath,
            'temp_dir' => $tempDir,
            'filename' => $filename,
            'manifest' => $manifest,
            'sha256' => hash_file('sha256', $zipPath),
            'size' => (int)filesize($zipPath),
        ];
    }
}

if (!function_exists('mkArchiveValidateAndExtractZip')) {
    function mkArchiveValidateAndExtractZip(string $zipPath): array {
        if (!class_exists('ZipArchive')) throw new RuntimeException('ZipArchive belum aktif di server.');
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) throw new RuntimeException('Berkas ZIP tidak dapat dibuka.');

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if (!mkArchiveSafeEntryName($name)) {
                $zip->close();
                throw new RuntimeException('Arsip mengandung path tidak aman: ' . $name);
            }
        }

        $manifestRaw = $zip->getFromName('manifest.json');
        if ($manifestRaw === false) {
            $zip->close();
            throw new RuntimeException('manifest.json tidak ditemukan. Ini bukan Full Archive MASS KENSHI V1.');
        }
        $manifest = json_decode($manifestRaw, true);
        if (!is_array($manifest) || ($manifest['archive_format'] ?? '') !== 'mass_kenshi_full_archive_v1') {
            $zip->close();
            throw new RuntimeException('Format manifest arsip tidak dikenali.');
        }

        $tempDir = mkArchiveTempDir('mk_restore_');
        if (!$zip->extractTo($tempDir)) {
            $zip->close();
            mkArchiveRemoveTree($tempDir);
            throw new RuntimeException('Gagal mengekstrak arsip.');
        }
        $zip->close();

        // Arsip restore tidak boleh mengandung symbolic link.
        $scan = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tempDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($scan as $item) {
            if ($item->isLink()) {
                mkArchiveRemoveTree($tempDir);
                throw new RuntimeException('Arsip mengandung symbolic link dan ditolak demi keamanan.');
            }
        }

        // Verifikasi checksum data/schema/media dari manifest sebelum menyentuh database aktif.
        foreach (($manifest['database']['tables'] ?? []) as $table => $meta) {
            if (!mkArchiveSafeTable((string)$table)) throw new RuntimeException('Manifest tabel tidak aman.');
            foreach ([['data_entry','data_sha256'], ['schema_entry','schema_sha256']] as [$entryKey,$hashKey]) {
                $entry = (string)($meta[$entryKey] ?? '');
                $want = strtolower((string)($meta[$hashKey] ?? ''));
                $path = $tempDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $entry);
                if ($entry === '' || !mkArchiveSafeEntryName($entry) || !is_file($path)) {
                    mkArchiveRemoveTree($tempDir);
                    throw new RuntimeException("Komponen arsip tabel {$table} tidak lengkap.");
                }
                if ($want !== '' && strtolower(hash_file('sha256', $path)) !== $want) {
                    mkArchiveRemoveTree($tempDir);
                    throw new RuntimeException("Checksum tabel {$table} tidak cocok. Arsip mungkin rusak.");
                }
            }
        }

        foreach (($manifest['media']['files'] ?? []) as $m) {
            $entry = (string)($m['entry'] ?? '');
            $want = strtolower((string)($m['sha256'] ?? ''));
            if ($entry === '' || !mkArchiveSafeEntryName($entry)) {
                mkArchiveRemoveTree($tempDir);
                throw new RuntimeException('Manifest media tidak aman.');
            }
            $path = $tempDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $entry);
            if (!is_file($path)) {
                mkArchiveRemoveTree($tempDir);
                throw new RuntimeException('File media arsip tidak lengkap: ' . $entry);
            }
            if ($want !== '' && strtolower(hash_file('sha256', $path)) !== $want) {
                mkArchiveRemoveTree($tempDir);
                throw new RuntimeException('Checksum media tidak cocok: ' . $entry);
            }
        }

        return ['temp_dir' => $tempDir, 'manifest' => $manifest];
    }
}

if (!function_exists('mkArchiveRestoreFullZip')) {
    function mkArchiveRestoreFullZip(PDO $pdo, string $zipPath, string $appRoot): array {
        $validated = mkArchiveValidateAndExtractZip($zipPath);
        $tempDir = $validated['temp_dir'];
        $manifest = $validated['manifest'];
        $tablesMeta = $manifest['database']['tables'] ?? [];
        $restoredTables = 0;
        $restoredRows = 0;
        $restoredMedia = 0;

        try {
            // Siapkan tabel yang belum ada. DDL dilakukan sebelum transaksi data.
            // FK dimatikan sementara agar urutan alfabet tabel tidak menjadi masalah.
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach ($tablesMeta as $table => $meta) {
                    $table = (string)$table;
                    if (!mkArchiveSafeTable($table)) throw new RuntimeException('Nama tabel backup tidak aman.');
                    if (!mkArchiveTableExists($pdo, $table)) {
                        $schemaEntry = (string)($meta['schema_entry'] ?? '');
                        $schemaPath = $tempDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $schemaEntry);
                        $sql = trim((string)file_get_contents($schemaPath));
                        if ($sql === '') throw new RuntimeException('Schema kosong untuk tabel ' . $table);
                        $pdo->exec($sql);
                    }
                }
            } finally {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }

            $pdo->beginTransaction();
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach ($tablesMeta as $table => $meta) {
                    $table = (string)$table;
                    if (!mkArchiveSafeTable($table)) throw new RuntimeException('Nama tabel backup tidak aman.');
                    $pdo->exec("DELETE FROM `{$table}`");

                    $dataEntry = (string)($meta['data_entry'] ?? '');
                    $dataPath = $tempDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dataEntry);
                    $fh = fopen($dataPath, 'rb');
                    if (!$fh) throw new RuntimeException('Gagal membaca data tabel ' . $table);
                    $stmt = null;
                    $columnSignature = '';
                    try {
                        while (($line = fgets($fh)) !== false) {
                            $line = trim($line);
                            if ($line === '') continue;
                            $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                            if (!is_array($row)) continue;
                            $columns = array_keys($row);
                            foreach ($columns as $col) {
                                if (!preg_match('/^[A-Za-z0-9_]+$/', (string)$col)) throw new RuntimeException('Nama kolom backup tidak aman.');
                            }
                            $sig = implode('|', $columns);
                            if ($stmt === null || $sig !== $columnSignature) {
                                $colSql = '`' . implode('`,`', $columns) . '`';
                                $ph = implode(',', array_fill(0, count($columns), '?'));
                                $stmt = $pdo->prepare("INSERT INTO `{$table}` ({$colSql}) VALUES ({$ph})");
                                $columnSignature = $sig;
                            }
                            $stmt->execute(array_values($row));
                            $restoredRows++;
                        }
                    } finally {
                        fclose($fh);
                    }
                    $restoredTables++;
                }
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
                $pdo->commit();
            } catch (Throwable $e) {
                try { $pdo->exec('SET FOREIGN_KEY_CHECKS = 1'); } catch (Throwable $ignore) {}
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            // Media dikembalikan setelah database sukses. Tidak menghapus file tambahan,
            // hanya menimpa file dengan path yang memang ada di arsip.
            foreach (($manifest['media']['files'] ?? []) as $m) {
                $rel = (string)($m['path'] ?? '');
                if (!mkArchiveIsAllowedMediaRelative($rel) || strpos(str_replace('\\','/',$rel), 'uploads/') !== 0) continue;
                $srcEntry = (string)($m['entry'] ?? '');
                $src = $tempDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $srcEntry);
                $dst = rtrim($appRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                $dstDir = dirname($dst);
                if (!is_dir($dstDir) && !@mkdir($dstDir, 0755, true) && !is_dir($dstDir)) {
                    throw new RuntimeException('Gagal membuat folder media: ' . $rel);
                }
                if (!copy($src, $dst)) throw new RuntimeException('Gagal restore media: ' . $rel);
                $restoredMedia++;
            }
        } finally {
            mkArchiveRemoveTree($tempDir);
        }

        return [
            'tables' => $restoredTables,
            'rows' => $restoredRows,
            'media' => $restoredMedia,
            'tournament_name' => (string)($manifest['tournament_name'] ?? 'MASS KENSHI'),
        ];
    }
}
