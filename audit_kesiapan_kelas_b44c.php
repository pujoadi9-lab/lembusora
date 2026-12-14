<?php
/** MassKenshi V5.02B - B4.4D.2B. Audit konfigurasi read-only. */
require_once __DIR__ . '/auth_event.php';
function mkb44a_h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$eventId = (int)$mkEventId;
$rows=[]; $error=''; $counts=['total'=>0,'lengkap'=>0,'telaah'=>0,'belum'=>0];
try {
    $q=$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mk_event_kelas_config' AND COLUMN_NAME='kuota_pendaftar'");
    if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Kolom kuota belum tersedia.');
    $q=$pdo->prepare('SELECT k.id,k.kode_kelas,k.nama_kelas,k.jenis,k.kategori,k.kelompok,k.jenis_kelamin,k.status,k.is_active,c.id AS config_id,c.bentuk_embu,c.jumlah_peserta,c.kuota_pendaftar,c.usia_min,c.usia_max,c.berat_min,c.berat_max,c.format_bagan,c.durasi_detik,c.metode_penilaian,c.catatan FROM mk_event_kelas k LEFT JOIN mk_event_kelas_config c ON c.kelas_id=k.id WHERE k.event_id=? ORDER BY k.jenis,k.nama_kelas,k.id');
    $q->execute([$eventId]);
    $methods=['embu'=>['nilai_juri_embu','lainnya'],'randori'=>['keputusan_wasit_randori','lainnya'],'festival'=>['penilaian_festival','lainnya']];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $missing=[]; $review=[];
        $jenis=(string)$r['jenis'];
        if (!$r['config_id']) $missing[]='Konfigurasi teknis belum disimpan.';
        foreach (['kode_kelas'=>'Kode kelas','nama_kelas'=>'Nama kelas','kategori'=>'Kategori','kelompok'=>'Kelompok peserta','jenis_kelamin'=>'Jenis kelamin'] as $field=>$label) {
            if (trim((string)($r[$field] ?? ''))==='') $missing[]=$label.' belum diisi.';
        }
        if ($r['jumlah_peserta']===null || (int)$r['jumlah_peserta']<1) $missing[]='Jumlah atlet per entri belum ditentukan.';
        if ($r['kuota_pendaftar']===null) $review[]='Kuota pendaftaran belum ditentukan; pastikan sesuai kebijakan event.';
        elseif ((int)$r['kuota_pendaftar']<1) $missing[]='Kuota pendaftaran tidak valid.';
        if ($r['durasi_detik']===null || (int)$r['durasi_detik']<1) $missing[]='Durasi tampil/bertanding belum ditentukan.';
        elseif ((int)$r['durasi_detik']>86400) $review[]='Durasi tampil/bertanding tidak wajar; perlu diperiksa.';
        // Tidak ada ambang 5 menit: durasi tampil dan slot jadwal court berbeda.
        if ($r['usia_min']!==null && $r['usia_max']!==null && (int)$r['usia_min']>(int)$r['usia_max']) $review[]='Usia minimum lebih besar dari maksimum.';
        if ($r['usia_min']===null || $r['usia_max']===null) $review[]='Rentang usia belum lengkap; tentukan apakah dibutuhkan dalam regulasi kelas.';
        $method=trim((string)($r['metode_penilaian'] ?? ''));
        if ($method==='') $missing[]='Metode penilaian belum dipilih.';
        elseif (!in_array($method,$methods[$jenis] ?? [],true)) $review[]='Metode penilaian lama/khusus perlu ditelaah: '.$method;
        elseif ($method==='lainnya' && trim((string)($r['catatan'] ?? ''))==='') $review[]='Metode lain dipilih tetapi belum dijelaskan pada catatan teknis.';
        if ($jenis==='embu') {
            if (empty($r['bentuk_embu'])) $missing[]='Bentuk Embu belum dipilih.';
            if ($r['bentuk_embu']==='berpasangan' && $r['jumlah_peserta']!==null && (int)$r['jumlah_peserta']!==2) $review[]='Embu berpasangan harus 2 atlet per entri.';
            if (empty($r['format_bagan'])) $missing[]='Format pertandingan Embu belum dipilih.';
        } elseif ($jenis==='randori') {
            if ($r['jumlah_peserta']!==null && (int)$r['jumlah_peserta']!==1) $review[]='Randori perorangan memakai 1 atlet per entri, bukan total pendaftar.';
            if (empty($r['format_bagan'])) $missing[]='Format bagan belum dipilih.';
            if ($r['berat_min']===null && $r['berat_max']===null) $review[]='Kelas berat belum ditentukan. Pastikan apakah memang kelas terbuka.';
            if ($r['berat_min']!==null && $r['berat_max']!==null && (float)$r['berat_min']>(float)$r['berat_max']) $review[]='Berat minimum melebihi maksimum.';
        } elseif ($jenis==='festival') {
            $review[]='Ketentuan penghargaan dan mekanisme festival perlu disahkan panitia.';
        } else $review[]='Jenis pertandingan belum dikenali.';
        if ((int)$r['is_active']!==1) $review[]='Kelas nonaktif.';
        if ($r['status']==='dibuka') $review[]='Pendaftaran sudah dibuka; cek persetujuan konfigurasi.';
        // Tak ada status siap drawing otomatis dalam audit ini.
        if ($missing) { $status='BELUM LENGKAP';$counts['belum']++; }
        elseif ($review) { $status='PERLU TELAAH';$counts['telaah']++; }
        else { $status='SIAP DITINJAU';$counts['lengkap']++; }
        $r['audit_status']=$status;$r['missing']=$missing;$r['review']=$review;
        $rows[]=$r;$counts['total']++;
    }
} catch (Throwable $e) { error_log('[MassKenshi B4.4D.2B audit] '.get_class($e)); $error='Audit belum dapat dijalankan. Periksa struktur database dan error log.'; }
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Audit Kelas MassKenshi B4.4D.2B</title><style>
*{box-sizing:border-box}body{margin:0;padding:22px;background:#0b1220;color:#e2e8f0;font:15px Arial,sans-serif}.wrap{max-width:1160px;margin:auto}.card{background:#172338;border:1px solid #334155;border-radius:13px;padding:23px;margin:15px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:12px}.num{font-size:26px;font-weight:bold;margin-top:8px}.muted{color:#a5b4c8;font-size:13px;line-height:1.6}.good{color:#34d399}.warn{color:#fbbf24}.bad{color:#fca5a5}a{color:#5eead4}.scroll{overflow:auto}table{width:100%;border-collapse:collapse}th,td{padding:12px;text-align:left;vertical-align:top;border-bottom:1px solid #334155;font-size:13px}th{background:#101a2b;color:#a5b4c8}ul{margin:4px 0;padding-left:17px}li{margin:4px 0;line-height:1.5}.notice{background:#101a2b;border:1px solid #475569;padding:15px;border-radius:8px}@media(max-width:650px){body{padding:10px}.card{padding:15px}}@media print{body,.card{background:white;color:black}.card{border-color:#999}.muted,.warn,.bad,.good{color:black}.no-print{display:none}}
</style></head><body><div class="wrap"><p class="no-print"><a href="konfigurasi_kelas_event.php">← Konfigurasi Teknis Kelas</a></p><h1>Audit Kesiapan Konfigurasi</h1><p class="muted">MassKenshi V5.02B — B4.4D.2B · READ ONLY</p><section class="card"><h2><?= mkb44a_h($mkEventUser['event_name']) ?></h2><p>Event ID: <strong><?= $eventId ?></strong> · Kode: <?= mkb44a_h($mkEventUser['event_code']) ?></p><div class="notice warn">Audit ini tidak mengaktifkan Drawing. Kuota pendaftaran berbeda dengan atlet per tim; durasi pertandingan berbeda dengan alokasi waktu jadwal court.</div></section>
<?php if ($error): ?><section class="card bad"><?= mkb44a_h($error) ?></section><?php endif; ?>
<div class="grid"><?php foreach (['Total Kelas'=>'total','Siap Ditinjau'=>'lengkap','Perlu Telaah'=>'telaah','Belum Lengkap'=>'belum'] as $label=>$key): ?><div class="card"><div class="muted"><?= mkb44a_h($label) ?></div><div class="num"><?= (int)$counts[$key] ?></div></div><?php endforeach; ?></div>
<section class="card"><h2>Hasil Audit Setiap Kelas</h2><div class="scroll"><table><thead><tr><th>No</th><th>Kelas</th><th>Jenis</th><th>Atlet / Entri</th><th>Kuota Entri</th><th>Durasi Tampil</th><th>Status</th><th>Catatan</th></tr></thead><tbody>
<?php foreach($rows as $i=>$r): ?><tr><td><?= $i+1 ?></td><td><strong><?= mkb44a_h($r['nama_kelas']) ?></strong><div class="muted"><?= mkb44a_h($r['kode_kelas']) ?></div></td><td><?= mkb44a_h(ucfirst($r['jenis'])) ?></td><td><?= $r['jumlah_peserta']===null?'-':(int)$r['jumlah_peserta'] ?></td><td><?= $r['kuota_pendaftar']===null?'Belum ditetapkan':(int)$r['kuota_pendaftar'] ?></td><td><?= $r['durasi_detik']===null?'-':intdiv((int)$r['durasi_detik'],60).' m '.((int)$r['durasi_detik']%60).' d' ?></td><td class="<?= $r['audit_status']==='SIAP DITINJAU'?'good':($r['audit_status']==='PERLU TELAAH'?'warn':'bad') ?>"><strong><?= mkb44a_h($r['audit_status']) ?></strong></td><td><?php if (!$r['missing'] && !$r['review']): ?>Tidak ada catatan otomatis.<?php else: ?><ul><?php foreach ($r['missing'] as $m): ?><li class="bad"><?= mkb44a_h($m) ?></li><?php endforeach; ?><?php foreach ($r['review'] as $m): ?><li class="warn"><?= mkb44a_h($m) ?></li><?php endforeach; ?></ul><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8">Belum ada kelas atau data belum dapat dibaca.</td></tr><?php endif; ?></tbody></table></div></section><section class="card"><h2>Kesimpulan</h2><p>Parameter di atas hanya diperiksa kelengkapannya, bukan kepatuhan pada aturan resmi kejuaraan. Status <strong>Siap Ditinjau</strong> bukan status <strong>Siap Drawing</strong>.</p><p class="muted">Kuota yang tersimpan belum dihubungkan ke mekanisme pembatasan pendaftaran. Pembatasan kuota, audit jumlah peserta aktual, dan pengesahan aturan akan dibuat pada tahap berikutnya.</p><p class="no-print"><button onclick="window.print()">Cetak / Simpan PDF</button></p></section></div></body></html>
