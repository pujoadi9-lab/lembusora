<?php
/**
 * MassKenshi V5.02B / B5.3B
 * Pendaftaran peserta per kelas, terisolasi event.
 * File BARU: tidak menggantikan pratinjau B5.3A.
 * Hanya INSERT ke mk_event_pendaftaran dan mk_event_pendaftaran_anggota.
 * Tidak mengaktifkan Drawing ataupun memverifikasi peserta otomatis.
 */
require_once __DIR__ . '/auth_event.php';
header('Content-Type: text/html; charset=UTF-8');

function mk53h($x): string { return htmlspecialchars((string)$x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function mk53id($v): int {
    if (!is_scalar($v) || !ctype_digit((string)$v)) return 0;
    $n = (int)$v;
    return $n > 0 ? $n : 0;
}
function mk53fail(string $msg): void { throw new RuntimeException($msg); }

if (!isset($pdo) || !($pdo instanceof PDO) || (int)$mkEventId <= 0) {
    http_response_code(403); exit('Sesi event tidak valid.');
}
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$eventId = (int)$mkEventId;
$writeAllowed = ($mkEventUser['role'] ?? '') === 'admin_event'
    && ($mkEventUser['event_status'] ?? '') === 'persiapan';
if (empty($_SESSION['mk53b_csrf'])) $_SESSION['mk53b_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['mk53b_csrf'];
$error = '';
$notice = $_SESSION['mk53b_notice'] ?? '';
unset($_SESSION['mk53b_notice']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (!$writeAllowed) mk53fail('Hanya Admin Event berstatus persiapan dapat mendaftarkan peserta.');
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) mk53fail('Token keamanan tidak valid.');
        if (($_POST['action'] ?? '') !== 'daftar') mk53fail('Aksi tidak dikenali.');
        $kelasId = mk53id($_POST['kelas_id'] ?? null);
        $kontingenId = mk53id($_POST['kontingen_id'] ?? null);
        $rawAtlet = $_POST['atlet_ids'] ?? [];
        if (!$kelasId || !$kontingenId || !is_array($rawAtlet) || !$rawAtlet) {
            mk53fail('Pilih kelas, kontingen, dan atlet terlebih dahulu.');
        }
        if (count($rawAtlet) > 30) mk53fail('Terlalu banyak atlet dipilih.');
        $atletIds = [];
        foreach ($rawAtlet as $raw) {
            $id = mk53id($raw);
            if (!$id) mk53fail('ID atlet tidak valid.');
            $atletIds[] = $id;
        }
        if (count(array_unique($atletIds)) !== count($atletIds)) mk53fail('Atlet tidak boleh dipilih dua kali.');
        sort($atletIds, SORT_NUMERIC);
        $teamName = trim((string)($_POST['nama_tim'] ?? ''));
        if (strlen($teamName) > 200 || preg_match('/[\x00-\x1F\x7F]/', $teamName)) mk53fail('Nama tim tidak valid.');

        $pdo->beginTransaction();
        // Mengunci kelas untuk menyerialkan proses kuota, termasuk permintaan bersamaan.
        $q = $pdo->prepare("SELECT k.id, k.jenis, k.nama_kelas, k.jenis_kelamin, k.status, k.is_active,
                            c.jumlah_peserta, c.kuota_pendaftar
                           FROM mk_event_kelas k
                           LEFT JOIN mk_event_kelas_config c ON c.kelas_id = k.id
                           WHERE k.id = ? AND k.event_id = ? FOR UPDATE");
        $q->execute([$kelasId, $eventId]);
        $kelas = $q->fetch(PDO::FETCH_ASSOC);
        if (!$kelas || (int)$kelas['is_active'] !== 1 || $kelas['status'] !== 'dibuka') {
            mk53fail('Kelas tidak aktif atau pendaftaran belum dibuka.');
        }
        $required = (int)($kelas['jumlah_peserta'] ?? 0);
        $quota = $kelas['kuota_pendaftar'] === null ? 0 : (int)$kelas['kuota_pendaftar'];
        if ($required < 1 || $required > 30 || $quota < 1) {
            mk53fail('Jumlah atlet per entri atau kuota kelas belum diatur dengan benar.');
        }
        if (count($atletIds) !== $required) mk53fail("Kelas ini memerlukan tepat {$required} atlet per entri.");
        if (($kelas['jenis'] ?? '') === 'randori' && $required !== 1) {
            mk53fail('Randori perorangan wajib berisi satu atlet. Periksa konfigurasi kelas.');
        }

        $q = $pdo->prepare('SELECT id FROM mk_event_kontingen WHERE id = ? AND event_id = ? AND is_active = 1');
        $q->execute([$kontingenId, $eventId]);
        if (!$q->fetchColumn()) mk53fail('Kontingen tidak ditemukan atau tidak aktif pada event ini.');

        $in = implode(',', array_fill(0, count($atletIds), '?'));
        $q = $pdo->prepare("SELECT id, jenis_kelamin FROM mk_event_atlet
                            WHERE event_id = ? AND kontingen_id = ? AND is_active = 1 AND id IN ($in)");
        $q->execute(array_merge([$eventId, $kontingenId], $atletIds));
        $atlets = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($atlets) !== $required) mk53fail('Ada atlet yang tidak aktif atau bukan anggota kontingen/event terpilih.');
        $gender = strtolower(trim((string)($kelas['jenis_kelamin'] ?? '')));
        if ($gender === 'putri' || $gender === 'putra') {
            $needed = $gender === 'putri' ? 'P' : 'L';
            foreach ($atlets as $a) {
                if (strtoupper(trim((string)$a['jenis_kelamin'])) !== $needed) {
                    mk53fail('Jenis kelamin atlet tidak sesuai kategori kelas.');
                }
            }
        }
        // Kelas terkunci: cek kuota dan duplikasi setelah lock, sebelum INSERT.
        $q = $pdo->prepare('SELECT COUNT(*) FROM mk_event_pendaftaran WHERE event_id = ? AND kelas_id = ? AND is_active = 1');
        $q->execute([$eventId, $kelasId]);
        if ((int)$q->fetchColumn() >= $quota) mk53fail('Kuota kelas sudah penuh.');

        $q = $pdo->prepare("SELECT a.atlet_id FROM mk_event_pendaftaran_anggota a
                            INNER JOIN mk_event_pendaftaran p ON p.id = a.pendaftaran_id
                            WHERE p.event_id = ? AND p.kelas_id = ? AND p.is_active = 1
                              AND a.atlet_id IN ($in) LIMIT 1");
        $q->execute(array_merge([$eventId, $kelasId], $atletIds));
        if ($q->fetchColumn()) mk53fail('Salah satu atlet sudah terdaftar pada kelas ini.');

        $q = $pdo->prepare("INSERT INTO mk_event_pendaftaran
               (event_id, kelas_id, kontingen_id, nama_tim, status_verifikasi, is_active)
               VALUES (?, ?, ?, ?, 'draft', 1)");
        $q->execute([$eventId, $kelasId, $kontingenId, $teamName !== '' ? $teamName : null]);
        $pendaftaranId = (int)$pdo->lastInsertId();
        $q = $pdo->prepare('INSERT INTO mk_event_pendaftaran_anggota
              (pendaftaran_id, event_id, kontingen_id, atlet_id, urutan)
              VALUES (?, ?, ?, ?, ?)');
        foreach ($atletIds as $i => $atletId) {
            $q->execute([$pendaftaranId, $eventId, $kontingenId, $atletId, $i + 1]);
        }
        $pdo->commit();
        $_SESSION['mk53b_notice'] = 'Pendaftaran tersimpan sebagai DRAFT. Belum terverifikasi dan belum masuk Drawing.';
        header('Location: pendaftaran_kelas_event_b53b.php', true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof RuntimeException) $error = $e->getMessage();
        else { error_log('[MassKenshi B5.3B] ' . $e->getMessage()); $error = 'Penyimpanan gagal. Periksa log server atau hubungi administrator.'; }
    }
}

$kelasRows = $kontingenRows = $atletRows = $entries = [];
try {
    $q = $pdo->prepare("SELECT k.id, k.nama_kelas, k.kode_kelas, k.jenis, k.status, k.is_active,
                     c.jumlah_peserta, c.kuota_pendaftar,
                     (SELECT COUNT(*) FROM mk_event_pendaftaran p
                      WHERE p.event_id = k.event_id AND p.kelas_id = k.id AND p.is_active = 1) AS terdaftar
                     FROM mk_event_kelas k LEFT JOIN mk_event_kelas_config c ON c.kelas_id = k.id
                     WHERE k.event_id = ? ORDER BY k.nama_kelas");
    $q->execute([$eventId]); $kelasRows = $q->fetchAll(PDO::FETCH_ASSOC);
    $q = $pdo->prepare('SELECT id, nama_kontingen FROM mk_event_kontingen WHERE event_id = ? AND is_active = 1 ORDER BY nama_kontingen');
    $q->execute([$eventId]); $kontingenRows = $q->fetchAll(PDO::FETCH_ASSOC);
    $q = $pdo->prepare('SELECT id, nama_lengkap, kontingen_id, jenis_kelamin FROM mk_event_atlet WHERE event_id = ? AND is_active = 1 ORDER BY nama_lengkap');
    $q->execute([$eventId]); $atletRows = $q->fetchAll(PDO::FETCH_ASSOC);
    $q = $pdo->prepare("SELECT p.id, p.nama_tim, p.status_verifikasi, k.nama_kelas, t.nama_kontingen,
                      GROUP_CONCAT(a.nama_lengkap ORDER BY m.urutan SEPARATOR ', ') AS nama_anggota
                      FROM mk_event_pendaftaran p
                      JOIN mk_event_kelas k ON k.id=p.kelas_id AND k.event_id=p.event_id
                      JOIN mk_event_kontingen t ON t.id=p.kontingen_id AND t.event_id=p.event_id
                      LEFT JOIN mk_event_pendaftaran_anggota m ON m.pendaftaran_id=p.id
                      LEFT JOIN mk_event_atlet a ON a.id=m.atlet_id AND a.event_id=p.event_id
                      WHERE p.event_id = ? AND p.is_active = 1
                      GROUP BY p.id, p.nama_tim, p.status_verifikasi, k.nama_kelas, t.nama_kontingen
                      ORDER BY p.id DESC LIMIT 100");
    $q->execute([$eventId]); $entries = $q->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('[MassKenshi B5.3B render] ' . $e->getMessage());
    $error = 'Data pendaftaran belum dapat dibaca. Pastikan struktur B5.2D.2 sudah terpasang.';
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>MassKenshi — Pendaftaran B5.3B</title>
<style>
:root{color-scheme:dark}*{box-sizing:border-box}body{margin:0;background:#090f1e;color:#eff5ff;font:15px/1.6 system-ui,Arial,sans-serif}main{max-width:1150px;margin:28px auto;padding:0 16px}h1{font-size:clamp(26px,4vw,38px);margin:5px 0}h2{font-size:21px;margin-top:0}.sub{color:#aebed6}.hero,.card{background:#18253b;border:1px solid #364964;border-radius:16px;padding:22px;margin:15px 0}.hero{border-left:5px solid #21d3ae}a{color:#37dec5}.warn{color:#ffd07a}.ok{color:#43e4af}.err{color:#ff929b}label{display:block;font-weight:650;margin:12px 0 6px}input,select{font:inherit;color:#f0f5ff;background:#0d182a;border:1px solid #47607d;border-radius:9px;padding:11px;width:100%}input[type=checkbox]{width:auto;accent-color:#20cfa9}button{border:0;border-radius:10px;padding:13px 18px;background:#d93654;color:white;font-weight:750;cursor:pointer}button:disabled{opacity:.5;cursor:not-allowed}.grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.athletes{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.athlete{background:#0d192c;padding:10px;border:1px solid #3b4d65;border-radius:9px}.athlete label{margin:0;font-weight:500}.tablewrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:700px}th,td{text-align:left;padding:10px;border-bottom:1px solid #374b64;vertical-align:top}th{color:#acc3e5}.hint{font-size:13px;color:#b3c7e3}.banner{padding:12px 15px;border:1px solid #465c76;border-radius:10px;margin:10px 0}summary{cursor:pointer;font-weight:700}@media(max-width:680px){.grid,.athletes{grid-template-columns:1fr}}
</style></head><body><main>
<p><a href="pendaftaran_kelas_event.php">← Pratinjau B5.3A</a> · <a href="manajemen_admin_event.php?portal=1&amp;dashboard=1">Dashboard Event</a></p>
<h1>Pendaftaran Peserta per Kelas</h1><p class="sub">MassKenshi V5.02B · B5.3B · Pendaftaran DRAFT</p>
<section class="hero"><h2><?=mk53h($mkEventUser['event_name'] ?? 'Event')?></h2><p>Kode: <?=mk53h($mkEventUser['event_code'] ?? '-')?> · Event ID: <?=$eventId?></p><p class="warn">Drawing tetap terkunci. Usia, berat, dokumen, dan kelayakan teknis wajib diverifikasi sebelum peserta disahkan.</p></section>
<?php if($notice):?><div class="banner ok"><?=mk53h($notice)?></div><?php endif;?>
<?php if($error):?><div class="banner err"><?=mk53h($error)?></div><?php endif;?>
<section class="card"><h2>Daftarkan Entri Baru</h2>
<?php if(!$writeAllowed):?><p class="warn">Hanya Admin Event dengan event berstatus persiapan yang dapat menyimpan pendaftaran.</p><?php endif;?>
<?php if(!$kontingenRows || !$atletRows):?><p class="warn">Kontingen dan atlet aktif diperlukan sebelum mendaftar.</p><?php endif;?>
<p class="hint">Pendaftaran hanya dapat disimpan jika kelas berstatus <b>dibuka</b>, kuota lebih dari 0, dan jumlah atlet per entri sudah diatur. Data tersimpan dengan status <b>draft</b>.</p>
<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=mk53h($csrf)?>"><input type="hidden" name="action" value="daftar">
<div class="grid"><div><label for="kelas">Kelas pertandingan</label><select id="kelas" name="kelas_id" required><option value="">-- Pilih kelas --</option>
<?php foreach($kelasRows as $k): $open=(int)$k['is_active']===1 && $k['status']==='dibuka' && (int)$k['jumlah_peserta']>0 && (int)$k['kuota_pendaftar']>0 && (int)$k['terdaftar'] < (int)$k['kuota_pendaftar']; ?>
<option value="<?=(int)$k['id']?>" <?=!$open?'disabled':''?>><?=mk53h($k['nama_kelas'])?> · <?=mk53h($k['status'])?> · <?=($open?'tersedia':'belum tersedia')?> · <?=($k['kuota_pendaftar']===null?'kuota belum diatur':((int)$k['terdaftar'].'/'.(int)$k['kuota_pendaftar']))?></option>
<?php endforeach;?></select></div><div><label for="kontingen">Kontingen</label><select id="kontingen" name="kontingen_id" required><option value="">-- Pilih kontingen --</option><?php foreach($kontingenRows as $k):?><option value="<?=(int)$k['id']?>"><?=mk53h($k['nama_kontingen'])?></option><?php endforeach;?></select></div></div>
<label for="tim">Nama tim/pasangan (opsional)</label><input id="tim" name="nama_tim" maxlength="200" placeholder="Contoh: Pasangan A">
<label>Pilih atlet sesuai jumlah atlet per entri</label><div class="athletes" id="daftar-atlet">
<?php foreach($atletRows as $a):?><div class="athlete" data-kontingen="<?=(int)$a['kontingen_id']?>"><label><input type="checkbox" name="atlet_ids[]" value="<?=(int)$a['id']?>"> <?=mk53h($a['nama_lengkap'])?> <span class="hint">(<?=mk53h($a['jenis_kelamin'] ?: '-')?>)</span></label></div><?php endforeach;?></div>
<p class="hint">Daftar atlet akan disaring menurut kontingen yang dipilih. Server tetap memeriksa kembali event, kontingen, kuota, dan duplikasi.</p>
<button type="submit" <?=(!$writeAllowed || !$kontingenRows || !$atletRows)?'disabled':''?>>Simpan Pendaftaran Draft</button></form>
</section>
<section class="card"><h2>Entri yang Telah Tersimpan</h2><div class="tablewrap"><table><thead><tr><th>ID</th><th>Kelas</th><th>Kontingen</th><th>Tim</th><th>Atlet</th><th>Status</th></tr></thead><tbody>
<?php foreach($entries as $e):?><tr><td><?=(int)$e['id']?></td><td><?=mk53h($e['nama_kelas'])?></td><td><?=mk53h($e['nama_kontingen'])?></td><td><?=mk53h($e['nama_tim'] ?: '-')?></td><td><?=mk53h($e['nama_anggota'] ?: '-')?></td><td><?=mk53h($e['status_verifikasi'])?></td></tr><?php endforeach;?>
<?php if(!$entries):?><tr><td colspan="6">Belum ada pendaftaran aktif pada event ini.</td></tr><?php endif;?></tbody></table></div>
<p class="hint">B5.3B belum menyediakan edit, hapus/nonaktifkan, verifikasi, atau Drawing. Jangan gunakan untuk pendaftaran resmi sebelum tahapan itu selesai.</p></section>
</main><script>
(function(){const sel=document.getElementById('kontingen');const nodes=document.querySelectorAll('#daftar-atlet .athlete');function update(){const value=sel.value;nodes.forEach(n=>{const visible=value!==''&&n.dataset.kontingen===value;n.hidden=!visible;if(!visible)n.querySelector('input').checked=false;});}sel.addEventListener('change',update);update();})();
</script></body></html>
