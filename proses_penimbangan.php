<?php
// MassKenshi V84 - Proses Penimbangan Randori (Admin) Safe Guard
session_start();
require_once 'config.php';

class V84UserSafeException extends RuntimeException {}

function v84Back(string $message, string $type = 'gagal'): void {
    $_SESSION['notif_pesan'] = $message;
    $_SESSION['notif_tipe'] = $type;
    header('Location: penimbangan_randori.php');
    exit;
}

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    v84Back('Permintaan tidak diizinkan.');
}
$csrfSession = (string)($_SESSION['penimbangan_admin_csrf'] ?? '');
$csrfInput   = (string)($_POST['csrf_token'] ?? '');
if ($csrfSession === '' || $csrfInput === '' || !hash_equals($csrfSession, $csrfInput)) {
    http_response_code(419);
    v84Back('Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');
}

function v84Norm(string $s): string {
    $s = strtoupper(trim($s));
    $s = str_replace(['≤','≥','–','—','−','_', '/', '\\','(',')','[',']','{','}',',','.',':',';'], [' <= ',' >= ','-','-','-',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' '], $s);
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return trim($s);
}
function v84ParseRange(string $kategori): array {
    $raw = strtoupper(trim($kategori));
    $raw = str_replace([',','≤','≥','–','—','−'], ['.','<=','>=','-','-','-'], $raw);
    $out = ['min'=>null,'max'=>null,'min_inclusive'=>true,'max_inclusive'=>true];
    if (preg_match('/(>=|>)\s*(\d+(?:\.\d+)?)\s*(?:KG)?\s*-\s*(\d+(?:\.\d+)?)/u', $raw, $m)) {
        $out['min']=(float)$m[2]; $out['max']=(float)$m[3]; $out['min_inclusive']=($m[1]==='>='); return $out;
    }
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:KG)?\s*-\s*(\d+(?:\.\d+)?)/u', $raw, $m)) {
        $out['min']=(float)$m[1]; $out['max']=(float)$m[2]; return $out;
    }
    if (preg_match('/(<=|<)\s*(\d+(?:\.\d+)?)/u', $raw, $m)) {
        $out['max']=(float)$m[2]; $out['max_inclusive']=($m[1]==='<='); return $out;
    }
    if (preg_match('/(>=|>)\s*(\d+(?:\.\d+)?)/u', $raw, $m)) {
        $out['min']=(float)$m[2]; $out['min_inclusive']=($m[1]==='>='); return $out;
    }
    if (preg_match('/(\d+(?:\.\d+)?)\s*KG/u', $raw, $m)) $out['max']=(float)$m[1];
    return $out;
}
function v84AutoStatus(float $weight, string $category): string {
    if ($weight <= 0) return 'Belum Timbang';
    $r = v84ParseRange($category);
    if ($r['min'] === null && $r['max'] === null) return 'Belum Timbang';
    if ($r['min'] !== null) {
        $below = $r['min_inclusive'] ? ($weight < $r['min']) : ($weight <= $r['min']);
        if ($below) return 'Turun Kelas';
    }
    if ($r['max'] !== null) {
        $above = $r['max_inclusive'] ? ($weight > $r['max']) : ($weight >= $r['max']);
        if ($above) return 'Naik Kelas';
    }
    return 'Lulus';
}
function v84HasColumn(PDO $pdo, string $table, string $column): bool {
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) return $cache[$key];
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) return $cache[$key] = false;
    try {
        $st = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
        return $cache[$key] = (bool)$st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('MassKenshi V84 column check: ' . $e->getMessage());
        return $cache[$key] = false;
    }
}
function v84ClassLocked(PDO $pdo, int $classId): bool {
    if ($classId <= 0) return false;
    foreach (['hasil_drawing','pertandingan','rundown_detail','jadwal_pertandingan'] as $table) {
        if (!v84HasColumn($pdo, $table, 'kelas_id')) continue;
        try {
            $st = $pdo->prepare("SELECT 1 FROM `{$table}` WHERE kelas_id=? LIMIT 1");
            $st->execute([$classId]);
            if ($st->fetchColumn()) return true;
        } catch (Throwable $e) {
            error_log('MassKenshi V84 class lock ' . $table . ': ' . $e->getMessage());
        }
    }
    return false;
}
function v84ResolveCurrentClass(PDO $pdo, array $reg): array {
    $classId = (int)($reg['kelas_id'] ?? 0);
    if ($classId > 0) {
        $st = $pdo->prepare("SELECT id,nama_kategori,jenis_lomba,status_aktif FROM master_kelas WHERE id=? LIMIT 1");
        $st->execute([$classId]);
        $mk = $st->fetch(PDO::FETCH_ASSOC);
        if (!$mk) throw new V84UserSafeException('Referensi kelas tidak ditemukan di master_kelas.');
        if (strtolower(trim((string)$mk['jenis_lomba'])) !== 'randori') throw new V84UserSafeException('Pendaftaran ini bukan kelas Randori.');
        if ((int)$mk['status_aktif'] !== 1) throw new V84UserSafeException('Kelas Randori ini sedang nonaktif.');
        return $mk;
    }

    $norm = v84Norm((string)($reg['nama_kategori'] ?? ''));
    $st = $pdo->query("SELECT id,nama_kategori,jenis_lomba,status_aktif FROM master_kelas WHERE LOWER(TRIM(jenis_lomba))='randori'");
    $matches = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $mk) {
        if (v84Norm((string)$mk['nama_kategori']) === $norm) $matches[] = $mk;
    }
    if (count($matches) !== 1) throw new V84UserSafeException('Kelas legacy tidak dapat dipetakan secara unik. Perbaiki kelas_id pendaftaran terlebih dahulu.');
    if ((int)$matches[0]['status_aktif'] !== 1) throw new V84UserSafeException('Kelas Randori ini sedang nonaktif.');
    return $matches[0];
}
function v84SortedRandoriClasses(PDO $pdo, string $gender): array {
    $keyword = ($gender === 'putra' || $gender === 'l') ? '%putra%' : '%putri%';
    $st = $pdo->prepare("SELECT id,nama_kategori FROM master_kelas WHERE LOWER(TRIM(jenis_lomba))='randori' AND status_aktif=1 AND LOWER(nama_kategori) LIKE :gender");
    $st->execute([':gender' => $keyword]);
    $classes = $st->fetchAll(PDO::FETCH_ASSOC);
    usort($classes, static function(array $a, array $b): int {
        $ra = v84ParseRange((string)$a['nama_kategori']);
        $rb = v84ParseRange((string)$b['nama_kategori']);
        $amin = $ra['min'] === null ? -INF : (float)$ra['min'];
        $bmin = $rb['min'] === null ? -INF : (float)$rb['min'];
        if ($amin !== $bmin) return $amin <=> $bmin;
        $amax = $ra['max'] === null ? INF : (float)$ra['max'];
        $bmax = $rb['max'] === null ? INF : (float)$rb['max'];
        return $amax <=> $bmax;
    });
    return $classes;
}

$atletId = (int)($_POST['atlet_id'] ?? 0);
$pendaftaranId = (int)($_POST['pendaftaran_id'] ?? 0);
$weightText = str_replace(',', '.', trim((string)($_POST['berat_badan_aktual'] ?? '')));
$manualOverride = ((string)($_POST['status_manual_override'] ?? '0') === '1');
$statusInput = trim((string)($_POST['status_timbang'] ?? 'Belum Timbang'));
$allowedStatus = ['Belum Timbang','Lulus','Gagal','Naik Kelas','Turun Kelas'];

if ($atletId <= 0 || $pendaftaranId <= 0 || $weightText === '' || !is_numeric($weightText)) v84Back('Data penimbangan tidak lengkap.');
$weight = (float)$weightText;
if ($weight <= 0 || $weight > 300) v84Back('Berat badan aktual harus lebih dari 0 dan maksimal 300 kg.');
if ($manualOverride && !in_array($statusInput, $allowedStatus, true)) v84Back('Status timbang manual tidak valid.');

try {
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT pa.id,pa.atlet_id,COALESCE(pa.kelas_id,0) kelas_id,pa.nama_kategori,a.nama_lengkap,a.jenis_kelamin,a.status_timbang,a.berat_badan_aktual
                         FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id
                         WHERE pa.id=? AND pa.atlet_id=? LIMIT 1 FOR UPDATE");
    $st->execute([$pendaftaranId, $atletId]);
    $reg = $st->fetch(PDO::FETCH_ASSOC);
    if (!$reg) throw new V84UserSafeException('Pendaftaran atlet tidak ditemukan atau tidak sesuai.');

    $currentClass = v84ResolveCurrentClass($pdo, $reg);
    $currentClassId = (int)$currentClass['id'];
    $currentCategory = (string)$currentClass['nama_kategori'];
    if (v84ClassLocked($pdo, $currentClassId)) {
        throw new V84UserSafeException('Kelas sudah memiliki data Drawing/Jadwal/Pertandingan. Penimbangan dikunci untuk menjaga konsistensi hasil.');
    }

    $status = $manualOverride ? $statusInput : v84AutoStatus($weight, $currentCategory);
    if (!$manualOverride && $status === 'Belum Timbang') {
        throw new V84UserSafeException('Rentang berat kelas tidak dapat dibaca otomatis. Pilih status manual setelah memastikan kelas benar.');
    }

    $targetClass = null;
    if ($status === 'Naik Kelas' || $status === 'Turun Kelas') {
        $classes = v84SortedRandoriClasses($pdo, strtolower((string)$reg['jenis_kelamin']));
        $currentIndex = null;
        foreach ($classes as $i => $mk) {
            if ((int)$mk['id'] === $currentClassId) { $currentIndex = $i; break; }
        }
        if ($currentIndex !== null) {
            $targetIndex = $status === 'Naik Kelas' ? $currentIndex + 1 : $currentIndex - 1;
            if (isset($classes[$targetIndex])) $targetClass = $classes[$targetIndex];
        }
        if ($targetClass && v84ClassLocked($pdo, (int)$targetClass['id'])) {
            throw new V84UserSafeException('Kelas tujuan sudah memiliki data Drawing/Jadwal/Pertandingan sehingga pemindahan dibatalkan.');
        }
    }

    $up = $pdo->prepare("UPDATE atlet SET berat_badan_aktual=:berat,status_timbang=:status WHERE id=:id");
    $up->execute([':berat'=>$weight, ':status'=>$status, ':id'=>$atletId]);

    if ($targetClass) {
        $targetId = (int)$targetClass['id'];
        $targetName = (string)$targetClass['nama_kategori'];

        // Sinkronkan pendaftaran_atlet agar halaman admin dan drawing membaca kelas baru yang sama.
        $upPa = $pdo->prepare("UPDATE pendaftaran_atlet SET kelas_id=:kid,nama_kategori=:kat WHERE id=:pid AND atlet_id=:aid");
        $upPa->execute([':kid'=>$targetId, ':kat'=>$targetName, ':pid'=>$pendaftaranId, ':aid'=>$atletId]);

        // Sinkronkan pemetaan_by_name. kelas_id dipakai bila kolom tersedia; kategori tetap diperbarui untuk kompatibilitas modul lama.
        if (v84HasColumn($pdo, 'pemetaan_by_name', 'kelas_id')) {
            $upPbn = $pdo->prepare("UPDATE pemetaan_by_name SET kelas_id=:kid,kategori_tanding=:newkat WHERE atlet_id=:aid AND (kelas_id=:oldkid OR kategori_tanding=:oldkat)");
            $upPbn->execute([':kid'=>$targetId, ':newkat'=>$targetName, ':aid'=>$atletId, ':oldkid'=>$currentClassId, ':oldkat'=>$currentCategory]);
        } else {
            $upPbn = $pdo->prepare("UPDATE pemetaan_by_name SET kategori_tanding=:newkat WHERE atlet_id=:aid AND kategori_tanding=:oldkat");
            $upPbn->execute([':newkat'=>$targetName, ':aid'=>$atletId, ':oldkat'=>$currentCategory]);
        }
        $extra = ' Atlet dipindahkan otomatis ke kelas ' . $targetName . '.';
    } elseif ($status === 'Naik Kelas' || $status === 'Turun Kelas') {
        $extra = ' Batas kelas maksimal/minimal tercapai; atlet tetap di kelas asal.';
    } elseif ($status === 'Gagal') {
        $extra = ' Atlet ditandai GAGAL dan akan terfilter dari drawing yang mensyaratkan status Lulus.';
    } else {
        $extra = '';
    }

    $pdo->commit();
    if ($manualOverride) error_log('MassKenshi V84 manual timbang override admin atlet_id='.$atletId.' status='.$status.' berat='.$weight);
    v84Back('Penimbangan Tersimpan! ' . number_format($weight,1,',','.') . ' kg — ' . $status . '.' . $extra, 'sukses');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('MassKenshi V84 proses_penimbangan: ' . $e->getMessage());
    $safe = $e instanceof V84UserSafeException ? $e->getMessage() : 'Gagal memproses penimbangan. Tidak ada perubahan sebagian yang dipertahankan.';
    v84Back($safe, 'gagal');
}
