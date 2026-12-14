<?php
/**
 * MassKenshi V5.02B B4.4D.2B - Formulir dengan kuota terpisah.
 * Ganti nama file menjadi konfigurasi_kelas_event.php saat pemasangan.
 * Tidak mengubah skema DB atau modul drawing.
 */
require_once __DIR__ . '/auth_event.php';

function b44d_h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function b44d_flash(string $kind, string $text): void { $_SESSION['b44d_flash'] = [$kind, $text]; }
function b44d_int($raw, int $min, int $max, string $label): ?int {
    if ($raw === '' || $raw === null) return null;
    $x = filter_var($raw, FILTER_VALIDATE_INT);
    if ($x === false || $x < $min || $x > $max) throw new RuntimeException($label . ' harus antara ' . $min . '–' . $max . '.');
    return (int)$x;
}
function b44d_dec($raw, string $label): ?string {
    if ($raw === '' || $raw === null) return null;
    $s = trim((string)$raw);
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/D', $s) || (float)$s <= 0) throw new RuntimeException($label . ' harus angka positif dengan titik desimal.');
    return $s;
}
function b44d_text($raw, int $max, string $label): ?string {
    $s = trim((string)($raw ?? ''));
    if (strlen($s) > $max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $s)) throw new RuntimeException($label . ' tidak valid.');
    return $s === '' ? null : $s;
}

$q = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mk_event_kelas_config' AND COLUMN_NAME='kuota_pendaftar'");
if ((int)$q->fetchColumn() !== 1) {
    http_response_code(503);
    exit('Kolom kuota_pendaftar belum tersedia. Jalankan B4.4D.2A terlebih dahulu.');
}

$eventId = (int)$mkEventId;
$event = $mkEventUser;
$canEdit = ($event['role'] ?? '') === 'admin_event' && ($event['event_status'] ?? '') === 'persiapan';
if (!isset($_SESSION['b44d_csrf'])) $_SESSION['b44d_csrf'] = bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['b44d_csrf'];
$formatOptions = [
    '' => 'Belum ditentukan',
    'single_elimination' => 'Sistem gugur',
    'double_elimination' => 'Double elimination',
    'round_robin' => 'Semua bertemu (round robin)',
    'pool_final' => 'Pool lalu final',
    'lainnya' => 'Sistem lainnya'
];
$bentukOptions = ['' => 'Belum ditentukan', 'perorangan'=>'Perorangan', 'berpasangan'=>'Berpasangan (2 atlet)', 'beregu'=>'Beregu', 'lainnya'=>'Lainnya'];
$metodeOptions = [
    '' => 'Belum ditentukan',
    'nilai_juri_embu' => 'Embu — penjumlahan nilai juri',
    'keputusan_wasit_randori' => 'Randori — keputusan wasit / poin',
    'penilaian_festival' => 'Festival — penilaian khusus',
    'lainnya' => 'Metode lain (jelaskan di catatan)'
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!$canEdit) throw new RuntimeException('Hanya Admin Event pada status persiapan yang dapat mengubah konfigurasi.');
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Token keamanan tidak valid.');
        if (($_POST['action'] ?? '') !== 'save') throw new RuntimeException('Aksi tidak dikenal.');
        $id = filter_var($_POST['kelas_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) throw new RuntimeException('ID kelas tidak valid.');
        $bentuk = (string)($_POST['bentuk_embu'] ?? '');
        $format = (string)($_POST['format_bagan'] ?? '');
        if (!array_key_exists($bentuk, $bentukOptions) || !array_key_exists($format, $formatOptions)) throw new RuntimeException('Pilihan bentuk atau sistem pertandingan tidak valid.');
        $jumlah = b44d_int($_POST['jumlah_peserta'] ?? '', 1, 1000, 'Atlet dalam satu entri');
        $kuota = b44d_int($_POST['kuota_pendaftar'] ?? '', 1, 100000, 'Kuota pendaftaran kelas');
        $usiaMin = b44d_int($_POST['usia_min'] ?? '', 0, 120, 'Usia minimum');
        $usiaMax = b44d_int($_POST['usia_max'] ?? '', 0, 120, 'Usia maksimum');
        if ($usiaMin !== null && $usiaMax !== null && $usiaMin > $usiaMax) throw new RuntimeException('Usia minimum tidak boleh melebihi usia maksimum.');
        $beratMin = b44d_dec($_POST['berat_min'] ?? '', 'Berat minimum');
        $beratMax = b44d_dec($_POST['berat_max'] ?? '', 'Berat maksimum');
        if ($beratMin !== null && $beratMax !== null && (float)$beratMin > (float)$beratMax) throw new RuntimeException('Berat minimum tidak boleh melebihi berat maksimum.');
        $menit = b44d_int($_POST['durasi_menit'] ?? '', 0, 1440, 'Durasi menit');
        $detik = b44d_int($_POST['durasi_sisa_detik'] ?? '', 0, 59, 'Sisa detik');
        if (($menit === null) xor ($detik === null)) throw new RuntimeException('Isi menit dan detik sekaligus, atau kosongkan keduanya.');
        $durasi = ($menit === null) ? null : $menit * 60 + $detik;
        if ($durasi !== null && ($durasi < 1 || $durasi > 86400)) throw new RuntimeException('Durasi harus 1–86.400 detik.');
        $metodePilihan = (string)($_POST['metode_pilihan'] ?? '');
        $metodeLama = (string)($_POST['metode_lama'] ?? '');
        if ($metodePilihan === '__legacy__') {
            // Preserves old values (e.g. "120") rather than silently overwriting them.
            $metode = b44d_text($metodeLama, 100, 'Metode lama');
        } else {
            if (!array_key_exists($metodePilihan, $metodeOptions)) throw new RuntimeException('Pilihan metode penilaian tidak dikenal.');
            $metode = $metodePilihan === '' ? null : $metodePilihan;
        }
        $catatan = b44d_text($_POST['catatan'] ?? '', 3000, 'Catatan');
        $pdo->beginTransaction();
        $q = $pdo->prepare('SELECT id, jenis, is_active FROM mk_event_kelas WHERE id=? AND event_id=? LIMIT 1 FOR UPDATE');
        $q->execute([(int)$id, $eventId]);
        $kelas = $q->fetch(PDO::FETCH_ASSOC);
        if (!$kelas || (int)$kelas['is_active'] !== 1) throw new RuntimeException('Kelas tidak tersedia atau bukan milik kejuaraan ini.');
        $jenis = (string)$kelas['jenis'];
        if ($jenis !== 'embu' && $bentuk !== '') throw new RuntimeException('Bentuk Embu hanya untuk kelas Embu.');
        if ($jenis !== 'randori' && ($beratMin !== null || $beratMax !== null)) throw new RuntimeException('Berat badan hanya untuk Randori.');
        if ($jenis === 'embu' && $bentuk === 'berpasangan' && $jumlah !== null && $jumlah !== 2) throw new RuntimeException('Embu berpasangan harus berisi 2 atlet per entri.');
        if ($jenis === 'randori' && $jumlah !== null && $jumlah !== 1) throw new RuntimeException('Randori perorangan harus 1 atlet per entri. Jumlah peserta yang mendaftar adalah nilai berbeda.');
        $allowedMethod = ['embu'=>['', 'nilai_juri_embu', 'lainnya'], 'randori'=>['', 'keputusan_wasit_randori', 'lainnya'], 'festival'=>['', 'penilaian_festival', 'lainnya']];
        if ($metodePilihan !== '__legacy__' && !in_array($metodePilihan, $allowedMethod[$jenis] ?? [''], true)) throw new RuntimeException('Metode penilaian tidak sesuai jenis kelas.');
        if ($metodePilihan === '__legacy__') {
            $old = $pdo->prepare('SELECT metode_penilaian FROM mk_event_kelas_config WHERE kelas_id=? LIMIT 1 FOR UPDATE');
            $old->execute([(int)$id]);
            $oldMethod = $old->fetchColumn();
            if ($oldMethod === false || (string)$oldMethod !== $metodeLama || array_key_exists((string)$oldMethod, $metodeOptions)) {
                throw new RuntimeException('Pilihan metode lama sudah berubah. Muat ulang formulir.');
            }
            $metode = (string)$oldMethod;
        }
        $q = $pdo->prepare('INSERT INTO mk_event_kelas_config (kelas_id,bentuk_embu,jumlah_peserta,kuota_pendaftar,usia_min,usia_max,berat_min,berat_max,format_bagan,durasi_detik,metode_penilaian,catatan) VALUES (?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE bentuk_embu=VALUES(bentuk_embu),jumlah_peserta=VALUES(jumlah_peserta),kuota_pendaftar=VALUES(kuota_pendaftar),usia_min=VALUES(usia_min),usia_max=VALUES(usia_max),berat_min=VALUES(berat_min),berat_max=VALUES(berat_max),format_bagan=VALUES(format_bagan),durasi_detik=VALUES(durasi_detik),metode_penilaian=VALUES(metode_penilaian),catatan=VALUES(catatan)');
        $q->execute([(int)$id,$bentuk ?: null,$jumlah,$kuota,$usiaMin,$usiaMax,$beratMin,$beratMax,$format ?: null,$durasi,$metode,$catatan]);
        $pdo->commit();
        b44d_flash('success', 'Konfigurasi berhasil disimpan. Drawing tetap terkunci.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException) {
            error_log('[MK B4.4D.2B] PDO ' . $e->getCode());
            b44d_flash('error', 'Gagal menyimpan konfigurasi. Periksa log PHP.');
        } else b44d_flash('error', $e->getMessage());
    }
    header('Location: konfigurasi_kelas_event.php');
    exit;
}

$classes = [];
$error = '';
try {
    $q = $pdo->prepare('SELECT k.id,k.kode_kelas,k.nama_kelas,k.jenis,k.status,k.is_active,c.id AS config_id,c.bentuk_embu,c.jumlah_peserta,c.kuota_pendaftar,c.usia_min,c.usia_max,c.berat_min,c.berat_max,c.format_bagan,c.durasi_detik,c.metode_penilaian,c.catatan FROM mk_event_kelas k LEFT JOIN mk_event_kelas_config c ON c.kelas_id=k.id WHERE k.event_id=? ORDER BY k.is_active DESC,k.jenis,k.nama_kelas,k.id');
    $q->execute([$eventId]);
    $classes = $q->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { error_log('[MK B4.4D.2B] read failed'); $error='Data kelas belum dapat dibaca.'; }
$flash = $_SESSION['b44d_flash'] ?? null;
unset($_SESSION['b44d_flash']);
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Konfigurasi Kelas | MassKenshi B4.4D</title>
<style>
*{box-sizing:border-box}body{background:#0b1220;color:#e2e8f0;font:15px Arial,sans-serif;margin:0;padding:22px}.wrap{max-width:1100px;margin:auto}h1{margin-bottom:6px}h2{margin:0 0 6px}a{color:#5eead4}.card{background:#172338;border:1px solid #334155;border-radius:13px;margin:16px 0;padding:23px}.muted,.help{color:#a5b4c8;font-size:13px;line-height:1.55}.help{margin:5px 0 0}.notice{padding:13px;border:1px solid #475569;background:#101a2b;border-radius:8px;margin:14px 0}.good{color:#34d399}.warn{color:#fbbf24}.bad{color:#fca5a5}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(205px,1fr));gap:16px}label{font-size:13px;font-weight:bold;display:block;margin:12px 0 6px}input,select,textarea{width:100%;background:#0b1220;color:#e2e8f0;border:1px solid #52647d;border-radius:8px;padding:11px;font:inherit}textarea{min-height:90px}input:focus,select:focus,textarea:focus{outline:2px solid #0d9488}.pill{display:inline-block;padding:7px 11px;background:#304159;border-radius:20px;font-size:12px}.head{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}button{background:#0d9488;color:white;border:0;border-radius:8px;padding:12px 20px;font-weight:bold;cursor:pointer}button:hover{background:#0f766e}.duration{display:flex;gap:10px;align-items:center}.duration>div{flex:1}.duration small{display:block;margin:3px 0;color:#a5b4c8}.divider{height:1px;background:#334155;margin:20px 0}.readonly{opacity:.8}@media(max-width:600px){body{padding:10px}.card{padding:15px}}
</style></head><body><div class="wrap">
<p><a href="kelas_event.php">← Manajemen Kelas</a></p><h1>Konfigurasi Teknis Kelas</h1><p class="muted">MassKenshi V5.02B — B4.4D.2B · Kuota pendaftaran terpisah dari atlet per tim</p>
<?php if ($flash): ?><div class="notice <?= $flash[0] === 'success' ? 'good' : 'bad' ?>"><?= b44d_h($flash[1]) ?></div><?php endif; ?>
<?php if ($error): ?><div class="notice bad"><?= b44d_h($error) ?></div><?php endif; ?>
<section class="card"><h2><?= b44d_h($event['event_name']) ?></h2><p>Kode: <strong><?= b44d_h($event['event_code']) ?></strong> · Event ID: <strong><?= $eventId ?></strong></p><p class="muted">Admin: <?= b44d_h($event['nama_lengkap']) ?> · Status: <?= b44d_h($event['event_status']) ?></p><div class="notice warn">Konfigurasi dalam tahap persiapan. Penyimpanan tidak mengaktifkan Drawing, jadwal, maupun penilaian.</div></section>
<?php foreach ($classes as $kelas):
$jenis = (string)$kelas['jenis'];
$editable = $canEdit && (int)$kelas['is_active'] === 1;
$durasi = $kelas['durasi_detik'] === null ? null : (int)$kelas['durasi_detik'];
$metode = (string)($kelas['metode_penilaian'] ?? '');
$legacy = $metode !== '' && !array_key_exists($metode, $metodeOptions);
$selectedMethod = $legacy ? '__legacy__' : $metode;
$allowed = ['embu'=>['','nilai_juri_embu','lainnya'], 'randori'=>['','keputusan_wasit_randori','lainnya'], 'festival'=>['','penilaian_festival','lainnya']];
?>
<section class="card"><div class="head"><div><h2><?= b44d_h($kelas['nama_kelas']) ?></h2><p class="muted"><?= b44d_h($kelas['kode_kelas']) ?> · <?= b44d_h(ucfirst($jenis)) ?></p></div><span class="pill"><?= $kelas['config_id'] ? 'Konfigurasi tersimpan' : 'Belum dikonfigurasi' ?></span></div>
<?php if (!$editable): ?><p class="warn">Mode baca saja: kelas nonaktif atau kejuaraan bukan status persiapan.</p><?php else: ?>
<form method="post"><input type="hidden" name="csrf" value="<?= b44d_h($csrf) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="kelas_id" value="<?= (int)$kelas['id'] ?>">
<div class="grid">
<?php if ($jenis === 'embu'): ?><div><label>Bentuk Embu</label><select name="bentuk_embu"><?php foreach ($bentukOptions as $v=>$lbl): ?><option value="<?= b44d_h($v) ?>" <?= ($kelas['bentuk_embu'] ?? '') === $v ? 'selected' : '' ?>><?= b44d_h($lbl) ?></option><?php endforeach; ?></select><p class="help">Contoh: Berpasangan berarti satu entri terdiri dari dua atlet.</p></div><?php else: ?><input type="hidden" name="bentuk_embu" value=""><?php endif; ?>
<div><label>Jumlah Atlet dalam Satu Peserta/Tim</label><input type="number" name="jumlah_peserta" min="1" max="1000" value="<?= b44d_h($kelas['jumlah_peserta']) ?>"><p class="help">Bukan jumlah pendaftar. Embu berpasangan = 2; Randori perorangan = 1. Boleh kosong jika belum diketahui.</p></div>
<div><label>Kuota Maksimum Pendaftar Kelas</label><input type="number" name="kuota_pendaftar" min="1" max="100000" value="<?= b44d_h($kelas['kuota_pendaftar']) ?>" placeholder="Kosong = belum ditetapkan"><p class="help">Jumlah maksimum entri/tim yang boleh mendaftar di kelas ini, BUKAN jumlah atlet per tim. Contoh: 16 pasangan Embu = 16 entri (32 atlet). Kuota kosong berarti belum ditentukan, BUKAN otomatis tanpa batas.</p></div>
<div><label>Usia Minimum (tahun)</label><input type="number" name="usia_min" min="0" max="120" value="<?= b44d_h($kelas['usia_min']) ?>"><p class="help">Usia termuda yang boleh mendaftar. Kosongkan jika belum ditetapkan.</p></div>
<div><label>Usia Maksimum (tahun)</label><input type="number" name="usia_max" min="0" max="120" value="<?= b44d_h($kelas['usia_max']) ?>"><p class="help">Usia tertua yang boleh mendaftar. Perhitungan berdasarkan tanggal acuan akan diatur kemudian.</p></div>
<?php if ($jenis === 'randori'): ?>
<div><label>Berat Minimum (kg)</label><input type="number" name="berat_min" min="0.01" step="0.01" value="<?= b44d_h($kelas['berat_min']) ?>"><p class="help">Ambang berat bawah, jika digunakan pada kelas ini.</p></div>
<div><label>Berat Maksimum (kg)</label><input type="number" name="berat_max" min="0.01" step="0.01" value="<?= b44d_h($kelas['berat_max']) ?>"><p class="help">Ambang berat atas. Gunakan satuan kilogram.</p></div>
<?php else: ?><input type="hidden" name="berat_min" value=""><input type="hidden" name="berat_max" value=""><?php endif; ?>
<div><label>Sistem Pertandingan / Bagan</label><select name="format_bagan"><?php foreach ($formatOptions as $v=>$lbl): ?><option value="<?= b44d_h($v) ?>" <?= ($kelas['format_bagan'] ?? '') === $v ? 'selected' : '' ?>><?= b44d_h($lbl) ?></option><?php endforeach; ?></select><p class="help">Contoh: Double elimination. Pilihan ini belum menjalankan drawing.</p></div>
<div><label>Durasi Pertandingan/Tampil</label><div class="duration"><div><input name="durasi_menit" type="number" min="0" max="1440" value="<?= $durasi === null ? '' : intdiv($durasi,60) ?>"><small>Menit</small></div><div><input name="durasi_sisa_detik" type="number" min="0" max="59" value="<?= $durasi === null ? '' : $durasi % 60 ?>"><small>Detik</small></div></div><p class="help">Contoh 2 menit 0 detik = 120 detik. Ini durasi tampil/bertanding, bukan alokasi slot jadwal court.</p></div>
<div><label>Metode Penilaian</label><select name="metode_pilihan">
<?php foreach ($metodeOptions as $v=>$lbl): ?><?php if (in_array($v,$allowed[$jenis] ?? [''],true)): ?><option value="<?= b44d_h($v) ?>" <?= $selectedMethod === $v ? 'selected' : '' ?>><?= b44d_h($lbl) ?></option><?php endif; ?><?php endforeach; ?>
<?php if ($legacy): ?><option value="__legacy__" selected>Pertahankan isian lama: <?= b44d_h($metode) ?></option><?php endif; ?>
</select><input type="hidden" name="metode_lama" value="<?= b44d_h($metode) ?>"><p class="help">Pilih cara pemberian nilai, bukan angka hasil. Jika metode khusus, jelaskan melalui Catatan Teknis.</p><?php if ($legacy): ?><p class="warn">Isian lama disimpan apa adanya sampai Anda menggantinya. Angka seperti "120" bukan nama metode penilaian.</p><?php endif; ?></div>
</div>
<label>Catatan Teknis (opsional)</label><textarea name="catatan" maxlength="3000" placeholder="Tuliskan aturan atau metode khusus yang belum tersedia"><?= b44d_h($kelas['catatan']) ?></textarea>
<p class="muted">Kuota dan jumlah atlet per entri adalah dua parameter berbeda. Pengisian kuota belum otomatis membatasi pendaftaran peserta; integrasi modul pendaftaran akan dikerjakan kemudian.</p><button type="submit">Simpan Konfigurasi</button></form>
<?php endif; ?></section>
<?php endforeach; ?>
<?php if (!$classes): ?><section class="card">Belum ada kelas dalam event ini.</section><?php endif; ?>
<section class="card"><h3>Perlindungan Data</h3><p class="muted">File ini hanya menggunakan tabel <code>mk_event_kelas</code> dan <code>mk_event_kelas_config</code>. Setiap kelas harus termasuk Event ID sesi. Tidak mengubah Drawing, data historis PORPROV 2026, ataupun struktur database.</p></section>
</div></body></html>
