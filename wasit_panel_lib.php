<?php
// wasit_panel_lib.php - helper ringan Panel Wasit & Cadangan.
// Tidak menjalankan CREATE/ALTER TABLE. Jalankan INSTALL_PANEL_WASIT.sql sekali sebelum digunakan.

if (!function_exists('mwPanelTablesReady')) {
    function mwPanelTablesReady(PDO $pdo): bool {
        try {
            $pdo->query("SELECT court_id, posisi_juri FROM wasit_panel_assignment LIMIT 1");
            $pdo->query("SELECT id FROM wasit_panel_history LIMIT 1");
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('mwPanelJudgeName')) {
    function mwPanelJudgeName(PDO $pdo, ?int $wasitId): string {
        if (!$wasitId) return '';
        try {
            $st = $pdo->prepare("SELECT nama FROM daftar_wasit WHERE id=? LIMIT 1");
            $st->execute([$wasitId]);
            return trim((string)$st->fetchColumn());
        } catch (Throwable $e) {
            return '';
        }
    }
}

if (!function_exists('mwPanelCurrentSession')) {
    function mwPanelCurrentSession(PDO $pdo, int $courtId): array {
        try {
            $st = $pdo->prepare("SELECT peserta_id, active_corner FROM session_matras WHERE court_id=? LIMIT 1");
            $st->execute([$courtId]);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            return [
                'peserta_id' => (int)($row['peserta_id'] ?? 0),
                'active_corner' => strtolower(trim((string)($row['active_corner'] ?? 'merah'))) === 'putih' ? 'putih' : 'merah',
            ];
        } catch (Throwable $e) {
            return ['peserta_id'=>0, 'active_corner'=>'merah'];
        }
    }
}

if (!function_exists('mwPanelInsertHistory')) {
    function mwPanelInsertHistory(PDO $pdo, array $d): void {
        try {
            $st = $pdo->prepare("INSERT INTO wasit_panel_history
                (court_id,posisi_juri,old_wasit_id,old_wasit_nama,new_wasit_id,new_wasit_nama,action,reason,peserta_id,changed_by,created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,NOW())");
            $st->execute([
                (int)($d['court_id'] ?? 0),
                (int)($d['posisi_juri'] ?? 0),
                $d['old_wasit_id'] ?: null,
                (string)($d['old_wasit_nama'] ?? ''),
                $d['new_wasit_id'] ?: null,
                (string)($d['new_wasit_nama'] ?? ''),
                (string)($d['action'] ?? 'CHANGE'),
                (string)($d['reason'] ?? ''),
                !empty($d['peserta_id']) ? (int)$d['peserta_id'] : null,
                (string)($d['changed_by'] ?? ''),
            ]);
        } catch (Throwable $e) {
            // History tidak boleh memutus alur panel pertandingan.
        }
    }
}

if (!function_exists('mwPanelPromotePendingForCourt')) {
    function mwPanelPromotePendingForCourt(PDO $pdo, int $courtId): int {
        if ($courtId <= 0 || !mwPanelTablesReady($pdo)) return 0;
        $current = mwPanelCurrentSession($pdo, $courtId);
        $pesertaId = (int)$current['peserta_id'];
        $promoted = 0;

        try {
            $st = $pdo->prepare("SELECT * FROM wasit_panel_assignment WHERE court_id=? AND pending_wasit_id IS NOT NULL ORDER BY posisi_juri");
            $st->execute([$courtId]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $after = (int)($row['pending_after_peserta_id'] ?? 0);
                // Pergantian normal efektif setelah partai lama selesai/berganti.
                if ($after > 0 && $pesertaId > 0 && $pesertaId === $after) continue;

                $oldId = (int)($row['wasit_id'] ?? 0);
                $newId = (int)($row['pending_wasit_id'] ?? 0);
                if ($newId <= 0) continue;
                $oldName = mwPanelJudgeName($pdo, $oldId);
                $newName = mwPanelJudgeName($pdo, $newId);
                $changedBy = (string)($row['pending_requested_by'] ?? 'Koordinator Wasit');

                $up = $pdo->prepare("UPDATE wasit_panel_assignment
                    SET wasit_id=pending_wasit_id,
                        assignment_version=assignment_version+1,
                        assigned_at=NOW(), assigned_by=COALESCE(NULLIF(pending_requested_by,''), assigned_by),
                        pending_wasit_id=NULL, pending_after_peserta_id=NULL,
                        pending_requested_at=NULL, pending_requested_by=NULL
                    WHERE court_id=? AND posisi_juri=? AND pending_wasit_id=?");
                $up->execute([$courtId, (int)$row['posisi_juri'], $newId]);
                if ($up->rowCount() > 0) {
                    $promoted++;
                    mwPanelInsertHistory($pdo, [
                        'court_id'=>$courtId,
                        'posisi_juri'=>(int)$row['posisi_juri'],
                        'old_wasit_id'=>$oldId,
                        'old_wasit_nama'=>$oldName,
                        'new_wasit_id'=>$newId,
                        'new_wasit_nama'=>$newName,
                        'action'=>'AUTO_NEXT_MATCH',
                        'reason'=>'Pergantian normal efektif mulai partai berikutnya.',
                        'peserta_id'=>$pesertaId,
                        'changed_by'=>$changedBy,
                    ]);
                }
            }
        } catch (Throwable $e) {}
        return $promoted;
    }
}

if (!function_exists('mwPanelGetAssignmentForWasit')) {
    function mwPanelGetAssignmentForWasit(PDO $pdo, int $courtId, int $wasitId, bool $resolvePending = true): array {
        $base = [
            'ready'=>false, 'active'=>false, 'pending'=>false, 'role'=>'cadangan',
            'posisi_juri'=>0, 'assignment_version'=>0, 'pending_after_peserta_id'=>0,
        ];
        if ($courtId <= 0 || $wasitId <= 0 || !mwPanelTablesReady($pdo)) return $base;
        if ($resolvePending) mwPanelPromotePendingForCourt($pdo, $courtId);

        try {
            $st = $pdo->prepare("SELECT court_id,posisi_juri,wasit_id,assignment_version,pending_wasit_id,pending_after_peserta_id
                                 FROM wasit_panel_assignment
                                 WHERE court_id=? AND (wasit_id=? OR pending_wasit_id=?)
                                 ORDER BY CASE WHEN wasit_id=? THEN 0 ELSE 1 END, posisi_juri
                                 LIMIT 1");
            $st->execute([$courtId,$wasitId,$wasitId,$wasitId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) return array_merge($base, ['ready'=>true]);

            $isActive = (int)($row['wasit_id'] ?? 0) === $wasitId;
            $isPending = (int)($row['pending_wasit_id'] ?? 0) === $wasitId && !$isActive;
            return [
                'ready'=>true,
                'active'=>$isActive,
                'pending'=>$isPending,
                'role'=>$isActive ? 'juri' : 'cadangan',
                'posisi_juri'=>$isActive ? (int)$row['posisi_juri'] : 0,
                'pending_posisi_juri'=>$isPending ? (int)$row['posisi_juri'] : 0,
                'assignment_version'=>(int)($row['assignment_version'] ?? 0),
                'pending_after_peserta_id'=>(int)($row['pending_after_peserta_id'] ?? 0),
            ];
        } catch (Throwable $e) {
            return $base;
        }
    }
}

if (!function_exists('mwPanelValidateActiveJudge')) {
    function mwPanelValidateActiveJudge(PDO $pdo, int $courtId, int $wasitId, int $requestedPos): array {
        $asg = mwPanelGetAssignmentForWasit($pdo, $courtId, $wasitId, true);
        if (empty($asg['ready'])) throw new RuntimeException('Panel Wasit belum terpasang. Jalankan INSTALL_PANEL_WASIT.sql.');
        if (empty($asg['active'])) throw new RuntimeException('Anda sedang berstatus CADANGAN / tidak lagi aktif pada panel Court ini. Nilai tidak dikirim.');
        $dbPos = (int)($asg['posisi_juri'] ?? 0);
        if ($dbPos < 1 || $dbPos > 5 || $requestedPos !== $dbPos) {
            throw new RuntimeException('Penugasan Juri berubah. Tunggu sinkronisasi atau muat ulang Dashboard Wasit.');
        }
        return $asg;
    }
}
