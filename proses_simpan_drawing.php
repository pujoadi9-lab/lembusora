<?php
// MASSKENSHI V68 EXTENDED EMBU POOL SAVE A-I
// proses_simpan_drawing.php
session_start();
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['status' => 'error', 'message' => 'Sesi tidak valid atau telah berakhir.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Metode request tidak diizinkan.']);
    exit;
}

$json_data = file_get_contents('php://input');
$data = json_decode($json_data, true);

$sistem_tanding = isset($data['sistem']) ? trim($data['sistem']) : 'final_langsung';

if (!isset($data['kelas_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'ID kelas pertandingan tidak valid.']);
    exit;
}

$kelas_id = intval($data['kelas_id']);

// Pemetaan kode sistem dari frontend ke teks standar database master_kelas
$sistem_text_map = [
    'gugur' => 'Sistem Gugur (Single Elimination)',
    'double_elim' => 'Double Eliminasi',
    'final_langsung' => '1 x Main',
    'dua_kali' => 'Babak 1 Babak 2 (Non Pool)',
    'pool' => 'Babak Penyisihan (Pool)'
];
$sistem_text = $sistem_text_map[$sistem_tanding] ?? 'Sistem Gugur (Single Elimination)';

try {
    $pdo->beginTransaction();

    $stmt_k = $pdo->prepare("SELECT nama_kategori FROM master_kelas WHERE id = :kelas_id");
    $stmt_k->execute([':kelas_id' => $kelas_id]);
    $kelas = $stmt_k->fetch(PDO::FETCH_ASSOC);

    if (!$kelas) {
        throw new Exception("Kelas pertandingan tidak ditemukan.");
    }

    // Hapus riwayat hasil drawing lama untuk kelas ini
    $stmt_hapus = $pdo->prepare("DELETE FROM hasil_drawing WHERE kelas_id = :kelas_id");
    $stmt_hapus->execute([':kelas_id' => $kelas_id]);

    $stmt_insert = $pdo->prepare("INSERT INTO hasil_drawing (kelas_id, peserta_id, nomor_undian, babak) VALUES (:kelas_id, :peserta_id, :nomor_undian, :babak)");

    if ($sistem_tanding === 'dua_kali') {
        if (empty($data['game1']) || empty($data['game2'])) {
            throw new Exception("Data Penampilan 1 dan 2 tidak lengkap.");
        }
        foreach ($data['game1'] as $p) {
            $p_id = intval($p['id']);
            $no_undian = intval($p['nomor_undian']);
            $stmt_insert->execute([':kelas_id' => $kelas_id, ':peserta_id' => $p_id, ':nomor_undian' => $no_undian, ':babak' => 'GAME_1']);
        }
        foreach ($data['game2'] as $p) {
            $p_id = intval($p['id']);
            $no_undian = intval($p['nomor_undian']);
            $stmt_insert->execute([':kelas_id' => $kelas_id, ':peserta_id' => $p_id, ':nomor_undian' => $no_undian, ':babak' => 'GAME_2']);
        }
    } elseif ($sistem_tanding === 'pool') {
        // V68: format utama frontend adalah object:
        // pools: { POOL_A:[...], POOL_B:[...], ... POOL_I:[...] }
        // Legacy poolA/poolB tetap diterima untuk kompatibilitas.
        $pools = [];

        if (!empty($data['pools']) && is_array($data['pools'])) {
            foreach ($data['pools'] as $label => $rows) {
                $label = strtoupper(trim((string)$label));
                if (!preg_match('/^POOL_[A-I]$/', $label)) {
                    throw new Exception("Label pool tidak valid: ".$label);
                }
                if (!is_array($rows) || empty($rows)) {
                    throw new Exception("Data ".$label." kosong atau tidak valid.");
                }
                $pools[$label] = $rows;
            }
        } else {
            if (!empty($data['poolA']) && is_array($data['poolA'])) $pools['POOL_A'] = $data['poolA'];
            if (!empty($data['poolB']) && is_array($data['poolB'])) $pools['POOL_B'] = $data['poolB'];
        }

        if (count($pools) < 2 || count($pools) > 9) {
            throw new Exception("Jumlah pool harus 2 sampai 9.");
        }

        ksort($pools);
        $seenPeserta = [];

        foreach ($pools as $label => $rows) {
            foreach ($rows as $idx => $p) {
                $p_id = intval($p['id'] ?? 0);
                if ($p_id <= 0) {
                    throw new Exception("ID peserta tidak valid pada ".$label.".");
                }
                if (isset($seenPeserta[$p_id])) {
                    throw new Exception("Peserta ID ".$p_id." muncul lebih dari satu pool.");
                }
                $seenPeserta[$p_id] = true;

                $no_undian = intval($p['nomor_undian'] ?? ($idx + 1));
                if ($no_undian <= 0) $no_undian = $idx + 1;

                $stmt_insert->execute([
                    ':kelas_id' => $kelas_id,
                    ':peserta_id' => $p_id,
                    ':nomor_undian' => $no_undian,
                    ':babak' => $label
                ]);
            }
        }
    } else {
        if (empty($data['peserta'])) {
            throw new Exception("Data peserta drawing tidak lengkap.");
        }
        $babak_label = ($sistem_tanding === 'double_elim') ? 'DOUBLE_ELIM' : (($sistem_tanding === 'gugur') ? 'GUGUR' : 'FINAL_LANGSUNG');
        foreach ($data['peserta'] as $idx => $p) {
            $p_id = intval($p['id']);
            $no_undian = intval($p['nomor_undian'] ?? ($idx + 1));
            $stmt_insert->execute([':kelas_id' => $kelas_id, ':peserta_id' => $p_id, ':nomor_undian' => $no_undian, ':babak' => $babak_label]);
        }
    }

    // Perbarui status_drawing DAN sistem_pertandingan secara bersamaan di master_kelas
    $stmt_update_kelas = $pdo->prepare("UPDATE master_kelas SET status_drawing = 'Sudah Diundi', sistem_pertandingan = :sistem_teks WHERE id = :kelas_id");
    $stmt_update_kelas->execute([
        ':sistem_teks' => $sistem_text,
        ':kelas_id'    => $kelas_id
    ]);

    $pdo->commit();

    echo json_encode([
        'status'  => 'success',
        'message' => 'Bagan dan sistem pertandingan berhasil disimpan!',
        'extended_embu_pool_v68' => ($sistem_tanding === 'pool'),
        'jumlah_pool' => isset($pools) && is_array($pools) ? count($pools) : 0
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'status'  => 'error', 
        'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()
    ]);
}
?>