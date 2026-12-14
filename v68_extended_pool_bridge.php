<?php
/**
 * MassKenshi V68 - Bridge resolver Extended Embu Pool.
 * Menjembatani resolver V58 lama (>36 = manual) dengan rule V67 (maks 9/pool, 5-9 pool).
 */
declare(strict_types=1);

if (!function_exists('mkV68ResolveExtendedEmbu')) {
    function mkV68ResolveExtendedEmbu(PDO $pdo, array $kelas, int $jumlahPeserta, array $resolved): array
    {
        $jenis = strtoupper(trim((string)($kelas['jenis_lomba'] ?? '')));
        $mode  = strtoupper(trim((string)($kelas['aturan_sistem_mode'] ?? 'FOLLOW')));

        // Snapshot/override yang sudah valid tetap authoritative.
        if (!empty($resolved['valid'])) return $resolved;
        if ($jenis !== 'EMBU' || $mode !== 'FOLLOW') return $resolved;
        if ($jumlahPeserta <= 36 || $jumlahPeserta > 81) return $resolved;
        if (!function_exists('mkAturanPool') || !function_exists('mkLoadAturanAktif')) return $resolved;

        $cfg = mkLoadAturanAktif($pdo);
        $rule = mkAturanPool('EMBU', $jumlahPeserta, $cfg);
        if (empty($rule['valid']) || strtolower((string)($rule['kode_sistem'] ?? '')) !== 'pool') {
            return $resolved;
        }

        return array_merge($resolved, [
            'valid' => true,
            'sumber' => 'FOLLOW_AUTO',
            'source' => 'FOLLOW_AUTO',
            'sistem' => 'Babak Penyisihan (Pool)',
            'sistem_efektif' => 'Babak Penyisihan (Pool)',
            'nama_sistem' => 'Penyisihan Pool + Final',
            'kode' => 'pool',
            'kode_sistem' => 'pool',
            'jumlah_pool' => (int)($rule['jumlah_pool'] ?? 0),
            'pool_labels' => (array)($rule['pool_labels'] ?? []),
            'kuota_pool' => (array)($rule['kuota_pool'] ?? []),
            'lolos_per_pool' => (int)($rule['lolos_per_pool'] ?? 0),
            'wildcard_runner_up' => (int)($rule['wildcard_runner_up'] ?? 0),
            'jumlah_finalis' => (int)($rule['jumlah_finalis'] ?? 0),
            'extended_pool_rule' => true,
            'keterangan' => (string)($rule['pesan'] ?? 'Extended Embu Pool V68 aktif.'),
            'pesan' => (string)($rule['pesan'] ?? 'Extended Embu Pool V68 aktif.'),
            'v68_bridge' => true,
        ]);
    }
}
