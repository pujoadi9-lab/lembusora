<?php
if (!function_exists('mkPitaResolveKelasIdByRundown')) {
    function mkPitaResolveKelasIdByRundown(PDO $pdo, int $rundownId): int {
        if ($rundownId <= 0) return 0;
        try {
            $st = $pdo->prepare("SELECT master_kelas_id FROM rundown_detail WHERE id=? LIMIT 1");
            $st->execute([$rundownId]);
            return max(0, (int)$st->fetchColumn());
        } catch (Throwable $e) { return 0; }
    }
}
if (!function_exists('mkPitaKelasIsDoubleElim')) {
    function mkPitaKelasIsDoubleElim(PDO $pdo, int $kelasId): bool {
        if ($kelasId <= 0) return false;
        try {
            $st = $pdo->prepare("SELECT 1 FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(COALESCE(babak,'')))='DOUBLE_ELIM' LIMIT 1");
            $st->execute([$kelasId]);
            return (bool)$st->fetchColumn();
        } catch (Throwable $e) { return false; }
    }
}
if (!function_exists('mkShouldShowPita')) {
    function mkShouldShowPita(PDO $pdo, string $jenisLomba, int $kelasId=0, int $rundownId=0): bool {
        $jenis = strtolower(trim($jenisLomba));
        if ($jenis === 'randori' || str_contains($jenis,'randori')) return true;
        if ($kelasId <= 0 && $rundownId > 0) $kelasId = mkPitaResolveKelasIdByRundown($pdo,$rundownId);
        return mkPitaKelasIsDoubleElim($pdo,$kelasId);
    }
}
if (!function_exists('mkPitaDisplayLabel')) {
    function mkPitaDisplayLabel(PDO $pdo,string $jenisLomba,string $kategori,string $sudut,int $kelasId=0,int $rundownId=0): string {
        $s=strtolower(trim($sudut));
        if($s==='aka')$s='merah'; if($s==='shiro')$s='putih';
        if(!in_array($s,['merah','putih'],true))$s='merah';
        if(mkShouldShowPita($pdo,$jenisLomba,$kelasId,$rundownId)){
            return $s==='putih'?'PITA PUTIH':'PITA MERAH';
        }
        return str_contains(strtolower($kategori),'tandoku')?'TANDOKU':'EMBU';
    }
}
