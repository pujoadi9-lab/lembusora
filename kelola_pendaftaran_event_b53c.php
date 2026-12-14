<?php
/**
 * MassKenshi V5.02B - B5.3C.1
 * Kelola draft pendaftaran pada event login: edit anggota/nama tim dan nonaktifkan.
 * Tidak mengubah status verifikasi menjadi sah dan tidak mengaktifkan Drawing.
 * TIDAK mengubah tabel legacy, konfigurasi, atau database structure.
 */
require_once __DIR__ . '/auth_event.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');

function b53c_h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function b53c_id($v): int {
    if (!is_scalar($v) || !ctype_digit((string)$v)) return 0;
    $n = (int)$v;
    return $n > 0 ? $n : 0;
}
function b53c_fail(string $message): void { throw new RuntimeException($message); }

if (!isset($pdo) || !($pdo instanceof PDO) || !isset($mkEventId, $mkEventUser) || (int)$mkEventId < 1) {
    http_response_code(403); exit('Sesi Event Admin tidak valid.');
}
$eventId = (int)$mkEventId;
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$canEdit = ($mkEventUser['role'] ?? '') === 'admin_event'
        && ($mkEventUser['event_status'] ?? '') === 'persiapan';
if (empty($_SESSION['b53c_csrf'])) $_SESSION['b53c_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['b53c_csrf'];
$message = (string)($_SESSION['b53c_message'] ?? ''); unset($_SESSION['b53c_message']);
$error = '';

function b53c_lock_registration(PDO $pdo, int $eventId, int $registrationId): array {
    // Lock the class first, same order as B5.3B registration, to serialize against registrations in same class.
    $s = $pdo->prepare('SELECT kelas_id FROM mk_event_pendaftaran WHERE id=? AND event_id=?');
    $s->execute([$registrationId, $eventId]);
    $classId = (int)$s->fetchColumn();
    if ($classId < 1) b53c_fail('Entri pendaftaran tidak ditemukan pada event ini.');
    $s = $pdo->prepare('SELECT k.id, k.nama_kelas, k.jenis, k.jenis_kelamin, k.is_active, k.status, c.jumlah_peserta FROM mk_event_kelas k LEFT JOIN mk_event_kelas_config c ON c.kelas_id=k.id WHERE k.id=? AND k.event_id=? FOR UPDATE');
    $s->execute([$classId, $eventId]);
    $class = $s->fetch(PDO::FETCH_ASSOC);
    if (!$class) b53c_fail('Kelas untuk pendaftaran ini tidak ditemukan.');
    $s = $pdo->prepare('SELECT id, event_id, kelas_id, kontingen_id, nama_tim, status_verifikasi, is_active FROM mk_event_pendaftaran WHERE id=? AND event_id=? FOR UPDATE');
    $s->execute([$registrationId, $eventId]);
    $registration = $s->fetch(PDO::FETCH_ASSOC);
    if (!$registration || (int)$registration['kelas_id'] !== $classId) b53c_fail('Data pendaftaran berubah. Ulangi dari halaman daftar.');
    if ((int)$registration['is_active'] !== 1 || $registration['status_verifikasi'] !== 'draft') {
        b53c_fail('Hanya entri aktif berstatus draft yang dapat diubah atau dinonaktifkan.');
    }
    return [$registration, $class];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (!$canEdit) b53c_fail('Hanya Admin Event dengan event berstatus persiapan yang dapat mengubah draft.');
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) b53c_fail('Token keamanan tidak valid.');
        $regId = b53c_id($_POST['pendaftaran_id'] ?? null);
        if ($regId < 1) b53c_fail('ID pendaftaran tidak valid.');
        $action = (string)($_POST['action'] ?? '');
        if (!in_array($action, ['edit_draft', 'nonaktifkan_draft'], true)) b53c_fail('Aksi tidak valid.');
        $pdo->beginTransaction();
        [$registration, $class] = b53c_lock_registration($pdo, $eventId, $regId);
        if ($action === 'nonaktifkan_draft') {
            $s = $pdo->prepare('UPDATE mk_event_pendaftaran SET is_active=0 WHERE id=? AND event_id=? AND status_verifikasi=? AND is_active=1');
            $s->execute([$regId, $eventId, 'draft']);
            if ($s->rowCount() !== 1) b53c_fail('Status pendaftaran berubah. Tidak ada data dinonaktifkan.');
            // Preserve member records as audit trail; no hard DELETE.
            $pdo->commit();
            $_SESSION['b53c_message'] = 'Entri draft telah dinonaktifkan. Anggota tetap tersimpan sebagai jejak data.';
        } else {
            $name = trim((string)($_POST['nama_tim'] ?? ''));
            if (strlen($name) > 200 || preg_match('/[\x00-\x1F\x7F]/', $name)) b53c_fail('Nama tim/pasangan tidak valid.');
            $rawIds = $_POST['atlet_ids'] ?? [];
            if (!is_array($rawIds) || !$rawIds || count($rawIds) > 30) b53c_fail('Pilih atlet sesuai jumlah anggota pada kelas.');
            $ids = [];
            foreach ($rawIds as $value) {
                $id = b53c_id($value);
                if (!$id) b53c_fail('Terdapat ID atlet tidak valid.');
                $ids[] = $id;
            }
            if (count($ids) !== count(array_unique($ids))) b53c_fail('Atlet tidak boleh dipilih dua kali.');
            sort($ids, SORT_NUMERIC);
            $required = (int)($class['jumlah_peserta'] ?? 0);
            if ($required < 1 || $required > 30 || count($ids) !== $required) {
                b53c_fail('Jumlah atlet harus tepat sesuai konfigurasi kelas (' . $required . ').');
            }
            if ($class['jenis'] === 'randori' && $required !== 1) b53c_fail('Randori perorangan memerlukan satu atlet per entri.');
            $s = $pdo->prepare('SELECT id FROM mk_event_kontingen WHERE id=? AND event_id=? AND is_active=1');
            $s->execute([(int)$registration['kontingen_id'], $eventId]);
            if (!$s->fetchColumn()) b53c_fail('Kontingen sudah tidak aktif.');
            $holders = implode(',', array_fill(0, count($ids), '?'));
            $s = $pdo->prepare("SELECT id, jenis_kelamin FROM mk_event_atlet WHERE event_id=? AND kontingen_id=? AND is_active=1 AND id IN ($holders)");
            $s->execute(array_merge([$eventId, (int)$registration['kontingen_id']], $ids));
            $athletes = $s->fetchAll(PDO::FETCH_ASSOC);
            if (count($athletes) !== $required) b53c_fail('Atlet harus aktif dan berasal dari event serta kontingen yang sama.');
            $sex = strtolower(trim((string)($class['jenis_kelamin'] ?? '')));
            if ($sex === 'putra' || $sex === 'putri') {
                $expected = $sex === 'putri' ? 'P' : 'L';
                foreach ($athletes as $a) {
                    if (strtoupper(trim((string)$a['jenis_kelamin'])) !== $expected) b53c_fail('Jenis kelamin atlet tidak sesuai kelas.');
                }
            }
            $s = $pdo->prepare("SELECT a.atlet_id FROM mk_event_pendaftaran_anggota a JOIN mk_event_pendaftaran p ON p.id=a.pendaftaran_id WHERE p.event_id=? AND p.kelas_id=? AND p.is_active=1 AND p.id<>? AND a.atlet_id IN ($holders) LIMIT 1");
            $s->execute(array_merge([$eventId, (int)$registration['kelas_id'], $regId], $ids));
            if ($s->fetchColumn()) b53c_fail('Salah satu atlet sudah terdaftar di entri lain pada kelas ini.');
            // Draft-only edit. Replace member links atomically; do not change event/class/contingent.
            $s = $pdo->prepare('DELETE FROM mk_event_pendaftaran_anggota WHERE pendaftaran_id=?');
            $s->execute([$regId]);
            $s = $pdo->prepare('INSERT INTO mk_event_pendaftaran_anggota (pendaftaran_id,event_id,kontingen_id,atlet_id,urutan) VALUES (?,?,?,?,?)');
            foreach ($ids as $i => $athleteId) {
                $s->execute([$regId, $eventId, (int)$registration['kontingen_id'], $athleteId, $i+1]);
            }
            $s = $pdo->prepare("UPDATE mk_event_pendaftaran SET nama_tim=? WHERE id=? AND event_id=? AND is_active=1 AND status_verifikasi='draft'");
            $s->execute([$name !== '' ? $name : null, $regId, $eventId]);
            $pdo->commit();
            $_SESSION['b53c_message'] = 'Perubahan draft tersimpan. Status tetap draft; belum terverifikasi.';
        }
        header('Location: kelola_pendaftaran_event_b53c.php', true, 303); exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof RuntimeException) $error = $e->getMessage();
        else { error_log('[MassKenshi B5.3C] ' . $e->getMessage()); $error = 'Perubahan gagal. Hubungi administrator untuk memeriksa log server.'; }
    }
}

$records = []; $editing = null; $available = []; $selected = [];
try {
    $s = $pdo->prepare("SELECT p.id, p.kelas_id, p.kontingen_id, p.nama_tim, p.status_verifikasi, k.nama_kelas, k.jenis, c.jumlah_peserta, t.nama_kontingen,
         GROUP_CONCAT(a.nama_lengkap ORDER BY m.urutan SEPARATOR ', ') AS daftar_atlet
         FROM mk_event_pendaftaran p
         JOIN mk_event_kelas k ON k.id=p.kelas_id AND k.event_id=p.event_id
         JOIN mk_event_kontingen t ON t.id=p.kontingen_id AND t.event_id=p.event_id
         LEFT JOIN mk_event_kelas_config c ON c.kelas_id=k.id
         LEFT JOIN mk_event_pendaftaran_anggota m ON m.pendaftaran_id=p.id AND m.event_id=p.event_id AND m.kontingen_id=p.kontingen_id
         LEFT JOIN mk_event_atlet a ON a.id=m.atlet_id AND a.event_id=p.event_id AND a.kontingen_id=p.kontingen_id
         WHERE p.event_id=? AND p.is_active=1
         GROUP BY p.id, p.kelas_id, p.kontingen_id, p.nama_tim, p.status_verifikasi, k.nama_kelas, k.jenis, c.jumlah_peserta, t.nama_kontingen
         ORDER BY p.id DESC LIMIT 200");
    $s->execute([$eventId]); $records = $s->fetchAll(PDO::FETCH_ASSOC);
    $editId = b53c_id($_GET['edit'] ?? null);
    if ($editId) {
        foreach ($records as $record) if ((int)$record['id'] === $editId && $record['status_verifikasi'] === 'draft') $editing = $record;
        if ($editing && $canEdit) {
            $s = $pdo->prepare('SELECT id, nama_lengkap, jenis_kelamin FROM mk_event_atlet WHERE event_id=? AND kontingen_id=? AND is_active=1 ORDER BY nama_lengkap');
            $s->execute([$eventId, (int)$editing['kontingen_id']]); $available = $s->fetchAll(PDO::FETCH_ASSOC);
            $s = $pdo->prepare('SELECT atlet_id FROM mk_event_pendaftaran_anggota WHERE pendaftaran_id=? AND event_id=? AND kontingen_id=?');
            $s->execute([$editId, $eventId, (int)$editing['kontingen_id']]);
            $selected = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
        }
    }
} catch (Throwable $e) {
    error_log('[MassKenshi B5.3C read] ' . $e->getMessage());
    $error = 'Daftar belum dapat dibaca. Periksa tabel dan struktur B5.2D.2.';
}
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>MassKenshi B5.3C — Kelola Draft</title>
<style>
:root{color-scheme:dark}*{box-sizing:border-box}body{margin:0;background:#090f1e;color:#edf4ff;font:15px/1.6 system-ui,Arial,sans-serif}main{max-width:1150px;margin:28px auto;padding:0 16px}h1{font-size:clamp(26px,4vw,38px);margin:8px 0}h2{font-size:21px;margin:0 0 10px}.sub{color:#acc3df}.card{background:#18253b;border:1px solid #344963;border-radius:15px;padding:23px;margin:16px 0}.hero{border-left:5px solid #24d0ac}a{color:#41dfca}.warn{color:#ffd47a}.ok{color:#36e2a5}.err{color:#ff929e}.banner{border:1px solid #52647c;padding:12px;border-radius:10px;margin:12px 0}.tablewrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:760px}th,td{padding:12px 9px;border-bottom:1px solid #34445d;text-align:left;vertical-align:top}th{color:#adc4e3}label{display:block;margin:12px 0 6px;font-weight:650}input[type=text]{font:inherit;width:100%;border:1px solid #4a5e78;border-radius:8px;padding:11px;background:#0d192c;color:#fff}.athletes{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.athletes label{margin:0;padding:12px;border:1px solid #3d4f66;border-radius:9px;background:#0e1a2d;font-weight:500}input[type=checkbox]{accent-color:#23d0ab}button,.linkbutton{display:inline-block;border:0;border-radius:9px;padding:10px 14px;background:#d83c58;color:#fff;font:inherit;font-weight:700;cursor:pointer;text-decoration:none}.secondary{background:#293a55}.danger{background:#7b2942}.actions{display:flex;gap:7px;align-items:center;flex-wrap:wrap}.actions form{margin:0}button:disabled{opacity:.5;cursor:not-allowed}.hint{font-size:13px;color:#b2c7e3}@media(max-width:700px){.athletes{grid-template-columns:1fr}}
</style></head><body><main>
<p><a href="pendaftaran_kelas_event_b53b.php">← Tambah Pendaftaran</a> · <a href="manajemen_admin_event.php?portal=1&amp;dashboard=1">Dashboard Event</a></p>
<h1>Kelola Pendaftaran Draft</h1><p class="sub">MassKenshi V5.02B · B5.3C.1 · Edit dan Nonaktifkan · Tidak memverifikasi otomatis</p>
<section class="card hero"><h2><?=b53c_h($mkEventUser['event_name'] ?? 'Event')?></h2><p>Kode: <?=b53c_h($mkEventUser['event_code'] ?? '-')?> · Event ID: <?=$eventId?></p><p class="warn">Hanya entri aktif berstatus draft dapat diubah. Drawing tetap terkunci.</p></section>
<?php if ($message):?><p class="banner ok"><?=b53c_h($message)?></p><?php endif;?>
<?php if ($error):?><p class="banner err"><?=b53c_h($error)?></p><?php endif;?>
<?php if (!$canEdit):?><p class="banner warn">Mode baca saja: hak akses atau status event tidak mengizinkan perubahan.</p><?php endif;?>
<?php if ($editing && $canEdit):?>
<section class="card"><h2>Edit Draft #<?=(int)$editing['id']?></h2>
<p><strong><?=b53c_h($editing['nama_kelas'])?></strong> · Kontingen <?=b53c_h($editing['nama_kontingen'])?> · <?=b53c_h($editing['jumlah_peserta'] ?? '-')?> atlet per entri</p>
<p class="hint">Kelas dan kontingen tidak diubah pada tahap ini. Untuk pindah kelas/kontingen, nonaktifkan draft lama lalu daftar ulang.</p>
<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=b53c_h($csrf)?>"><input type="hidden" name="action" value="edit_draft"><input type="hidden" name="pendaftaran_id" value="<?=(int)$editing['id']?>">
<label for="nama_tim">Nama tim/pasangan (opsional)</label><input id="nama_tim" type="text" name="nama_tim" maxlength="200" value="<?=b53c_h($editing['nama_tim'] ?? '')?>">
<label>Anggota (pilih tepat <?= (int)$editing['jumlah_peserta']?> atlet)</label><div class="athletes">
<?php foreach($available as $a):?><label><input type="checkbox" name="atlet_ids[]" value="<?=(int)$a['id']?>" <?=in_array((int)$a['id'],$selected,true)?'checked':''?>> <?=b53c_h($a['nama_lengkap'])?> (<?=b53c_h($a['jenis_kelamin'] ?: '-')?>)</label><?php endforeach;?>
</div><p class="hint">Server akan mengecek ulang event, kontingen, jumlah anggota, kategori jenis kelamin, dan duplikasi.</p>
<button type="submit">Simpan Perubahan Draft</button> <a class="linkbutton secondary" href="kelola_pendaftaran_event_b53c.php">Batal</a></form></section>
<?php endif;?>
<section class="card"><h2>Entri Aktif pada Event</h2><div class="tablewrap"><table><thead><tr><th>ID</th><th>Kelas</th><th>Kontingen</th><th>Tim</th><th>Atlet</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($records as $p):?><tr><td><?=(int)$p['id']?></td><td><?=b53c_h($p['nama_kelas'])?></td><td><?=b53c_h($p['nama_kontingen'])?></td><td><?=b53c_h($p['nama_tim'] ?: '-')?></td><td><?=b53c_h($p['daftar_atlet'] ?: '-')?></td><td><?=b53c_h($p['status_verifikasi'])?></td><td>
<?php if($canEdit && $p['status_verifikasi']==='draft'):?><div class="actions"><a class="linkbutton secondary" href="?edit=<?=(int)$p['id']?>" title="Edit draft">✎ Edit</a>
<form method="post" onsubmit="return confirm('Nonaktifkan draft ini? Data anggota tetap tersimpan sebagai riwayat.');"><input type="hidden" name="csrf" value="<?=b53c_h($csrf)?>"><input type="hidden" name="action" value="nonaktifkan_draft"><input type="hidden" name="pendaftaran_id" value="<?=(int)$p['id']?>"><button class="danger" type="submit" title="Nonaktifkan draft">⊘ Nonaktifkan</button></form></div>
<?php else:?><span class="sub">Terkunci</span><?php endif;?></td></tr><?php endforeach;?>
<?php if(!$records):?><tr><td colspan="7">Belum ada entri pendaftaran aktif pada event ini.</td></tr><?php endif;?></tbody></table></div>
<p class="hint">Nonaktifkan adalah soft delete (`is_active = 0`), bukan penghapusan fisik. Status verifikasi tidak diubah, dan belum ada pengesahan peserta pada tahap ini.</p>
</section></main></body></html>
