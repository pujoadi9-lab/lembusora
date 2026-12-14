<?php
// SAFE INPUT PENILAIAN V1 - V68 schema is installed once by installer, never from live scoring request.
/**
 * MassKenshi V68.1 - Auto Finalis Embu Pool + Fresh Pool Cycle Gate
 *
 * Prinsip:
 * - Menunggu SEMUA nilai penyisihan pool resmi tersimpan di hasil_embu.
 * - Nilai lama sebelum drawing Pool terbaru TIDAK dihitung sebagai hasil penyisihan siklus baru.
 * - Ranking per pool: total -> T 3 juri aktif -> K+T Juri 1 -> T Juri 1.
 * - 2 pool : Top 4/pool = 8 finalis.
 * - 3 pool : Top 3/pool = 9 finalis.
 * - 4 pool : Top 2/pool = 8 finalis.
 * - 5 pool : Juara tiap pool + 3 runner-up terbaik lintas pool = 8.
 * - 6 pool : Juara tiap pool + 2 runner-up terbaik = 8.
 * - 7 pool : Juara tiap pool + 1 runner-up terbaik = 8.
 * - 8 pool : Juara tiap pool = 8.
 * - 9 pool : Juara tiap pool = 9.
 *
 * Bila seluruh metrik tie-break masih identik tepat di batas kelolosan,
 * sistem TIDAK memilih secara sembarang: status NEEDS_DECISION.
 */
declare(strict_types=1);
require_once __DIR__.'/v69_final_drawing_core.php';

if (!function_exists('mkV68FinalisEnsureSchema')) {
    function mkV68FinalisEnsureSchema(PDO $pdo): void
    {
        // SAFE INPUT PENILAIAN V1:
        // Schema `embu_pool_finalis` dan `embu_pool_final_state` dibuat sekali oleh installer.
        // Live scoring tidak boleh menjalankan CREATE/ALTER TABLE karena dapat menimbulkan
        // metadata lock pada shared hosting. Checker memastikan kedua tabel tersedia.
        return;
    }
}

if (!function_exists('mkV68IsKtV2')) {
    function mkV68IsKtV2(array $j): bool
    {
        return (int)($j['kt_version'] ?? 0) >= 2 || array_key_exists('k_total',$j) || array_key_exists('t_teknik',$j);
    }
}
if (!function_exists('mkV68JudgeK')) {
    function mkV68JudgeK(array $j): float
    {
        if (mkV68IsKtV2($j)) {
            if (array_key_exists('k_total',$j)) return (float)$j['k_total'];
            if (array_key_exists('komposisi',$j)) return (float)$j['komposisi'];
            return (float)($j['subtotal'] ?? 0);
        }
        if (array_key_exists('subtotal',$j)) return (float)$j['subtotal'];
        return (float)($j['komposisi'] ?? 0) + (float)($j['teknik'] ?? 0);
    }
}
if (!function_exists('mkV68JudgeT')) {
    function mkV68JudgeT(array $j): float
    {
        if (mkV68IsKtV2($j)) {
            if (array_key_exists('t_teknik',$j)) return (float)$j['t_teknik'];
            return (float)($j['teknik'] ?? 0);
        }
        return (float)($j['komposisi'] ?? 0);
    }
}
if (!function_exists('mkV68ScoreMetrics')) {
    function mkV68ScoreMetrics(float $total, $detailJson): array
    {
        $decoded = json_decode((string)$detailJson, true);
        if (!is_array($decoded)) $decoded = [];
        $rows=[]; $hasFlag=false; $j1kt=0.0; $j1t=0.0;
        foreach ($decoded as $idx=>$j) {
            if (!is_array($j)) continue;
            if (array_key_exists('dianulir',$j)) $hasFlag=true;
            $pos=(int)($j['juri'] ?? $j['posisi'] ?? $j['posisi_juri'] ?? ($idx+1));
            $k=mkV68JudgeK($j); $t=mkV68JudgeT($j);
            if ($pos===1) { $j1kt=$k+$t; $j1t=$t; }
            $rows[]=['idx'=>(int)$idx,'k'=>$k,'t'=>$t,'dianulir'=>!empty($j['dianulir'])];
        }
        $t3=0.0;
        if ($hasFlag) {
            $aktif=array_values(array_filter($rows, static fn($r)=>empty($r['dianulir'])));
            if (count($aktif)===3) $t3=array_sum(array_map(static fn($r)=>(float)$r['t'],$aktif));
        }
        if ($t3==0.0 && count($rows)===5) {
            usort($rows, static function($a,$b){
                if (abs((float)$a['k']-(float)$b['k'])<0.00001) return (int)$a['idx'] <=> (int)$b['idx'];
                return (float)$a['k'] <=> (float)$b['k'];
            });
            $t3=(float)$rows[1]['t']+(float)$rows[2]['t']+(float)$rows[3]['t'];
        } elseif ($t3==0.0 && $rows) {
            $t3=array_sum(array_map(static fn($r)=>(float)$r['t'],$rows));
        }
        return ['total'=>$total,'t3'=>$t3,'j1kt'=>$j1kt,'j1t'=>$j1t];
    }
}
if (!function_exists('mkV68ScoreCompare')) {
    function mkV68ScoreCompare(array $a, array $b): int
    {
        foreach (['total','t3','j1kt','j1t'] as $k) {
            $av=(float)($a[$k]??0); $bv=(float)($b[$k]??0);
            if (abs($av-$bv)>0.00001) return $av>$bv ? -1 : 1; // desc
        }
        return 0;
    }
}
if (!function_exists('mkV68PoolRule')) {
    function mkV68PoolRule(int $poolCount): array
    {
        $map=[
            2=>['direct'=>4,'wildcard'=>0,'final'=>8],
            3=>['direct'=>3,'wildcard'=>0,'final'=>9],
            4=>['direct'=>2,'wildcard'=>0,'final'=>8],
            5=>['direct'=>1,'wildcard'=>3,'final'=>8],
            6=>['direct'=>1,'wildcard'=>2,'final'=>8],
            7=>['direct'=>1,'wildcard'=>1,'final'=>8],
            8=>['direct'=>1,'wildcard'=>0,'final'=>8],
            9=>['direct'=>1,'wildcard'=>0,'final'=>9],
        ];
        return $map[$poolCount] ?? ['direct'=>0,'wildcard'=>0,'final'=>0];
    }
}
if (!function_exists('mkV68SetFinalState')) {
    function mkV68SetFinalState(PDO $pdo,int $kelasId,string $status,int $poolCount,int $expected,int $scored,int $finalCount,string $message): void
    {
        $st=$pdo->prepare("INSERT INTO embu_pool_final_state (kelas_id,status,jumlah_pool,expected_scores,scored_count,jumlah_finalis,message)
                          VALUES (?,?,?,?,?,?,?)
                          ON DUPLICATE KEY UPDATE status=VALUES(status),jumlah_pool=VALUES(jumlah_pool),expected_scores=VALUES(expected_scores),scored_count=VALUES(scored_count),jumlah_finalis=VALUES(jumlah_finalis),message=VALUES(message),updated_at=CURRENT_TIMESTAMP");
        $st->execute([$kelasId,$status,$poolCount,$expected,$scored,$finalCount,$message]);
    }
}
if (!function_exists('mkV68FinalAlreadyStarted')) {
    function mkV68FinalAlreadyStarted(PDO $pdo,int $kelasId): bool
    {
        try {
            $st=$pdo->prepare("SELECT rd.id FROM rundown_detail rd WHERE rd.master_kelas_id=? AND UPPER(TRIM(rd.keterangan_partai)) LIKE 'FINAL %' LIMIT 100");
            $st->execute([$kelasId]);
            $ids=array_map('intval',$st->fetchAll(PDO::FETCH_COLUMN));
            if (!$ids) return false;
            $ph=implode(',',array_fill(0,count($ids),'?'));
            $q=$pdo->prepare("SELECT 1 FROM hasil_embu WHERE peserta_id IN ($ph) LIMIT 1");
            $q->execute($ids);
            if ($q->fetchColumn()) return true;
            try {
                $q2=$pdo->prepare("SELECT 1 FROM panitera_assignment_state WHERE rundown_id IN ($ph) AND status IN ('active','done') LIMIT 1");
                $q2->execute($ids);
                if ($q2->fetchColumn()) return true;
            } catch (Throwable $ignore) {}
        } catch (Throwable $e) {}
        return false;
    }
}
if (!function_exists('mkV68AutoSyncEmbuPoolFinalis')) {
    function mkV68AutoSyncEmbuPoolFinalis(PDO $pdo,int $kelasId): array
    {
        mkV68FinalisEnsureSchema($pdo);
        if ($kelasId<=0) return ['status'=>'NOT_APPLICABLE','message'=>'Kelas tidak valid.'];

        $st=$pdo->prepare("SELECT peserta_id,nomor_undian,UPPER(TRIM(babak)) babak,created_at FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak)) REGEXP '^POOL_[A-I]$' ORDER BY babak,nomor_undian,id");
        $st->execute([$kelasId]);
        $draw=$st->fetchAll(PDO::FETCH_ASSOC);
        if (!$draw) return ['status'=>'NOT_APPLICABLE','message'=>'Kelas bukan Embu Pool atau drawing pool belum tersimpan.'];

        // V68.1: drawing Pool terbaru menjadi batas waktu siklus pertandingan.
        // Nilai/final state yang lebih tua adalah histori siklus sebelumnya dan tidak
        // boleh membuat FINAL tampak siap pada Pool yang baru saja diundi.
        $poolDrawAtV681 = '';
        foreach ($draw as $drV681) {
            $caV681 = trim((string)($drV681['created_at'] ?? ''));
            if ($caV681 !== '' && ($poolDrawAtV681 === '' || strtotime($caV681) > strtotime($poolDrawAtV681))) {
                $poolDrawAtV681 = $caV681;
            }
        }

        // Reset HANYA current-state Final V69 bila state itu terbukti lebih tua
        // daripada drawing Pool terbaru. Audit/hasil/nilai pertandingan tidak dihapus.
        try {
            $stV69Fresh = $pdo->prepare("SELECT status,current_round,locked_at,updated_at FROM embu_final_drawing_state WHERE kelas_id=? LIMIT 1");
            $stV69Fresh->execute([$kelasId]);
            $v69Fresh = $stV69Fresh->fetch(PDO::FETCH_ASSOC);

            if ($v69Fresh) {
                $v69StateAt = trim((string)(($v69Fresh['locked_at'] ?? '') ?: ($v69Fresh['updated_at'] ?? '')));
                $v69IsStale = (
                    $poolDrawAtV681 !== ''
                    && $v69StateAt !== ''
                    && strtotime($v69StateAt) < strtotime($poolDrawAtV681)
                );

                if ($v69IsStale) {
                    $pdo->prepare("UPDATE embu_final_drawing_state
                                   SET status='READY',current_round=0,final_count=0,final_hash=NULL,locked_at=NULL
                                   WHERE kelas_id=?")->execute([$kelasId]);
                } elseif (strtoupper(trim((string)($v69Fresh['status'] ?? 'READY'))) === 'LOCKED') {
                    return ['status'=>'LOCKED','message'=>'Drawing Final V69 sudah dikunci; daftar/urutan final tidak diubah otomatis.'];
                }
            }
        } catch (Throwable $ignore) {}

        $poolLabels=array_values(array_unique(array_map(static fn($r)=>(string)$r['babak'],$draw)));
        sort($poolLabels,SORT_STRING);
        $poolCount=count($poolLabels);
        $rule=mkV68PoolRule($poolCount);
        if ($rule['final']<=0) return ['status'=>'NOT_APPLICABLE','message'=>'Jumlah pool tidak didukung Auto Finalis V68.'];

        // Map rundown penyisihan: POOL A • Tampil No. N => rundown id.
        $stRd=$pdo->prepare("SELECT id,keterangan_partai,atlet_merah FROM rundown_detail WHERE master_kelas_id=? ORDER BY id ASC");
        $stRd->execute([$kelasId]);
        $rdMap=[];
        foreach ($stRd->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $ket=trim((string)($r['keterangan_partai']??''));
            if (!preg_match('/^POOL\s+([A-I])\s*.*?Tampil\s+No\.?\s*(\d+)/iu',$ket,$m)) continue;
            $key='POOL_'.strtoupper($m[1]).'|'.(int)$m[2];
            $rdMap[$key]=['id'=>(int)$r['id'],'nama'=>(string)($r['atlet_merah']??'')];
        }

        $rdIds=[]; $participants=[];
        foreach ($draw as $d) {
            $key=(string)$d['babak'].'|'.(int)$d['nomor_undian'];
            $rd=$rdMap[$key]??null;
            $row=[
                'peserta_id'=>(int)$d['peserta_id'],
                'nomor_undian'=>(int)$d['nomor_undian'],
                'pool'=>(string)$d['babak'],
                'rundown_id'=>(int)($rd['id']??0),
                'nama'=>(string)($rd['nama']??('Peserta #'.(int)$d['peserta_id'])),
            ];
            $participants[]=$row;
            if ($row['rundown_id']>0) $rdIds[$row['rundown_id']]=true;
        }

        $scoreMap=[];
        if ($rdIds) {
            $ids=array_keys($rdIds); $ph=implode(',',array_fill(0,count($ids),'?'));
            $args=array_merge([$kelasId],$ids);

            $freshWhereV681 = '';
            if ($poolDrawAtV681 !== '') {
                $freshWhereV681 = ' AND created_at >= ?';
                $args[] = $poolDrawAtV681;
            }

            $q=$pdo->prepare("SELECT id,peserta_id,total_nilai,detail_juri,detail_juri_merah,created_at
                              FROM hasil_embu
                              WHERE kelas_id=? AND peserta_id IN ($ph)" . $freshWhereV681 . "
                              ORDER BY id ASC");
            $q->execute($args);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $s) {
                $detail=(string)($s['detail_juri_merah']??$s['detail_juri']??'');
                $scoreMap[(int)$s['peserta_id']]=[
                    'total'=>(float)($s['total_nilai']??0),
                    'detail'=>$detail,
                    'hasil_id'=>(int)($s['id']??0),
                ];
            }
        }

        $expected=count($participants); $scored=0; $groups=[];
        foreach ($participants as $p) {
            $rid=(int)$p['rundown_id'];
            if ($rid<=0 || !isset($scoreMap[$rid])) continue;
            $scored++;
            $m=mkV68ScoreMetrics((float)$scoreMap[$rid]['total'],$scoreMap[$rid]['detail']);
            $p=array_merge($p,$m);
            $groups[$p['pool']][]=$p;
        }

        if ($scored<$expected) {
            $msg="Menunggu hasil pertandingan Pool terbaru: {$scored}/{$expected} peserta sudah memiliki nilai resmi setelah drawing Pool ini.";
            mkV68SetFinalState($pdo,$kelasId,'WAITING',$poolCount,$expected,$scored,$rule['final'],$msg);
            return ['status'=>'WAITING','message'=>$msg,'jumlah_pool'=>$poolCount,'expected'=>$expected,'scored'=>$scored,'final_count'=>$rule['final']];
        }

        $standings=[]; $tieReasons=[]; $selected=[]; $runnerUps=[];
        foreach ($poolLabels as $label) {
            $rows=$groups[$label]??[];
            usort($rows,static function($a,$b){
                $c=mkV68ScoreCompare($a,$b);
                if ($c!==0) return $c;
                $c=(int)$a['nomor_undian']<=>(int)$b['nomor_undian'];
                return $c!==0?$c:((int)$a['peserta_id']<=>(int)$b['peserta_id']);
            });
            foreach ($rows as $i=>&$rr) $rr['pool_rank']=$i+1;
            unset($rr);
            $standings[$label]=$rows;

            $direct=(int)$rule['direct'];
            if (count($rows)<$direct) { $tieReasons[]="{$label}: peserta kurang dari kuota kelolosan."; continue; }
            if (isset($rows[$direct]) && mkV68ScoreCompare($rows[$direct-1],$rows[$direct])===0) {
                $tieReasons[]="{$label}: tie belum terpecahkan pada batas Ranking {$direct}.";
            }
            // Untuk extended pool, runner-up harus unik karena dipakai sebagai kandidat wildcard.
            if ((int)$rule['wildcard']>0 && isset($rows[2]) && mkV68ScoreCompare($rows[1],$rows[2])===0) {
                $tieReasons[]="{$label}: Runner-up (Ranking 2) masih tie dengan Ranking 3.";
            }
            if ((int)$rule['wildcard']>0 && isset($rows[1]) && mkV68ScoreCompare($rows[0],$rows[1])===0) {
                $tieReasons[]="{$label}: Juara Pool masih tie dengan Runner-up.";
            }

            for($i=0;$i<$direct && isset($rows[$i]);$i++) {
                $x=$rows[$i]; $x['qualification_type']=$direct===1?'POOL_WINNER':'POOL_RANK';
                $selected[]=$x;
            }
            if ((int)$rule['wildcard']>0 && isset($rows[1])) {
                $x=$rows[1]; $x['qualification_type']='RUNNER_UP_CANDIDATE';
                $runnerUps[]=$x;
            }
        }

        if (!$tieReasons && (int)$rule['wildcard']>0) {
            usort($runnerUps,static function($a,$b){
                $c=mkV68ScoreCompare($a,$b);
                if($c!==0)return $c;
                return strcmp((string)$a['pool'],(string)$b['pool']);
            });
            $wc=(int)$rule['wildcard'];
            if (count($runnerUps)<$wc) $tieReasons[]='Jumlah runner-up kandidat tidak mencukupi wildcard.';
            elseif (isset($runnerUps[$wc]) && mkV68ScoreCompare($runnerUps[$wc-1],$runnerUps[$wc])===0) {
                $tieReasons[]='Runner-up lintas pool tie tepat pada batas wildcard. Keputusan Wasit Utama/Panitia diperlukan.';
            }
            for($i=0;$i<$wc && isset($runnerUps[$i]);$i++) {
                $x=$runnerUps[$i]; $x['qualification_type']='BEST_RUNNER_UP';
                $selected[]=$x;
            }
        }

        $finalStarted=mkV68FinalAlreadyStarted($pdo,$kelasId);
        if ($tieReasons) {
            $msg=implode(' ',array_values(array_unique($tieReasons)));
            if (!$finalStarted) {
                $pdo->prepare("DELETE FROM embu_pool_finalis WHERE kelas_id=?")->execute([$kelasId]);
                $pdo->prepare("DELETE FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak))='FINAL'")->execute([$kelasId]);
            }
            mkV68SetFinalState($pdo,$kelasId,'NEEDS_DECISION',$poolCount,$expected,$scored,$rule['final'],$msg);
            return ['status'=>'NEEDS_DECISION','message'=>$msg,'jumlah_pool'=>$poolCount,'standings'=>$standings,'final_count'=>$rule['final']];
        }

        if (count($selected)!==(int)$rule['final']) {
            $msg='Jumlah finalis hasil kalkulasi tidak sesuai aturan: '.count($selected).' / '.$rule['final'].'.';
            mkV68SetFinalState($pdo,$kelasId,'ERROR',$poolCount,$expected,$scored,$rule['final'],$msg);
            return ['status'=>'ERROR','message'=>$msg,'standings'=>$standings];
        }

        if ($finalStarted) {
            $msg='Babak FINAL sudah mulai; daftar finalis tidak diubah otomatis.';
            mkV68SetFinalState($pdo,$kelasId,'LOCKED',$poolCount,$expected,$scored,$rule['final'],$msg);
            return ['status'=>'LOCKED','message'=>$msg,'standings'=>$standings,'final_count'=>$rule['final']];
        }

        // MASSKENSHI V69 WAIT FINAL DRAWING
        // Finalis sudah resmi, tetapi nomor tampil FINAL baru boleh lahir dari Drawing Final putaran ke-3.
        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM embu_pool_finalis WHERE kelas_id=?")->execute([$kelasId]);
            $pdo->prepare("DELETE FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak))='FINAL'")->execute([$kelasId]);
            $insF=$pdo->prepare("INSERT INTO embu_pool_finalis (kelas_id,peserta_id,source_rundown_id,pool_label,pool_rank,qualification_type,selection_order,nama_peserta,total_nilai,teknik_3,juri1_total,juri1_teknik) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            $order=0;
            foreach ($selected as $x) {
                $order++;
                // selection_order di tahap ini hanya urutan daftar finalis, BUKAN nomor tampil Final.
                $insF->execute([$kelasId,(int)$x['peserta_id'],(int)$x['rundown_id'],(string)$x['pool'],(int)$x['pool_rank'],(string)$x['qualification_type'],$order,(string)$x['nama'],(float)$x['total'],(float)$x['t3'],(float)$x['j1kt'],(float)$x['j1t']]);
            }
            $msg='Finalis otomatis terbentuk: '.$order.' peserta. MENUNGGU DRAWING FINAL 3 PUTARAN; belum ada nomor tampil FINAL resmi.';
            mkV68SetFinalState($pdo,$kelasId,'FINALIST_READY',$poolCount,$expected,$scored,$order,$msg);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        return ['status'=>'FINALIST_READY','message'=>$msg,'jumlah_pool'=>$poolCount,'expected'=>$expected,'scored'=>$scored,'final_count'=>count($selected),'finalis'=>$selected,'standings'=>$standings];
    }
}
