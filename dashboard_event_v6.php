<?php
/**
 * MASSKENSHI V6 - B6.1
 * Dashboard Operasional Admin Event
 *
 * READ ONLY / MULTI-EVENT
 * Tidak mengubah database maupun modul legacy.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function v6h($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) <= 0 ||
    ($mkEventUser['role'] ?? '') !== 'admin_event'
) {
    http_response_code(403);
    exit('Akses Admin Event diperlukan.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$eventId = (int)$mkEventId;
$event = null;
$error = '';

$stats = [
    'kontingen' => 0,
    'atlet' => 0,
    'kelas' => 0,
    'pendaftaran' => 0
];

try {
    // Pastikan event berasal dari sesi autentikasi,
    // bukan dari parameter URL.
    $s = $pdo->prepare(
        "SELECT
            id, nama, kode, lokasi,
            tanggal_mulai, tanggal_selesai,
            status
         FROM mk_events
         WHERE id = ?
         LIMIT 1"
    );
    $s->execute([$eventId]);
    $event = $s->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        throw new RuntimeException(
            'Event tidak ditemukan.'
        );
    }

    // Statistik dibatasi ke event yang login.
    // Setiap statistik dibaca secara terpisah.
    $queries = [
        'kontingen' =>
            "SELECT COUNT(*)
             FROM mk_event_kontingen
             WHERE event_id = ?
               AND is_active = 1",

        'atlet' =>
            "SELECT COUNT(*)
             FROM mk_event_atlet
             WHERE event_id = ?
               AND is_active = 1",

        'kelas' =>
            "SELECT COUNT(*)
             FROM mk_event_kelas
             WHERE event_id = ?
               AND is_active = 1",

        'pendaftaran' =>
            "SELECT COUNT(*)
             FROM mk_event_pendaftaran
             WHERE event_id = ?
               AND is_active = 1"
    ];

    foreach ($queries as $key => $sql) {
        try {
            $s = $pdo->prepare($sql);
            $s->execute([$eventId]);
            $stats[$key] = (int)$s->fetchColumn();
        } catch (Throwable $e) {
            // Satu statistik gagal tidak merusak
            // seluruh halaman dashboard.
            $stats[$key] = null;
            error_log(
                '[MassKenshi V6 Stats ' .
                $key . '] ' . $e->getMessage()
            );
        }
    }

} catch (Throwable $e) {
    error_log('[MassKenshi V6] ' . $e->getMessage());
    $error = 'Data event tidak dapat dibaca.';
}

// Daftar menu dashboard.
// Modul legacy sengaja tidak diberi tautan aktif
// sampai isolasi multi-event selesai diuji.
$menus = [
    [
        'icon' => '🏆',
        'title' => 'Identitas Kejuaraan',
        'description' => 'Informasi dan identitas event',
        'file' => '',
        'ready' => false,
        'group' => 'Persiapan'
    ],
    [
        'icon' => '🏳️',
        'title' => 'Manajemen Kontingen',
        'description' => 'Tambah dan kelola kontingen',
        'file' => 'kontingen_event.php',
        'ready' => true,
        'group' => 'Persiapan'
    ],
    [
        'icon' => '🥋',
        'title' => 'Manajemen Atlet',
        'description' => 'Data atlet setiap kontingen',
        'file' => 'atlet_event.php',
        'ready' => true,
        'group' => 'Persiapan'
    ],
    [
        'icon' => '📋',
        'title' => 'Manajemen Kelas',
        'description' => 'Embu, Randori dan Festival',
        'file' => 'kelas_event.php',
        'ready' => true,
        'group' => 'Persiapan'
    ],
    [
        'icon' => '⚙️',
        'title' => 'Konfigurasi Kelas',
        'description' => 'Ketentuan teknis dan kuota',
        'file' => 'konfigurasi_kelas_event.php',
        'ready' => true,
        'group' => 'Persiapan'
    ],
    [
        'icon' => '📝',
        'title' => 'Pendaftaran Peserta',
        'description' => 'Daftarkan atlet pada kelas',
        'file' => 'pendaftaran_kelas_event_b53b.php',
        'ready' => true,
        'group' => 'Persiapan'
    ],
    [
        'icon' => '👥',
        'title' => 'Kelola Peserta',
        'description' => 'Edit dan nonaktifkan draft',
        'file' => 'kelola_pendaftaran_event_b53c.php',
        'ready' => true,
        'group' => 'Persiapan'
    ],
    [
        'icon' => '🎲',
        'title' => 'Drawing & Bagan',
        'description' => 'Undian dan bagan pertandingan',
        'file' => '',
        'ready' => false,
        'group' => 'Pertandingan'
    ],
    [
        'icon' => '📅',
        'title' => 'Manajemen Jadwal',
        'description' => 'Jadwal dan pembagian court',
        'file' => '',
        'ready' => false,
        'group' => 'Pertandingan'
    ],
    [
        'icon' => '🔢',
        'title' => 'Urutan Main',
        'description' => 'Urutan pertandingan per court',
        'file' => '',
        'ready' => false,
        'group' => 'Pertandingan'
    ],
    [
        'icon' => '🧮',
        'title' => 'Input Penilaian',
        'description' => 'Nilai juri dan keputusan wasit',
        'file' => '',
        'ready' => false,
        'group' => 'Pertandingan'
    ],
    [
        'icon' => '✅',
        'title' => 'Pengesahan Hasil',
        'description' => 'Pengesahan hasil pertandingan',
        'file' => '',
        'ready' => false,
        'group' => 'Pertandingan'
    ],
    [
        'icon' => '📺',
        'title' => 'Layar TV',
        'description' => 'Tampilan pertandingan langsung',
        'file' => '',
        'ready' => false,
        'group' => 'Publikasi'
    ],
    [
        'icon' => '🖨️',
        'title' => 'Cetak Form',
        'description' => 'Form dan barcode pertandingan',
        'file' => '',
        'ready' => false,
        'group' => 'Publikasi'
    ],
    [
        'icon' => '📊',
        'title' => 'Catatan Pertandingan',
        'description' => 'Hasil, pemenang dan rekap',
        'file' => '',
        'ready' => false,
        'group' => 'Publikasi'
    ],
    [
        'icon' => '📑',
        'title' => 'Laporan Akhir',
        'description' => 'Dokumen hasil kejuaraan',
        'file' => '',
        'ready' => false,
        'group' => 'Publikasi'
    ]
];

function v6ready(array $menu): bool {
    return !empty($menu['ready'])
        && !empty($menu['file'])
        && is_file(__DIR__ . '/' . $menu['file']);
}

function v6date($date): string {
    if (!$date) {
        return 'Belum ditentukan';
    }

    try {
        return (new DateTimeImmutable($date))
            ->format('d-m-Y');
    } catch (Throwable $e) {
        return (string)$date;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">

<title>MassKenshi V6 - Dashboard Event</title>

<style>
:root {
    --bg:#080e1b;
    --panel:#17243a;
    --panel2:#101b2d;
    --border:#31445f;
    --text:#f2f6ff;
    --muted:#a6bddb;
    --accent:#38dfc3;
    --red:#dc3856;
}

* {box-sizing:border-box}

body {
    margin:0;
    background:
        radial-gradient(
            circle at 85% 0%,
            rgba(184,39,82,.16),
            transparent 35%
        ),var(--bg);
    color:var(--text);
    font-family:Arial,Helvetica,sans-serif;
}

.layout {
    display:grid;
    grid-template-columns:235px minmax(0,1fr);
    min-height:100vh;
}

.sidebar {
    background:#0d1627;
    border-right:1px solid var(--border);
    padding:25px 16px;
}

.logo {
    display:flex;
    align-items:center;
    gap:12px;
    margin-bottom:35px;
}

.logo-mark {
    display:grid;
    place-items:center;
    width:47px;
    height:47px;
    border-radius:13px;
    background:linear-gradient(
        135deg,#f06678,#9f173b
    );
    font-size:26px;
    font-weight:900;
}

.logo strong {
    display:block;
    letter-spacing:.5px;
    font-size:19px;
}

.logo small {
    display:block;
    color:var(--muted);
    font-size:10px;
    margin-top:5px;
}

.nav-title {
    font-size:11px;
    text-transform:uppercase;
    color:#7693b6;
    letter-spacing:1.5px;
    margin:25px 10px 12px;
}

.navlink {
    display:block;
    padding:13px 14px;
    color:#d8e6fa;
    text-decoration:none;
    border-radius:10px;
    margin:5px 0;
    font-size:13px;
}

.navlink:hover {
    background:#23364f;
}

.navlink.active {
    background:#213b45;
    color:#4af0d0;
}

.nav-disabled {
    color:#768ba6;
    cursor:not-allowed;
}

.main {
    padding:32px;
    min-width:0;
}

.top {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:16px;
    margin-bottom:26px;
}

.eyebrow {
    color:#ff7588;
    font-weight:bold;
    letter-spacing:2px;
    text-transform:uppercase;
    font-size:11px;
}

h1 {
    font-size:34px;
    margin:10px 0;
}

.subtitle {
    color:var(--muted);
    line-height:1.7;
    font-size:14px;
}

.user {
    background:#16253b;
    padding:12px 16px;
    border:1px solid var(--border);
    border-radius:12px;
    font-size:13px;
    white-space:nowrap;
}

.panel {
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:17px;
    padding:24px;
    margin-bottom:20px;
}

.event {
    border-left:4px solid var(--accent);
}

.event h2 {
    margin:0 0 10px;
    font-size:23px;
}

.meta {
    display:flex;
    flex-wrap:wrap;
    gap:10px 20px;
    color:var(--muted);
    font-size:13px;
    line-height:1.6;
}

.status {
    display:inline-block;
    padding:6px 11px;
    border-radius:20px;
    border:1px solid #326759;
    color:#50e6b7;
    background:#14352e;
    font-size:12px;
    text-transform:capitalize;
}

.stats {
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:14px;
    margin:20px 0 32px;
}

.stat {
    padding:19px;
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:14px;
}

.stat span {
    color:var(--muted);
    font-size:13px;
}

.stat strong {
    display:block;
    font-size:30px;
    margin:12px 0 0;
}

.section-title {
    margin:30px 0 15px;
    font-size:20px;
}

.cards {
    display:grid;
    grid-template-columns:
        repeat(3,minmax(0,1fr));
    gap:14px;
}

.module {
    display:flex;
    flex-direction:column;
    min-height:180px;
    padding:20px;
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:15px;
    text-decoration:none;
    color:var(--text);
    transition:transform .15s,border-color .15s;
}

a.module:hover {
    transform:translateY(-3px);
    border-color:var(--accent);
}

.module.off {
    opacity:.65;
}

.module-icon {
    font-size:25px;
    margin-bottom:14px;
}

.module h3 {
    font-size:16px;
    margin:0 0 9px;
}

.module p {
    font-size:12px;
    color:var(--muted);
    line-height:1.6;
    margin:0 0 17px;
}

.module-foot {
    margin-top:auto;
    font-size:11px;
    font-weight:bold;
}

.ready {color:var(--accent)}
.pending {color:#ffc56a}

.warning {
    color:#ffd17a;
    font-size:13px;
    line-height:1.8;
}

.error {color:#ff8c99}

.footer {
    margin:35px 0 12px;
    text-align:center;
    color:#7890ae;
    font-size:12px;
}

@media(max-width:1100px) {
    .cards {grid-template-columns:repeat(2,minmax(0,1fr))}
}

@media(max-width:850px) {
    .layout {display:block}
    .sidebar {padding:16px}
    .sidebar-links {display:none}
    .logo {margin-bottom:0}
    .main {padding:20px 14px}
    .stats {grid-template-columns:repeat(2,minmax(0,1fr))}
    .top {align-items:flex-start}
}

@media(max-width:560px) {
    h1 {font-size:28px}
    .cards {grid-template-columns:1fr}
    .top {flex-direction:column}
    .user {width:100%}
    .panel {padding:19px}
}
</style>
</head>
<body>

<div class="layout">

<aside class="sidebar">
    <div class="logo">
        <div class="logo-mark">M</div>
        <div>
            <strong>MASSKENSHI</strong>
            <small>CHAMPIONSHIP SYSTEM V6</small>
        </div>
    </div>

    <div class="sidebar-links">
        <div class="nav-title">Navigasi</div>

        <a class="navlink active"
           href="dashboard_event_v6.php">
            🏠 Dashboard Event
        </a>

        <?php foreach (array_slice($menus, 1, 6) as $m): ?>
            <?php if (v6ready($m)): ?>
                <a class="navlink"
                   href="<?= v6h($m['file']) ?>">
                    <?= v6h($m['icon']) ?>
                    <?= v6h($m['title']) ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>

        <div class="nav-title">Sistem</div>

        <a class="navlink"
           href="manajemen_admin_event.php?portal=1&amp;dashboard=1">
            ↩ Portal Event
        </a>

        <span class="navlink nav-disabled">
            🔒 Pertandingan Multi-Event
        </span>
    </div>
</aside>

<main class="main">

    <div class="top">
        <div>
            <div class="eyebrow">
                MassKenshi · Event Management
            </div>

            <h1>Dashboard Kejuaraan</h1>

            <div class="subtitle">
                Kelola seluruh operasional
                pertandingan dalam satu sistem.
            </div>
        </div>

        <div class="user">
            👤 <?= v6h(
                $mkEventUser['nama_lengkap']
                ?? 'Admin Event'
            ) ?>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="panel error">
            <?= v6h($error) ?>
        </div>
    <?php else: ?>

    <section class="panel event">
        <h2><?= v6h($event['nama']) ?></h2>

        <div class="meta">
            <span>
                Kode:
                <strong><?= v6h($event['kode']) ?></strong>
            </span>

            <span>
                Lokasi:
                <?= v6h($event['lokasi'] ?: '-') ?>
            </span>

            <span>
                Tanggal:
                <?= v6h(v6date($event['tanggal_mulai'])) ?>
                s.d.
                <?= v6h(v6date($event['tanggal_selesai'])) ?>
            </span>

            <span class="status">
                <?= v6h($event['status']) ?>
            </span>
        </div>
    </section>

    <div class="stats">
        <?php
        $statLabels = [
            'kontingen' => 'Kontingen Aktif',
            'atlet' => 'Atlet Aktif',
            'kelas' => 'Kelas Aktif',
            'pendaftaran' => 'Pendaftaran Aktif'
        ];

        foreach ($statLabels as $key => $label):
        ?>
        <div class="stat">
            <span><?= v6h($label) ?></span>

            <strong>
                <?= $stats[$key] === null
                    ? '—'
                    : number_format($stats[$key],0,',','.') ?>
            </strong>
        </div>
        <?php endforeach; ?>
    </div>

    <?php foreach (
        ['Persiapan','Pertandingan','Publikasi'] as $group
    ): ?>

        <h2 class="section-title">
            <?= v6h($group) ?>
        </h2>

        <div class="cards">

            <?php foreach ($menus as $m): ?>
                <?php
                    if ($m['group'] !== $group) {
                        continue;
                    }

                    $active = v6ready($m);
                ?>

                <?php if ($active): ?>
                <a class="module"
                   href="<?= v6h($m['file']) ?>">
                <?php else: ?>
                <div class="module off">
                <?php endif; ?>

                    <div class="module-icon">
                        <?= v6h($m['icon']) ?>
                    </div>

                    <h3><?= v6h($m['title']) ?></h3>

                    <p><?= v6h($m['description']) ?></p>

                    <div class="module-foot <?= $active
                        ? 'ready' : 'pending' ?>">
                        <?= $active
                            ? '● BUKA MODUL'
                            : '🔒 MENUNGGU ADAPTASI MULTI-EVENT' ?>
                    </div>

                <?php if ($active): ?>
                </a>
                <?php else: ?>
                </div>
                <?php endif; ?>

            <?php endforeach; ?>

        </div>

    <?php endforeach; ?>

    <section class="panel" style="margin-top:30px">
        <h2>Keamanan Data Kejuaraan</h2>

        <p class="warning">
            Dashboard membaca data berdasarkan Event ID
            dari sesi Admin Event.

            Modul Drawing, Jadwal, Penilaian,
            Pengesahan, dan Laporan yang masih
            menggunakan tabel lama belum diaktifkan
            untuk event baru.

            Hal ini mencegah penggunaan data
            PORPROV 2026 secara tidak sengaja.
        </p>
    </section>

    <?php endif; ?>

    <div class="footer">
        MassKenshi V6 · Dashboard Multi-Event B6.1
    </div>

</main>
</div>

</body>
</html>
