<?php
/**
 * daftar_wasit.php
 * MASS KENSHI - Master Daftar Wasit & Cetak ID Card (ADMIN)
 * V2 MASTER TINGKATAN: tingkatan disimpan di master dan dipakai otomatis oleh Input Wasit.
 *
 * Prinsip:
 * - Hanya admin yang dapat mengelola.
 * - Struktur ID Card mengikuti gaya ID Card Official existing.
 * - Data master wasit dipisahkan dari wasit_sessions_log (log login pertandingan).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config.php';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login_admin.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function dwFlash(string $type, string $message): void {
    $_SESSION['dw_flash'] = ['type' => $type, 'message' => $message];
}

function dwRedirect(): void {
    header('Location: daftar_wasit.php');
    exit;
}

function dwCleanText($value, int $max = 255): string {
    $value = trim((string)$value);
    $value = preg_replace('/\s+/u', ' ', $value);
    if (function_exists('mb_substr')) return mb_substr($value, 0, $max, 'UTF-8');
    return substr($value, 0, $max);
}

function dwBarcode(PDO $pdo): string {
    for ($i = 0; $i < 10; $i++) {
        $code = 'WASIT-' . date('Y') . '-' . random_int(1000, 9999) . '-' . random_int(1000, 9999);
        $st = $pdo->prepare("SELECT 1 FROM daftar_wasit WHERE kode_barcode = ? LIMIT 1");
        $st->execute([$code]);
        if (!$st->fetchColumn()) return $code;
    }
    return 'WASIT-' . date('YmdHis') . '-' . random_int(100, 999);
}

function dwDeletePhoto(?string $path): void {
    $path = trim((string)$path);
    if ($path === '' || strpos($path, 'uploads/wasit/') !== 0) return;
    $full = __DIR__ . '/' . $path;
    if (is_file($full)) @unlink($full);
}

function dwUploadPhoto(string $field, ?string $oldPath = null): ?string {
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) return $oldPath;
    $f = $_FILES[$field];
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) return $oldPath;
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Upload foto gagal (kode ' . $err . ').');

    $size = (int)($f['size'] ?? 0);
    if ($size <= 0 || $size > 4 * 1024 * 1024) {
        throw new RuntimeException('Ukuran foto maksimal 4 MB.');
    }

    $tmp = (string)($f['tmp_name'] ?? '');
    $mime = '';
    if (class_exists('finfo')) {
        $fi = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$fi->file($tmp);
    }
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Format foto harus JPG, PNG, atau WEBP.');
    }

    $dir = __DIR__ . '/uploads/wasit';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Folder uploads/wasit tidak dapat dibuat.');
    }

    $name = 'WASIT_' . date('Ymd_His') . '_' . random_int(1000, 9999) . '.' . $allowed[$mime];
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('Foto gagal disimpan ke server.');
    }

    if ($oldPath && $oldPath !== 'uploads/wasit/' . $name) dwDeletePhoto($oldPath);
    return 'uploads/wasit/' . $name;
}


// -----------------------------------------------------------------------------
// V3 - IMPORT MASSAL CSV
// Format resmi: nama wasit;tingkatan
// Contoh:
// nama wasit;tingkatan
// raka;II DAN
// adi;I DAN
// -----------------------------------------------------------------------------
function dwCsvNormalizeHeader(string $v): string {
    $v = preg_replace('/^\xEF\xBB\xBF/', '', $v);
    $v = trim(mb_strtolower($v, 'UTF-8'));
    $v = preg_replace('/\s+/u', ' ', $v);
    return $v;
}

function dwFindWasitByName(PDO $pdo, string $nama): ?array {
    $st = $pdo->prepare("SELECT id,nama,tingkatan,status_aktif FROM daftar_wasit WHERE LOWER(TRIM(nama))=LOWER(TRIM(?)) ORDER BY id ASC LIMIT 1");
    $st->execute([$nama]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function dwImportCsv(PDO $pdo, array $file): array {
    if (empty($file) || !is_array($file)) {
        throw new RuntimeException('File CSV belum dipilih.');
    }
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) throw new RuntimeException('File CSV belum dipilih.');
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Upload CSV gagal (kode '.$err.').');

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0) throw new RuntimeException('File CSV kosong.');
    if ($size > 2 * 1024 * 1024) throw new RuntimeException('Ukuran CSV maksimal 2 MB.');

    $name = strtolower((string)($file['name'] ?? ''));
    if (!str_ends_with($name, '.csv')) {
        throw new RuntimeException('File harus berformat .csv.');
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('File upload CSV tidak valid.');
    }

    $fh = fopen($tmp, 'rb');
    if (!$fh) throw new RuntimeException('CSV tidak dapat dibaca.');

    $header = fgetcsv($fh, 0, ';');
    if (!$header || count($header) < 2) {
        fclose($fh);
        throw new RuntimeException('Header CSV tidak valid. Gunakan: nama wasit;tingkatan');
    }

    $header = array_map(static fn($v) => dwCsvNormalizeHeader((string)$v), $header);
    $idxNama = array_search('nama wasit', $header, true);
    $idxTingkatan = array_search('tingkatan', $header, true);

    if ($idxNama === false || $idxTingkatan === false) {
        fclose($fh);
        throw new RuntimeException('Header wajib: nama wasit;tingkatan');
    }

    $inserted = 0;
    $updated = 0;
    $skipped = 0;
    $errors = [];
    $line = 1;

    $pdo->beginTransaction();
    try {
        while (($row = fgetcsv($fh, 0, ';')) !== false) {
            $line++;
            if (!$row || count(array_filter($row, static fn($v) => trim((string)$v) !== '')) === 0) {
                continue;
            }

            $nama = dwCleanText($row[$idxNama] ?? '', 255);
            $tingkatan = dwCleanText($row[$idxTingkatan] ?? '', 100);

            if ($nama === '') {
                $skipped++;
                $errors[] = 'Baris '.$line.': nama wasit kosong.';
                continue;
            }

            $existing = dwFindWasitByName($pdo, $nama);
            if ($existing) {
                // Non-destructive:
                // - nama existing tetap dipakai
                // - foto dan barcode tidak disentuh
                // - tingkatan diperbarui dari CSV
                // - status diaktifkan agar bisa langsung dipakai roster/panel
                $st = $pdo->prepare("UPDATE daftar_wasit SET tingkatan=?, status_aktif=1 WHERE id=?");
                $st->execute([$tingkatan, (int)$existing['id']]);
                $updated++;
            } else {
                $barcode = dwBarcode($pdo);
                $st = $pdo->prepare("INSERT INTO daftar_wasit (nama,foto_profil,tingkatan,kode_barcode,status_aktif) VALUES (?,NULL,?,?,1)");
                $st->execute([$nama, $tingkatan, $barcode]);
                $inserted++;
            }
        }
        fclose($fh);
        $pdo->commit();
    } catch (Throwable $e) {
        fclose($fh);
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    return [
        'inserted'=>$inserted,
        'updated'=>$updated,
        'skipped'=>$skipped,
        'errors'=>$errors,
    ];
}

// Schema admin ringan. Tidak terhubung ke wasit_sessions_log agar riwayat login tetap murni audit.
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS daftar_wasit (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nama VARCHAR(255) NOT NULL,
            foto_profil TEXT,
            tingkatan VARCHAR(100) DEFAULT NULL,
            kode_barcode VARCHAR(64) NOT NULL,
            status_aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_daftar_wasit_barcode (kode_barcode),
            KEY idx_daftar_wasit_nama (nama),
            KEY idx_daftar_wasit_status (status_aktif)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (Throwable $e) {
    die('Tabel daftar_wasit belum dapat disiapkan: ' . htmlspecialchars($e->getMessage()));
}

// V2: kompatibilitas database lama, tambahkan kolom tingkatan bila belum ada.
try {
    $stCol = $pdo->query("SHOW COLUMNS FROM daftar_wasit LIKE 'tingkatan'");
    if (!$stCol || !$stCol->fetch(PDO::FETCH_ASSOC)) {
        $pdo->exec("ALTER TABLE daftar_wasit ADD COLUMN tingkatan VARCHAR(100) DEFAULT NULL AFTER foto_profil");
    }
} catch (Throwable $e) {}

// POST CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = (string)($_POST['csrf_token'] ?? '');
        if (!hash_equals((string)$_SESSION['csrf_token'], $token)) {
            throw new RuntimeException('Token keamanan tidak valid. Muat ulang halaman.');
        }

        $action = (string)($_POST['action'] ?? '');

        if ($action === 'import_csv') {
            $result = dwImportCsv($pdo, $_FILES['csv_wasit'] ?? []);
            $msg = 'Import CSV selesai: '
                .(int)$result['inserted'].' baru, '
                .(int)$result['updated'].' diperbarui, '
                .(int)$result['skipped'].' dilewati.';
            if (!empty($result['errors'])) {
                $msg .= ' Catatan: '.implode(' | ', array_slice($result['errors'], 0, 5));
                if (count($result['errors']) > 5) $msg .= ' | ...';
            }
            dwFlash('success', $msg);
            dwRedirect();
        }

        if ($action === 'save') {
            $id = max(0, (int)($_POST['id'] ?? 0));
            $nama = dwCleanText($_POST['nama'] ?? '', 255);
            $tingkatan = dwCleanText($_POST['tingkatan'] ?? '', 100);
            $status = isset($_POST['status_aktif']) ? 1 : 0;

            if ($nama === '') throw new RuntimeException('Nama wasit wajib diisi.');

            if ($id > 0) {
                $stOld = $pdo->prepare("SELECT foto_profil FROM daftar_wasit WHERE id=? LIMIT 1");
                $stOld->execute([$id]);
                $old = $stOld->fetch(PDO::FETCH_ASSOC);
                if (!$old) throw new RuntimeException('Data wasit tidak ditemukan.');

                $foto = dwUploadPhoto('foto_profil', $old['foto_profil'] ?? null);
                $st = $pdo->prepare("UPDATE daftar_wasit SET nama=?, foto_profil=?, tingkatan=?, status_aktif=? WHERE id=?");
                $st->execute([$nama, $foto, $tingkatan, $status, $id]);
                dwFlash('success', 'Data wasit berhasil diperbarui.');
            } else {
                $foto = dwUploadPhoto('foto_profil', null);
                $barcode = dwBarcode($pdo);
                $st = $pdo->prepare("INSERT INTO daftar_wasit (nama,foto_profil,tingkatan,kode_barcode,status_aktif) VALUES (?,?,?,?,?)");
                $st->execute([$nama, $foto, $tingkatan, $barcode, $status]);
                dwFlash('success', 'Wasit berhasil ditambahkan dan QR Code dibuat.');
            }
            dwRedirect();
        }

        if ($action === 'delete') {
            $id = max(0, (int)($_POST['id'] ?? 0));
            if ($id <= 0) throw new RuntimeException('ID wasit tidak valid.');

            $st = $pdo->prepare("SELECT foto_profil FROM daftar_wasit WHERE id=? LIMIT 1");
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $pdo->prepare("DELETE FROM daftar_wasit WHERE id=?")->execute([$id]);
                dwDeletePhoto($row['foto_profil'] ?? null);
            }
            dwFlash('success', 'Data wasit berhasil dihapus.');
            dwRedirect();
        }

        if ($action === 'regen_barcode') {
            $id = max(0, (int)($_POST['id'] ?? 0));
            if ($id <= 0) throw new RuntimeException('ID wasit tidak valid.');
            $code = dwBarcode($pdo);
            $pdo->prepare("UPDATE daftar_wasit SET kode_barcode=? WHERE id=?")->execute([$code,$id]);
            dwFlash('success', 'QR/Barcode wasit berhasil dibuat ulang.');
            dwRedirect();
        }

        // RESET TOTAL MASTER WASIT
        // Hanya membersihkan daftar_wasit + foto profil.
        // Riwayat wasit_sessions_log / audit pertandingan sengaja TIDAK dihapus.
        if ($action === 'reset_all') {
            $phrase = trim((string)($_POST['reset_phrase'] ?? ''));
            if ($phrase !== 'RESET WASIT') {
                throw new RuntimeException('Konfirmasi reset tidak sesuai. Ketik tepat: RESET WASIT');
            }

            $stPhotos = $pdo->query("SELECT foto_profil FROM daftar_wasit");
            $photoRows = $stPhotos ? ($stPhotos->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            $countBefore = (int)$pdo->query("SELECT COUNT(*) FROM daftar_wasit")->fetchColumn();

            // Master Wasit dikosongkan. Log audit pertandingan tidak disentuh.
            $pdo->exec("DELETE FROM daftar_wasit");
            try {
                $pdo->exec("ALTER TABLE daftar_wasit AUTO_INCREMENT = 1");
            } catch (\Throwable $e) {
                // Reset nomor ID bukan syarat utama; jangan gagalkan reset jika host membatasi ALTER.
            }

            foreach ($photoRows as $photoRow) {
                dwDeletePhoto($photoRow['foto_profil'] ?? null);
            }

            dwFlash('success', 'Reset selesai. ' . $countBefore . ' data wasit, foto profil, barcode, dan status master telah dihapus. Riwayat audit pertandingan tetap dipertahankan.');
            dwRedirect();
        }

        throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $e) {
        dwFlash('error', $e->getMessage());
        dwRedirect();
    }
}

$flash = $_SESSION['dw_flash'] ?? null;
unset($_SESSION['dw_flash']);

$rows = [];
try {
    $st = $pdo->query("SELECT * FROM daftar_wasit ORDER BY status_aktif DESC, nama ASC, id ASC");
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$logo_kejuaraan = 'assets/img/logo_default_kejuaraan.png';
$logo_penyelenggara = 'assets/img/logo_default_penyelenggara.png';
$nama_kejuaraan = 'KEJUARAAN SHORINJI KEMPO';
try {
    $st = $pdo->query("SELECT file_path FROM pengaturan_logo WHERE logo_key='logo_kejuaraan' LIMIT 1");
    $logo_kejuaraan = (string)($st->fetchColumn() ?: $logo_kejuaraan);
    $st = $pdo->query("SELECT file_path FROM pengaturan_logo WHERE logo_key='logo_penyelenggara' LIMIT 1");
    $logo_penyelenggara = (string)($st->fetchColumn() ?: $logo_penyelenggara);
    $st = $pdo->query("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='nama_kejuaraan' LIMIT 1");
    $nama_kejuaraan = (string)($st->fetchColumn() ?: $nama_kejuaraan);
} catch (Throwable $e) {}

$placeholder = "data:image/svg+xml;charset=UTF-8," . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="360"><rect width="100%" height="100%" fill="#1e293b"/><circle cx="150" cy="125" r="62" fill="#475569"/><path d="M45 330c8-83 56-125 105-125s97 42 105 125" fill="#475569"/></svg>'
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Wasit & ID Card - MASS KENSHI</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrious/4.0.2/qrious.min.js"></script>
    <script>
    tailwind.config = {
        theme: { extend: { colors: {
            adminbg:'#0f172a', cardbg:'#1e293b', inputbg:'#0f172a',
            bordergray:'#334155', kempo_red:'#b91c1c'
        }}}
    };
    </script>
</head>
<body class="bg-adminbg text-slate-200 min-h-screen flex">
<div id="sidebar-container" class="fixed md:static inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform">
    <?php include __DIR__ . '/sidebar.php'; ?>
</div>
<div id="sidebar-backdrop" class="fixed inset-0 bg-black/70 z-40 hidden md:hidden"></div>

<main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8">
    <div class="max-w-7xl mx-auto space-y-6">
        <header class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-slate-800 pb-5">
            <div class="flex items-start gap-3">
                <button id="sidebar-open-btn" class="md:hidden mt-1 rounded-xl bg-slate-800 border border-slate-700 px-3 py-2">☰</button>
                <div>
                    <div class="text-[10px] uppercase tracking-[.22em] font-black text-rose-400">MASS KENSHI • ADMIN</div>
                    <h1 class="text-xl sm:text-2xl font-black text-white mt-1">🧑‍⚖️ DAFTAR WASIT & ID CARD</h1>
                    <p class="text-xs text-slate-400 mt-1">Kelola nama wasit, foto, QR Code, dan cetak kartu identitas Wasit.</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" onclick="openForm()" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-xs px-4 py-3 rounded-xl">＋ TAMBAH WASIT</button>
                <button type="button" onclick="openImportCsv()" class="bg-violet-600 hover:bg-violet-500 text-white font-black text-xs px-4 py-3 rounded-xl">⬆ IMPORT CSV</button>
                <button type="button" onclick="openCards()" class="bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs px-4 py-3 rounded-xl">🪪 LIHAT / CETAK ID CARD</button>
                <button type="button" onclick="openResetWasit()" class="bg-red-600 hover:bg-red-500 text-white font-black text-xs px-4 py-3 rounded-xl">⚠ RESET DAFTAR WASIT</button>
                <a href="portal_akses.php" class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white font-black text-xs px-4 py-3 rounded-xl">← PORTAL AKSES</a>
            </div>
        </header>

        <?php if ($flash): ?>
        <div class="rounded-xl border px-4 py-3 text-sm font-bold <?= ($flash['type'] ?? '') === 'success' ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300' : 'border-red-500/40 bg-red-500/10 text-red-300' ?>">
            <?= htmlspecialchars((string)($flash['message'] ?? '')) ?>
        </div>
        <?php endif; ?>

        <section class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-4">
                <div class="text-[9px] uppercase tracking-widest font-black text-slate-500">Total Wasit</div>
                <div class="text-3xl font-black text-white mt-1"><?= count($rows) ?></div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-4">
                <div class="text-[9px] uppercase tracking-widest font-black text-slate-500">Aktif</div>
                <div class="text-3xl font-black text-emerald-400 mt-1"><?= count(array_filter($rows, fn($r)=>(int)$r['status_aktif']===1)) ?></div>
            </div>
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-4">
                <div class="text-[9px] uppercase tracking-widest font-black text-slate-500">ID Card</div>
                <div class="text-sm font-black text-amber-300 mt-2">QR Code unik per wasit</div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-800 bg-slate-900/70 shadow-xl overflow-hidden">
            <div class="p-4 border-b border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-sm font-black text-white uppercase">Master Wasit</h2>
                    <p class="text-[11px] text-slate-500 mt-1">Tampilan kartu Wasit. Data dan fungsi pengelolaan tetap sama.</p>
                </div>
                <input id="searchWasit" oninput="filterWasit()" placeholder="Cari nama wasit..." class="w-full sm:w-80 bg-slate-950 border border-slate-700 rounded-xl px-3 py-2.5 text-xs outline-none focus:border-blue-500">
            </div>

            <!-- CARD UI V1: hanya mengubah presentasi Master Wasit; CRUD/QR/status tetap memakai handler existing. -->
            <div id="wasitTableBody" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6 p-5 sm:p-6">
                <?php foreach ($rows as $r):
                    $foto = trim((string)($r['foto_profil'] ?? '')) ?: $placeholder;
                ?>
                <div class="wasit-row group rounded-2xl border border-slate-800 bg-slate-950/70 p-4 shadow-lg hover:border-slate-600 transition"
                     data-search="<?= htmlspecialchars(strtolower((string)($r['nama'] ?? '')), ENT_QUOTES) ?>">

                    <!-- Visual kartu mengikuti gaya ID Card Official: logo, foto, WASIT, nama. -->
                    <div class="mx-auto w-full max-w-[270px] min-h-[365px] rounded-[18px] border-2 border-slate-900 bg-white px-4 pt-4 pb-5 text-center shadow-xl flex flex-col">
                        <div class="flex items-center justify-between gap-3 border-b-2 border-red-700 pb-2.5 mb-4">
                            <img src="<?= htmlspecialchars($logo_penyelenggara) ?>" alt="Logo" class="w-10 h-10 object-contain shrink-0">
                            <div class="text-[13px] sm:text-sm font-black text-red-700 tracking-[.08em] uppercase leading-tight">WASIT</div>
                            <img src="<?= htmlspecialchars($logo_kejuaraan) ?>" alt="Logo" class="w-10 h-10 object-contain shrink-0">
                        </div>

                        <div class="flex-1 flex flex-col items-center justify-center">
                            <img src="<?= htmlspecialchars($foto) ?>"
                                 onerror="this.src=<?= htmlspecialchars(json_encode($placeholder), ENT_QUOTES) ?>"
                                 class="w-32 h-40 object-cover rounded-lg border-[3px] border-slate-800 bg-slate-100 shadow mb-5"
                                 alt="Foto <?= htmlspecialchars((string)$r['nama'], ENT_QUOTES) ?>">

                            <div class="text-[13px] font-black text-red-700 uppercase tracking-[.12em] mb-2">WASIT</div>
                            <div class="text-lg sm:text-xl font-black text-slate-950 uppercase leading-tight break-words w-full px-1">
                                <?= htmlspecialchars((string)$r['nama']) ?>
                            </div>
                            <?php if (trim((string)($r['tingkatan'] ?? '')) !== ''): ?>
                            <div class="mt-2 text-[11px] font-bold text-slate-600 uppercase"><?= htmlspecialchars((string)$r['tingkatan']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Kontrol admin berada di luar visual kartu agar isi kartu tetap bersih. -->
                    <div class="mt-4 flex flex-col gap-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="px-2.5 py-1 rounded-lg text-[9px] font-black <?= (int)$r['status_aktif']===1 ? 'bg-emerald-500/10 border border-emerald-500/30 text-emerald-300' : 'bg-slate-700 text-slate-400' ?>">
                                <?= (int)$r['status_aktif']===1 ? '● AKTIF' : '○ NONAKTIF' ?>
                            </span>
                            <span class="text-[9px] text-slate-600 font-mono">ID #<?= (int)$r['id'] ?></span>
                        </div>

                        <div class="grid grid-cols-3 gap-2">
                            <button type="button"
                                onclick='editWasit(<?= json_encode([
                                    "id"=>(int)$r["id"], "nama"=>(string)$r["nama"],
                                    "tingkatan"=>(string)($r["tingkatan"] ?? ""),
                                    "status"=>(int)$r["status_aktif"]
                                ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>)'
                                class="px-2.5 py-2 rounded-lg bg-blue-500/10 border border-blue-500/30 text-blue-300 text-[10px] font-black hover:bg-blue-500/20 transition">EDIT</button>

                            <form method="post" class="contents" onsubmit="return confirm('Buat ulang QR/Barcode wasit ini?');">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="regen_barcode">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button class="px-2.5 py-2 rounded-lg bg-amber-500/10 border border-amber-500/30 text-amber-300 text-[10px] font-black hover:bg-amber-500/20 transition">QR BARU</button>
                            </form>

                            <form method="post" class="contents" onsubmit="return confirm('Hapus data wasit ini?');">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button class="px-2.5 py-2 rounded-lg bg-red-500/10 border border-red-500/30 text-red-300 text-[10px] font-black hover:bg-red-500/20 transition">HAPUS</button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <?php if (!$rows): ?>
                <div class="md:col-span-2 xl:col-span-3 text-center py-14 border-2 border-dashed border-slate-800 rounded-2xl text-slate-500">
                    <div class="text-4xl mb-3">🧑‍⚖️</div>
                    <div class="text-sm font-bold">Belum ada daftar wasit.</div>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</main>


<!-- IMPORT MASSAL CSV -->
<div id="modalImportCsv" class="fixed inset-0 z-[115] bg-black/85 backdrop-blur-sm hidden items-center justify-center p-4">
    <div class="w-full max-w-xl rounded-2xl border border-violet-500/40 bg-slate-900 shadow-2xl overflow-hidden">
        <div class="p-5 border-b border-violet-500/20 bg-violet-500/5 flex items-start justify-between gap-3">
            <div>
                <div class="text-[9px] text-violet-400 uppercase tracking-[.2em] font-black">IMPORT MASSAL</div>
                <h3 class="font-black text-white uppercase mt-1 text-lg">⬆ Import Daftar Wasit CSV</h3>
                <p class="text-xs text-slate-400 mt-2 leading-relaxed">Gunakan format CSV dengan pemisah titik koma (;).</p>
            </div>
            <button type="button" onclick="closeImportCsv()" class="text-2xl text-slate-400 hover:text-white">×</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="p-5 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="import_csv">

            <div class="rounded-xl border border-slate-700 bg-slate-950/80 p-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-3">
                    <div>
                        <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Format Resmi</div>
                        <div class="text-[10px] text-slate-500 mt-1">Gunakan template ini agar header dan pemisah kolom sesuai.</div>
                    </div>
                    <a href="template_import_daftar_wasit.csv"
                       download="template_import_daftar_wasit.csv"
                       class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-emerald-600/60 bg-emerald-950/40 px-4 py-2.5 text-xs font-black text-emerald-300 hover:bg-emerald-600 hover:text-white transition">
                        ⬇ DOWNLOAD TEMPLATE CSV
                    </a>
                </div>
                <pre class="text-xs text-emerald-300 whitespace-pre-wrap font-mono">nama wasit;tingkatan
raka;II DAN
adi;I DAN</pre>
            </div>

            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1.5">File CSV *</label>
                <input type="file" name="csv_wasit" accept=".csv,text/csv" required
                       class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-3 text-sm">
                <p class="text-[10px] text-slate-500 mt-1">Maksimal 2 MB. Header wajib: <b>nama wasit;tingkatan</b>.</p>
            </div>

            <div class="rounded-xl border border-blue-500/20 bg-blue-500/5 p-4 text-xs text-slate-300 leading-relaxed">
                <b>Aturan import:</b>
                <ul class="mt-2 space-y-1 list-disc pl-5">
                    <li>Nama baru akan ditambahkan otomatis.</li>
                    <li>Jika nama sudah ada, tingkatan diperbarui.</li>
                    <li>Foto dan barcode existing tidak diubah.</li>
                    <li>Wasit hasil import diaktifkan agar langsung dapat dipilih pada Input Wasit.</li>
                </ul>
            </div>

            <div class="grid grid-cols-2 gap-2 pt-1">
                <button type="button" onclick="closeImportCsv()" class="bg-slate-800 hover:bg-slate-700 rounded-xl py-3 text-xs font-black">BATAL</button>
                <button type="submit" class="bg-violet-600 hover:bg-violet-500 rounded-xl py-3 text-xs font-black text-white">IMPORT SEKARANG</button>
            </div>
        </form>
    </div>
</div>

<!-- RESET TOTAL DAFTAR WASIT -->
<div id="modalResetWasit" class="fixed inset-0 z-[110] bg-black/85 backdrop-blur-sm hidden items-center justify-center p-4">
    <div class="w-full max-w-lg rounded-2xl border border-red-500/40 bg-slate-900 shadow-2xl overflow-hidden">
        <div class="p-5 border-b border-red-500/20 bg-red-500/5">
            <div class="text-[9px] text-red-400 uppercase tracking-[.2em] font-black">TINDAKAN PERMANEN</div>
            <h3 class="font-black text-white uppercase mt-1 text-lg">⚠ RESET SELURUH DAFTAR WASIT</h3>
            <p class="text-xs text-slate-400 mt-2 leading-relaxed">Gunakan saat aplikasi akan dipakai untuk kejuaraan/daerah baru dan seluruh roster Wasit ingin dimulai dari kosong.</p>
        </div>
        <form method="post" class="p-5 space-y-4" onsubmit="return validateResetWasit();">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="reset_all">
            <div class="rounded-xl border border-red-500/30 bg-red-500/10 p-4">
                <div class="text-xs font-black text-red-300 uppercase mb-2">Data yang akan dihapus</div>
                <ul class="text-xs text-slate-300 space-y-1.5">
                    <li>✓ Seluruh nama Wasit pada master</li>
                    <li>✓ Seluruh foto profil Wasit yang terdaftar</li>
                    <li>✓ Seluruh kode barcode / ID Card Wasit</li>
                    <li>✓ Status aktif/nonaktif master Wasit</li>
                </ul>
            </div>
            <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/5 p-4">
                <div class="text-xs font-black text-emerald-300 uppercase mb-1">Tetap dipertahankan</div>
                <p class="text-xs text-slate-400 leading-relaxed">Riwayat login dan audit pertandingan lama (<span class="font-mono text-[10px]">wasit_sessions_log</span>) tidak ikut dihapus.</p>
            </div>
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1.5">Ketik <span class="text-red-300">RESET WASIT</span> untuk konfirmasi</label>
                <input type="text" name="reset_phrase" id="resetWasitPhrase" autocomplete="off" class="w-full bg-slate-950 border border-red-500/40 rounded-xl px-3 py-3 text-sm font-black text-center tracking-wider outline-none focus:border-red-400" placeholder="RESET WASIT">
                <p id="resetWasitError" class="hidden text-[10px] text-red-400 font-bold mt-2">Konfirmasi belum benar.</p>
            </div>
            <div class="grid grid-cols-2 gap-2 pt-1">
                <button type="button" onclick="closeResetWasit()" class="bg-slate-800 hover:bg-slate-700 rounded-xl py-3 text-xs font-black">BATAL</button>
                <button type="submit" class="bg-red-600 hover:bg-red-500 rounded-xl py-3 text-xs font-black text-white">HAPUS SEMUA WASIT</button>
            </div>
        </form>
    </div>
</div>

<!-- FORM TAMBAH/EDIT -->
<div id="modalForm" class="fixed inset-0 z-[100] bg-black/80 backdrop-blur-sm hidden items-center justify-center p-4">
    <div class="w-full max-w-xl rounded-2xl border border-slate-700 bg-slate-900 shadow-2xl">
        <div class="p-5 border-b border-slate-800 flex justify-between items-center">
            <div>
                <div class="text-[9px] text-blue-400 uppercase tracking-widest font-black">ADMIN</div>
                <h3 id="formTitle" class="font-black text-white uppercase mt-1">Tambah Wasit</h3>
            </div>
            <button type="button" onclick="closeForm()" class="text-2xl text-slate-400 hover:text-white">×</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="p-5 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="wasitId" value="">
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1.5">Nama Wasit *</label>
                <input name="nama" id="wasitNama" required maxlength="255" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-3 text-sm font-bold outline-none focus:border-blue-500">
            </div>
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1.5">Tingkatan</label>
                <input name="tingkatan" id="wasitTingkatan" maxlength="100" placeholder="Contoh: DAN 3 / Nasional" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-3 text-sm font-bold outline-none focus:border-blue-500">
                <p class="text-[10px] text-slate-500 mt-1">Tingkatan ini otomatis digunakan pada Input Wasit per Court.</p>
            </div>
            <div class="rounded-xl border border-rose-500/20 bg-rose-500/5 px-3 py-3">
                <div class="text-[9px] font-black uppercase tracking-widest text-rose-300">Peran</div>
                <div class="text-sm font-black text-white mt-1">WASIT</div>
                <p class="text-[10px] text-slate-500 mt-1">Semua nama yang terdaftar pada menu ini otomatis berstatus sebagai Wasit.</p>
            </div>
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1.5">Foto Profil</label>
                <input type="file" name="foto_profil" accept="image/jpeg,image/png,image/webp" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2.5 text-xs">
                <p class="text-[10px] text-slate-500 mt-1">JPG/PNG/WEBP, maksimal 4 MB. Saat edit, kosongkan jika foto tidak berubah.</p>
            </div>
            <label class="flex items-center gap-3 rounded-xl border border-slate-700 bg-slate-950 px-3 py-3">
                <input type="checkbox" name="status_aktif" id="wasitAktif" value="1" checked class="w-4 h-4">
                <span class="text-xs font-bold text-slate-300">Status aktif</span>
            </label>
            <div class="grid grid-cols-2 gap-2 pt-2">
                <button type="button" onclick="closeForm()" class="bg-slate-800 hover:bg-slate-700 rounded-xl py-3 text-xs font-black">BATAL</button>
                <button type="submit" class="bg-blue-600 hover:bg-blue-500 rounded-xl py-3 text-xs font-black text-white">SIMPAN</button>
            </div>
        </form>
    </div>
</div>

<!-- PREVIEW / CETAK ID CARD -->
<div id="modalCards" class="fixed inset-0 z-[100] bg-black/85 backdrop-blur-sm hidden items-center justify-center p-3">
    <div class="w-full max-w-6xl h-[90vh] rounded-2xl border border-slate-700 bg-slate-900 shadow-2xl flex flex-col">
        <div class="p-4 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="text-[9px] text-emerald-400 uppercase tracking-widest font-black">PREVIEW</div>
                <h3 class="font-black text-white uppercase">ID CARD WASIT</h3>
            </div>
            <div class="flex gap-2">
                <button type="button" onclick="printCards()" class="bg-emerald-600 hover:bg-emerald-500 px-4 py-2.5 rounded-xl text-xs font-black text-white">🖨️ CETAK SEMUA</button>
                <button type="button" onclick="closeCards()" class="bg-slate-800 hover:bg-slate-700 px-4 py-2.5 rounded-xl text-xs font-black">TUTUP</button>
            </div>
        </div>
        <div class="flex-1 overflow-y-auto p-5">
            <div id="cardsContainer" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
                <?php foreach ($rows as $r):
                    $foto = trim((string)($r['foto_profil'] ?? '')) ?: $placeholder;
                ?>
                <div class="wasit-card-data bg-slate-950 border border-slate-700 rounded-2xl p-4 text-center"
                     data-nama="<?= htmlspecialchars((string)$r['nama'], ENT_QUOTES) ?>"
                     data-foto="<?= htmlspecialchars($foto, ENT_QUOTES) ?>"
                     data-barcode="<?= htmlspecialchars((string)$r['kode_barcode'], ENT_QUOTES) ?>">
                    <img src="<?= htmlspecialchars($foto) ?>" onerror="this.src=<?= htmlspecialchars(json_encode($placeholder), ENT_QUOTES) ?>" class="w-24 h-28 object-cover rounded-lg border-2 border-slate-700 mx-auto mb-3">
                    <div class="font-black text-white uppercase text-sm"><?= htmlspecialchars((string)$r['nama']) ?></div>
                    <div class="font-black text-rose-300 uppercase text-[10px] tracking-widest mt-1">WASIT</div>
                    <div class="bg-white rounded-lg p-2 inline-block mt-3"><canvas class="wasit-qr" data-val="<?= htmlspecialchars((string)$r['kode_barcode']) ?>"></canvas></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
const NAMA_KEJUARAAN = <?= json_encode(str_replace(["\r","\n"], " ", $nama_kejuaraan), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
const LOGO_KIRI = <?= json_encode($logo_penyelenggara, JSON_UNESCAPED_SLASHES) ?>;
const LOGO_KANAN = <?= json_encode($logo_kejuaraan, JSON_UNESCAPED_SLASHES) ?>;


function openImportCsv() {
    const m = document.getElementById('modalImportCsv');
    if (!m) return;
    m.classList.remove('hidden');
    m.classList.add('flex');
}
function closeImportCsv() {
    const m = document.getElementById('modalImportCsv');
    if (!m) return;
    m.classList.add('hidden');
    m.classList.remove('flex');
}

function openResetWasit() {
    const m = document.getElementById('modalResetWasit');
    const input = document.getElementById('resetWasitPhrase');
    const err = document.getElementById('resetWasitError');
    if (input) input.value = '';
    if (err) err.classList.add('hidden');
    m.classList.remove('hidden');
    m.classList.add('flex');
    setTimeout(() => input && input.focus(), 50);
}
function closeResetWasit() {
    const m = document.getElementById('modalResetWasit');
    m.classList.add('hidden');
    m.classList.remove('flex');
}
function validateResetWasit() {
    const input = document.getElementById('resetWasitPhrase');
    const err = document.getElementById('resetWasitError');
    if (!input || String(input.value || '').trim() !== 'RESET WASIT') {
        if (err) err.classList.remove('hidden');
        if (input) { input.focus(); input.select(); }
        return false;
    }
    return window.confirm('Yakin menghapus SELURUH master Wasit beserta foto dan barcode? Riwayat audit pertandingan lama tetap disimpan.');
}

function openForm() {
    document.getElementById('formTitle').textContent = 'TAMBAH WASIT';
    document.getElementById('wasitId').value = '';
    document.getElementById('wasitNama').value = '';
    document.getElementById('wasitTingkatan').value = '';
    document.getElementById('wasitAktif').checked = true;
    const m = document.getElementById('modalForm');
    m.classList.remove('hidden'); m.classList.add('flex');
}
function editWasit(d) {
    openForm();
    document.getElementById('formTitle').textContent = 'EDIT WASIT';
    document.getElementById('wasitId').value = d.id || '';
    document.getElementById('wasitNama').value = d.nama || '';
    document.getElementById('wasitTingkatan').value = d.tingkatan || '';
    document.getElementById('wasitAktif').checked = Number(d.status || 0) === 1;
}
function closeForm() {
    const m = document.getElementById('modalForm');
    m.classList.add('hidden'); m.classList.remove('flex');
}

function renderQr() {
    document.querySelectorAll('.wasit-qr').forEach(canvas => {
        if (canvas.dataset.rendered === '1') return;
        new QRious({element:canvas, value:canvas.dataset.val || '', size:88, level:'M'});
        canvas.dataset.rendered='1';
    });
}
function openCards() {
    const m = document.getElementById('modalCards');
    m.classList.remove('hidden'); m.classList.add('flex');
    setTimeout(renderQr, 20);
}
function closeCards() {
    const m = document.getElementById('modalCards');
    m.classList.add('hidden'); m.classList.remove('flex');
}
function filterWasit() {
    const q = String(document.getElementById('searchWasit').value || '').toLowerCase().trim();
    document.querySelectorAll('.wasit-row').forEach(row => {
        row.style.display = !q || String(row.dataset.search || '').includes(q) ? '' : 'none';
    });
}

function esc(s) {
    return String(s == null ? '' : s)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}
function printCards() {
    renderQr();
    const cards = document.querySelectorAll('.wasit-card-data');
    if (!cards.length) { alert('Belum ada data wasit.'); return; }

    let body = '';
    cards.forEach((card, index) => {
        if (index % 6 === 0) {
            body += `<div class="print-page">`;
        }
        const qr = card.querySelector('.wasit-qr');
        const qrImg = qr ? qr.toDataURL('image/png') : '';
        body += `
        <div class="id-card">
            <div class="card-header-wrapper">
                <img src="${esc(LOGO_KIRI)}" class="header-logo">
                <div class="header-text-container">
                    <div class="championship-name">${esc(NAMA_KEJUARAAN)}</div>
                    <div class="header-title">WASIT ID</div>
                </div>
                <img src="${esc(LOGO_KANAN)}" class="header-logo">
            </div>
            <img src="${esc(card.dataset.foto)}" class="photo">
            <div class="name">${esc(card.dataset.nama)}</div>
            <div class="role">WASIT</div>
            <div class="barcode"><img src="${qrImg}"></div>
        </div>`;

        if ((index + 1) % 6 === 0 || index === cards.length - 1) {
            body += `</div>`;
        }
    });

    const w = window.open('', '_blank', 'width=1100,height=800');
    if (!w) { alert('Popup diblokir browser. Izinkan popup untuk mencetak kartu.'); return; }
    w.document.write(`<!doctype html><html><head><title>Cetak ID Card Wasit</title><style>
        *{box-sizing:border-box}
        body{font-family:Arial,sans-serif;margin:0;padding:0;background:#fff}
        .print-page{
            width:297mm;height:210mm;padding:5mm;
            display:grid;
            grid-template-columns:repeat(3,65mm);
            grid-template-rows:repeat(2,96mm);
            column-gap:10mm;row-gap:8mm;
            justify-content:center;align-content:center;
            page-break-after:always;break-after:page;overflow:hidden
        }
        .print-page:last-child{page-break-after:auto;break-after:auto}
        .id-card{
            width:65mm;height:96mm;border:.5mm solid #111;border-radius:3mm;
            padding:4mm 4mm 3mm;text-align:center;page-break-inside:avoid;break-inside:avoid;
            background:#fff;overflow:hidden
        }
        .card-header-wrapper{
            display:flex;justify-content:space-between;align-items:center;
            border-bottom:.6mm solid #b91c1c;padding-bottom:2mm;margin-bottom:3mm
        }
        .header-logo{width:10mm;height:10mm;object-fit:contain}
        .header-text-container{flex:1;padding:0 1.5mm}
        .championship-name{font-size:7pt;font-weight:900;color:#111;text-transform:uppercase;line-height:1.15}
        .header-title{font-size:12pt;font-weight:900;color:#b91c1c;text-transform:uppercase;margin-top:1mm}
        .photo{
            width:27mm;height:31mm;object-fit:cover;border:.8mm solid #1e293b;
            margin-bottom:1.5mm;border-radius:1.5mm
        }
        .name{
            font-size:11pt;font-weight:900;text-transform:uppercase;margin:1mm 0;
            color:#111;line-height:1.05
        }
        .role{
            font-size:9pt;font-weight:bold;color:#b91c1c;text-transform:uppercase;
            margin:1mm 0 2mm
        }
        .barcode{width:100%;display:flex;justify-content:center;margin-top:1mm}
        .barcode img{width:20mm;height:20mm}
        @page{size:A4 landscape;margin:0}
        @media print{
            html,body{width:297mm;margin:0;padding:0}
            body{-webkit-print-color-adjust:exact;print-color-adjust:exact}
            .print-page{width:297mm;height:210mm}
            .id-card{width:65mm;height:96mm}
        }
    </style></head><body>${body}<script>
        window.onload=()=>setTimeout(()=>window.print(),250);
    <\/script></body></html>`);
    w.document.close();
}

const openBtn = document.getElementById('sidebar-open-btn');
const sidebar = document.getElementById('sidebar-container');
const backdrop = document.getElementById('sidebar-backdrop');
if (openBtn && sidebar && backdrop) {
    openBtn.addEventListener('click',()=>{sidebar.classList.remove('-translate-x-full');backdrop.classList.remove('hidden');});
    backdrop.addEventListener('click',()=>{sidebar.classList.add('-translate-x-full');backdrop.classList.add('hidden');});
}
</script>
</body>
</html>