<?php
// export_excel.php
session_start();
require_once 'config.php';

// Validasi Sesi Admin
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

// Header agar browser mendownload file sebagai Excel (.xls)
header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=Laporan_Data_Atlet_Kejuaraan.xls");
header("Pragma: no-cache");
header("Expires: 0");

// Ambil data untuk Sheet 1: Statistik Ringkasan
$stmt_stat = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN jenis_kelamin IN ('Putra', 'L', 'Pria') THEN 1 ELSE 0 END) as total_putra,
        SUM(CASE WHEN jenis_kelamin IN ('Putri', 'P', 'Wanita') THEN 1 ELSE 0 END) as total_putri
    FROM atlet
");
$stat = $stmt_stat->fetch(PDO::FETCH_ASSOC);

// Ringkasan Official / Manager / Pelatih untuk Sheet 1
$stat_official = [
    'total' => 0,
    'manajer' => 0,
    'official' => 0,
    'pelatih' => 0,
];
try {
    $stmt_official = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN LOWER(COALESCE(jabatan,'')) LIKE '%manajer%' THEN 1 ELSE 0 END) AS manajer,
            SUM(CASE WHEN LOWER(COALESCE(jabatan,'')) LIKE '%official%' THEN 1 ELSE 0 END) AS official,
            SUM(CASE WHEN LOWER(COALESCE(jabatan,'')) LIKE '%pelatih%' THEN 1 ELSE 0 END) AS pelatih
        FROM manajer_official
    ");
    $row_official = $stmt_official->fetch(PDO::FETCH_ASSOC) ?: [];
    $stat_official['total'] = (int)($row_official['total'] ?? 0);
    $stat_official['manajer'] = (int)($row_official['manajer'] ?? 0);
    $stat_official['official'] = (int)($row_official['official'] ?? 0);
    $stat_official['pelatih'] = (int)($row_official['pelatih'] ?? 0);
} catch (Throwable $e) {
    // Fail-safe: export atlet tetap berjalan bila tabel official belum tersedia.
}

// Ringkasan Wasit untuk Sheet 1
$stat_wasit = [
    'total' => 0,
    'aktif' => 0,
    'nonaktif' => 0,
];
try {
    $stmt_wasit = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN COALESCE(status_aktif,1) = 1 THEN 1 ELSE 0 END) AS aktif,
            SUM(CASE WHEN COALESCE(status_aktif,1) <> 1 THEN 1 ELSE 0 END) AS nonaktif
        FROM daftar_wasit
    ");
    $row_wasit = $stmt_wasit->fetch(PDO::FETCH_ASSOC) ?: [];
    $stat_wasit['total'] = (int)($row_wasit['total'] ?? 0);
    $stat_wasit['aktif'] = (int)($row_wasit['aktif'] ?? 0);
    $stat_wasit['nonaktif'] = (int)($row_wasit['nonaktif'] ?? 0);
} catch (Throwable $e) {
    // Fail-safe: export atlet tetap berjalan bila tabel wasit belum tersedia.
}

// Ambil data untuk Sheet 2: Berdasarkan Kontingen (Join dengan tabel kontingen)
$stmt_kontingen = $pdo->query("
    SELECT a.*, k.nama_kontingen 
    FROM atlet a 
    JOIN kontingen k ON a.kontingen_id = k.id 
    ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC
");
$atlet_kontingen = $stmt_kontingen->fetchAll(PDO::FETCH_ASSOC);

// Ambil data untuk Sheet 3: Berdasarkan Kelas Pertandingan
// Sumber kelas pertandingan WAJIB dari pemetaan_by_name/master_kelas,
// bukan dari atlet.kategori_tanding karena field atlet tersebut bersifat umum/default.
$stmt_kelas = $pdo->query("
    SELECT
        pbn.id AS pemetaan_id,
        a.id AS atlet_id,
        a.nama_lengkap,
        a.jenis_kelamin,
        a.tingkatan_sabuk,
        k.nama_kontingen,
        COALESCE(
            NULLIF(TRIM(mk.nama_kategori), ''),
            NULLIF(TRIM(pbn.kategori_tanding), ''),
            '-'
        ) AS kelas_pertandingan
    FROM pemetaan_by_name pbn
    INNER JOIN atlet a ON a.id = pbn.atlet_id
    INNER JOIN kontingen k ON k.id = a.kontingen_id
    LEFT JOIN master_kelas mk ON mk.id = pbn.kelas_id
    ORDER BY
        kelas_pertandingan ASC,
        k.nama_kontingen ASC,
        a.nama_lengkap ASC
");
$atlet_kelas = $stmt_kelas->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        table { border-collapse: collapse; width: 100%; font-family: Arial, sans-serif; font-size: 11pt; }
        th { background-color: #b91c1c; color: #ffffff; font-weight: bold; border: 1px solid #000000; padding: 8px; text-align: center; }
        td { border: 1px solid #dddddd; padding: 6px; vertical-align: middle; }
        .title { font-size: 14pt; font-weight: bold; margin-bottom: 10px; color: #b91c1c; }
        .sheet1-layout { border-collapse: separate; border-spacing: 0; width: auto; }
        .sheet1-layout > tbody > tr > td { border: 0; padding: 0 28px 0 0; vertical-align: top; }
        .summary-table { width: 420px; }
        .summary-title { font-size: 12pt; font-weight: bold; color: #1f2937; margin-bottom: 5px; }
    </style>
</head>
<body>

    <!-- ================= SHEET 1: REKAPITULASI JUMLAH ATLET ================= -->
    <br>
    <div class="title">SHEET 1: REKAPITULASI JUMLAH ATLET</div>

    <table class="sheet1-layout">
        <tbody>
            <tr>
                <!-- Rekap Atlet (kiri) -->
                <td>
                    <table class="summary-table">
                        <thead>
                            <tr>
                                <th>Keterangan Kategori</th>
                                <th>Jumlah (Orang)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><b>Total Atlet Putra (L)</b></td>
                                <td align="center"><b><?= $stat['total_putra'] ?? 0; ?></b></td>
                            </tr>
                            <tr>
                                <td><b>Total Atlet Putri (P)</b></td>
                                <td align="center"><b><?= $stat['total_putri'] ?? 0; ?></b></td>
                            </tr>
                            <tr style="background-color: #f3f4f6;">
                                <td><b>TOTAL KESELURUHAN ATLET</b></td>
                                <td align="center"><b><?= $stat['total'] ?? 0; ?></b></td>
                            </tr>
                        </tbody>
                    </table>
                </td>

                <!-- Rekap Official/Manager & Wasit (kanan) -->
                <td>
                    <div class="summary-title">REKAPITULASI OFFICIAL / MANAGER & WASIT</div>
                    <table class="summary-table">
                        <thead>
                            <tr>
                                <th>Keterangan Kategori</th>
                                <th>Jumlah (Orang)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><b>Manager / Manajer</b></td>
                                <td align="center"><b><?= $stat_official['manajer']; ?></b></td>
                            </tr>
                            <tr>
                                <td><b>Official</b></td>
                                <td align="center"><b><?= $stat_official['official']; ?></b></td>
                            </tr>
                            <tr>
                                <td><b>Pelatih</b></td>
                                <td align="center"><b><?= $stat_official['pelatih']; ?></b></td>
                            </tr>
                            <tr style="background-color: #f3f4f6;">
                                <td><b>TOTAL OFFICIAL / MANAGER / PELATIH</b></td>
                                <td align="center"><b><?= $stat_official['total']; ?></b></td>
                            </tr>
                            <tr>
                                <td><b>Total Wasit</b></td>
                                <td align="center"><b><?= $stat_wasit['total']; ?></b></td>
                            </tr>
                            <tr>
                                <td><b>Wasit Aktif</b></td>
                                <td align="center"><b><?= $stat_wasit['aktif']; ?></b></td>
                            </tr>
                            <tr>
                                <td><b>Wasit Nonaktif</b></td>
                                <td align="center"><b><?= $stat_wasit['nonaktif']; ?></b></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>

    <br><br><hr><br>

    <!-- ================= SHEET 2: BERDASARKAN KONTINGEN ================= -->
    <div class="title">SHEET 2: DATA ATLET BERDASARKAN KONTINGEN</div>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Kontingen / Dojo</th>
                <th>Nama Lengkap Atlet</th>
                <th>Gender</th>
                <th>Tingkatan Sabuk</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($atlet_kontingen) > 0): ?>
                <?php $no = 1; foreach ($atlet_kontingen as $row): ?>
                <tr>
                    <td align="center"><?= $no++; ?></td>
                    <td><b><?= htmlspecialchars($row['nama_kontingen']); ?></b></td>
                    <td><?= htmlspecialchars($row['nama_lengkap']); ?></td>
                    <td align="center"><?= htmlspecialchars($row['jenis_kelamin']); ?></td>
                    <td align="center"><?= htmlspecialchars($row['tingkatan_sabuk']); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="5" align="center">Belum ada data atlet terdaftar.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <br><br><hr><br>

    <!-- ================= SHEET 3: BERDASARKAN KELAS PERTANDINGAN ================= -->
    <div class="title">SHEET 3: DATA ATLET BERDASARKAN KELAS PERTANDINGAN</div>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Kelas Pertandingan</th>
                <th>Nama Lengkap Atlet</th>
                <th>Kontingen / Dojo</th>
                <th>Gender</th>
                <th>Tingkatan Sabuk</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($atlet_kelas) > 0): ?>
                <?php $no = 1; foreach ($atlet_kelas as $row): ?>
                <tr>
                    <td align="center"><?= $no++; ?></td>
                    <td><b><?= htmlspecialchars($row['kelas_pertandingan']); ?></b></td>
                    <td><?= htmlspecialchars($row['nama_lengkap']); ?></td>
                    <td><?= htmlspecialchars($row['nama_kontingen']); ?></td>
                    <td align="center"><?= htmlspecialchars($row['jenis_kelamin']); ?></td>
                    <td align="center"><?= htmlspecialchars($row['tingkatan_sabuk']); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6" align="center">Belum ada data atlet terdaftar.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

</body>
</html>