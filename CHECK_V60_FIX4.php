<?php
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
$dir = __DIR__;
$entry = $dir . '/drawing_bagan.php';
$core = $dir . '/drawing_bagan_core_v58.php';
function rd($p){ if(!is_file($p)) return ''; $s=file_get_contents($p); if($s===false) return ''; $s=preg_replace('/^\xEF\xBB\xBF/','',$s)??$s; return str_replace(["\r\n","\r"],"\n",$s);} 
$entryText = rd($entry);
$target = (stripos($entryText,'drawing_bagan_core_v58.php') !== false) ? $core : $entry;
$text = rd($target);
$checks = [
    'MASSKENSHI V60 FIX4 PROFESSIONAL POOL BRACKET',
    'Visual Bagan Profesional',
    'Bracket Penyisihan',
    'v60BracketNode(',
    'FINAL STAGE',
];
echo "MASSKENSHI V60 FIX4 - CHECKER\n";
echo "================================\n\n";
echo "Target file: " . basename($target) . "\n\n";
$ok = true;
foreach($checks as $c){
    if(strpos($text,$c)!==false){ echo "[OK] {$c}\n"; }
    else { echo "[GAGAL] {$c}\n"; $ok=false; }
}
echo "\n";
echo $ok ? "STATUS: LULUS - V60 FIX4 terpasang.\n" : "STATUS: GAGAL - marker FIX4 belum lengkap.\n";
