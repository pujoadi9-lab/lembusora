<?php
// V50.47 - TV timer mirror khusus Randori; stopwatch Embu dan scoring tetap.
// V50.45 — notifikasi perubahan jadwal + guard Court saat panggil. Basis V50.44.
// V50.44 — identitas dan nomor tampil Final resmi; nilai lama dipertahankan.
// V50.43 — selesai Embu nilai sah via POST langsung; status DONE tidak tergantung pencarian partai berikutnya.
// V50.42 DARURAT — sinkron slot Drawing resmi, satu file, tanpa perubahan algoritma penilaian.
// V50.41 — Drawing terkunci untuk identitas urutan Embu Berpasangan; nilai lama tetap.

// INPUT PENILAIAN V50.36 — RINCIAN POIN RANDORI (DISPLAY ONLY)
// Jenis aksi, Undo/Reset sinkron; ringkasan hasil tersimpan lokal per tab/partai.
// Skor, routing Batsu, penyimpanan server, dan penentuan pemenang tetap.
// INPUT PENILAIAN V50.35 — TINGKATAN WASIT PADA PRESENSI (DISPLAY ONLY)
// Master daftar_wasit.tingkatan, dibaca berdasarkan ID hanya ketika modal presensi dibuka.
// INPUT PENILAIAN V50.34 — FILTER HARI PENUGASAN COURT (DISPLAY ONLY)
// Jumlah hari dari config_jadwal; tidak mengubah queue, skor, status, atau navigasi partai.
// INPUT PENILAIAN V50.33 PENGESAHAN VIA HP PANITERA
// - Panel Pengesahan laptop hanya menampilkan QR pairing Court + status scan.
// - Kamera/scan dipindah ke pengesahan_hp.php pada HP Panitera.
// - Scoring, SAHKAN, drawing, dependency, timer, denda, TV, dan database hasil tetap dipertahankan.
// INPUT PENILAIAN V50.32 FAST OPEN / LOW-QUERY REFRESH
// - Optimasi hanya jalur buka/refresh halaman; scoring, SAHKAN, drawing, dependency,
//   timer, denda, TV, Panel Wasit, dan database hasil pertandingan tetap dipertahankan.
// - Sinkron Double Elimination saat GET dibatasi ke kelas yang memang Double.
// - Inisialisasi panitera_assignment_state dibatch; tidak INSERT per baris.
// - Metadata dependency memakai cache metadata render yang sudah dibangun.
// - Polling realtime utama tetap 500 ms; bridge independen hanya menjadi fallback saat
//   polling utama tidak sehat, sehingga tidak ada dua request live paralel terus-menerus.
// INPUT PENILAIAN V50.31 RANDORI KONTINGEN AUTHORITATIVE FALLBACK
// - Bila kontingen Randori pada rundown/meta kosong atau '-', resolve dari atlet + kelas aktif.
// - Prioritas: pendaftaran_atlet -> pemetaan_by_name -> master atlet/kontingen.
// - Tidak mengubah skor, hasil, jadwal, drawing, dependency, atau database.
// INPUT PENILAIAN V50.30 LOCKED DEPENDENCY VISUAL LABEL SYNC
// - Notifikasi TERKUNCI memakai nama visual yang sama dengan Urutan Main / Drawing.
// - Contoh: Pool B · Game 2 · Round 1 · Urut #20 · Court C.
// - G-x tetap dipakai internal untuk dependency, tetapi tidak ditonjolkan ke operator.
// - Aturan dependency tidak diubah.
// INPUT PENILAIAN V50.29 LOCKED GAME DEPENDENCY + URUTAN
// - Notifikasi TERKUNCI menampilkan G-x, urutan #keberapa, dan Court dependency.
// - Contoh: G-6 · Urut #20 · Court C.
// - Aturan dependency tidak diubah.
// INPUT PENILAIAN V50.28 LOCKED GAME DEPENDENCY DETAIL
// - Tombol TERKUNCI menampilkan partai/game dependency yang ditunggu dan Court tempat dimainkan.
// - Contoh: Menunggu G-6 dimainkan/selesai di Court C.
// - Aturan dependency tidak diubah; hanya keterangan/notifikasi diperjelas.
// - V50.27 auto-focus + free manual scroll tetap dipertahankan.
// INPUT PENILAIAN V50.27 MAIN AUTO FOCUS + FREE MANUAL SCROLL
// - Auto-focus ke baris MAIN hanya saat load/pageshow atau MAIN berpindah.
// - Setelah fokus selesai, Panitera bebas scroll manual ke atas/bawah.
// - Persistent lock V50.26 dihapus agar tidak menarik scroll kembali terus-menerus.
// - Urutan data asli tetap tidak berubah.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.26 MAIN ROW PERSISTENT VIEWPORT LOCK
// - Viewport daftar selalu mengikuti baris MAIN secara persisten.
// - Jika scroll berubah ke #1/#21 akibat browser/script lain, otomatis kembali ke MAIN.
// - Urutan data asli tetap tidak berubah.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.25 ACTIVE VIEWPORT POSITION GUARD
// - Tidak hanya memantau ID MAIN, tetapi juga posisi visual baris MAIN.
// - Jika browser mengembalikan scroll lama, viewport otomatis dikoreksi lagi ke MAIN.
// - Urutan asli tetap tidak berubah.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.24 ACTIVE VIEWPORT FOLLOW MAIN
// - Viewport Urutan Penugasan selalu mengikuti baris yang sedang MAIN.
// - Saat MAIN berpindah, baris MAIN baru otomatis menjadi baris pertama yang terlihat.
// - Urutan asli #1,#2,#3,... tetap tidak berubah.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.23 ACTIVE ROW VIEWPORT TOP ONLY
// - Urutan daftar tetap asli (#1, #2, #3, dst.) dan TIDAK direorder.
// - Partai MAIN hanya dibuat menjadi baris paling atas YANG TERLIHAT melalui scroll viewport.
// - V50.22 visual reorder dibatalkan.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.22 ACTIVE ASSIGNMENT FIRST ROW
// - Baris partai MAIN dipindahkan secara visual menjadi baris pertama tabel.
// - Hanya urutan TAMPIL yang berubah; urutan jadwal/database tidak berubah.
// - Setelah MAIN, baris lain tetap mengikuti urutan asli.
// - V50.15-V50.21 tetap dipertahankan.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.21 ACTIVE ROW HARD TOP LOCK
// - Menyatukan perilaku auto-focus ganda agar tidak saling menimpa.
// - Urutan asli tetap; viewport otomatis dimulai dari baris MAIN.
// - Posisi diperkuat dengan retry setelah layout/browser restore selesai.
// - V50.15-V50.20 tetap dipertahankan secara fungsi.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.20 ACTIVE ASSIGNMENT STICK TO TOP
// - Baris partai yang sedang MAIN otomatis ditempatkan di paling atas area scroll.
// - Bukan lagi di tengah daftar.
// - V50.15-V50.19 tetap dipertahankan.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.19 ASSIGNMENT HEADER SINGLE ROW
// - Header Urutan Penugasan Court dipaksa 1 baris: Judul | Progres | Tombol Aksi.
// - Tombol dipadatkan agar tidak turun ke baris kedua.
// - V50.15-V50.18 tetap dipertahankan.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.18 ASSIGNMENT QUEUE PROGRESS SUMMARY
// - Header Urutan Penugasan Court menampilkan BELUM MAIN / TOTAL PERTANDINGAN.
// - Hitungan mengikuti daftar penugasan Court aktif.
// - V50.15 auto-focus, V50.16 single-line, V50.17 no-horizontal-scroll tetap dipertahankan.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.17 ASSIGNMENT QUEUE FULL WIDTH NO HORIZONTAL SCROLL
// - Seluruh kolom Urutan Penugasan Court selalu muat dalam lebar panel.
// - Tidak perlu geser horizontal untuk melihat Status/Aksi.
// - Teks kategori/peserta tetap 1 baris; teks terlalu panjang dipotong visual dengan ellipsis.
// - Auto-focus V50.15 dan fungsi V50.16 tetap dipertahankan.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.16 ASSIGNMENT QUEUE SINGLE LINE TEXT
// - Label GAME/ROUND dan KATEGORI pada Urutan Penugasan Court dipaksa 1 baris.
// - Auto-focus V50.15 tetap dipertahankan.
// - Scoring, status, jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.15 ASSIGNMENT QUEUE AUTO FOCUS
// - Urutan Penugasan Court otomatis scroll ke partai yang sedang dipilih/dimainkan.
// - Prioritas: baris selected (peserta_id URL), lalu baris active/Main.
// - Auto-scroll hanya saat load/pageshow; Panitera tetap bebas scroll manual sesudahnya.
// - Scoring, status, urutan jadwal, realtime Juri, denda, dan database tidak diubah.
// INPUT PENILAIAN V50.14 LIVE BRIDGE + BONGKAR BUTTON SYNC
// - Nilai realtime tetap memakai watcher mandiri V50.13.
// - Tombol Bongkar Nilai diaktifkan langsung saat K/T Juri diterima realtime.
// - Tidak bergantung pada updateBongkarNilaiButtonsV39() dari script utama.
// - Aturan waktu/denda V50.9 tetap utuh.
// INPUT PENILAIAN V50.13 INDEPENDENT LIVE BRIDGE
// - Watcher realtime Embu berdiri sendiri dalam script terpisah di akhir halaman.
// - Tidak bergantung pada scheduler/fungsi JS utama Input Penilaian.
// - Membaca endpoint existing get_live_judge_rows_v45 tiap 500 ms.
// - Aturan waktu/denda V50.9 tetap dipertahankan utuh.
// INPUT PENILAIAN V50.12 RESTORE DIRECT LIVE GET POLLING
// - Scheduler realtime kembali memakai fetchLiveScores() / get_live_judge_rows_v45.
// - Jalur ini adalah mekanisme existing Input Penilaian untuk membaca penilaian_sementara.
// - Polling non-overlap ±500 ms aktif / ±1500 ms hidden.
// - Aturan waktu/denda V50.9 tetap dipertahankan.
// INPUT PENILAIAN V50.10 REALTIME CONTEXT URL FIX
// - Polling nilai Juri selalu memakai URL aktif lengkap: court_id + kelas_id + peserta_id.
// - Memperbaiki kasus nilai baru terlihat setelah refresh.
// - Tidak mengubah scoring, pengesahan, timer, warning, ranking, bagan, TV, atau database.
// INPUT PENILAIAN V50.9 AUTHORITATIVE CLASS TIME RULE
// - Waktu/denda dibaca lewat mkKetentuanWaktuKelas() dari aturan_pool.php.
// - Tandoku/Berpasangan/Beregu mengikuti Pengaturan Pertandingan Aktif + override kelas bila ada.
// - Tidak mengubah scoring, realtime Juri, warning, pengesahan, ranking, bagan, TV, atau database.
// INPUT PENILAIAN V50.8 EMBU TIME RULE PER MODE
// - Tandoku, Berpasangan, dan Beregu membaca batas waktu masing-masing dari Pengaturan Pertandingan Aktif.
// - Fallback legacy config_jadwal tetap dipertahankan bila aturan_sistem_aktif belum tersedia.
// - Tidak mengubah scoring, realtime Juri, warning, pengesahan, ranking, bagan, TV, atau database.
// INPUT PENILAIAN V50.7 HARD REALTIME JUDGE SNAPSHOT
// - Jalur realtime baru memakai POST no-cache langsung ke penilaian_sementara.
// - Polling non-overlap ±450 ms saat tab aktif, ±1400 ms saat tab hidden.
// - Kartu Juri diperbarui langsung tanpa refresh browser.
// - Tidak mengubah scoring, SAHKAN, warning, ranking, bagan, TV, atau database.
// INPUT PENILAIAN V50.6 TANDOKU INSTANT LIVE SYNC
// - Live polling Tandoku membaca nilai Juri lintas label sudut legacy.
// - Nilai Dashboard Wasit langsung masuk ke kartu Panitera tanpa refresh.
// - Tidak mengubah scoring, pengesahan, warning, ranking, bagan, atau database.
// INPUT PENILAIAN V50.5 DYNAMIC 3-5 JUDGE LAYOUT
// - Tanpa mengubah fungsi, layout kartu Juri Embu kini proporsional mengikuti jumlah Wasit aktif.
// - Jika setting 3 Juri, kartu tampil 3 kolom penuh pada desktop/laptop.
// - Jika setting 5 Juri, kartu otomatis kembali ke 5 kolom kompak.
// - Tablet/HP tetap responsif dan tidak mengubah scoring, polling, pengesahan, atau database.
// INPUT PENILAIAN V50.4 REALTIME JUDGE INSTANT SYNC FIX
// - Nilai yang sudah dikirim Dashboard Wasit langsung tampil di Input Penilaian tanpa refresh.
// - Polling nilai Juri tetap berjalan walau Panitera sedang mengetik pada field lain.
// - Field Juri yang sedang benar-benar difokuskan Panitera tidak ditimpa oleh polling.
// - Polling dibuat non-overlap: ±600 ms saat tab aktif, ±1500 ms saat tab tidak aktif.
// - Tetap memakai penilaian_sementara sebagai sumber authoritative.
// - Tidak mengubah scoring Embu, Randori, warning, winner, bagan, pengesahan, TV, atau database.
// INPUT PENILAIAN V50.2 WINNER TV RECOVERY FIX
// - Publish Pemenang mengirim snapshot session_matras lengkap ke Layar TV.
// - Jika TV sudah STANDBY, snapshot penuh dipakai untuk membangun Winner Screen kembali.
// - TV_WINNER_PUBLISHED tetap dikirim setelah snapshot penuh.
// - Tidak mengubah scoring, hasil, medali, bagan, warning, atau algoritma pemenang.
// INPUT PENILAIAN V50.1 PANITERA JUDGE READOUT FIX
// - EMBU: modal Panitera hanya menampilkan 3/5 Juri sesuai setting jumlah_juri_embu.
// - RANDORI: tombol manual PANEL WASIT disembunyikan.
// - RANDORI: setelah PANGGIL KE MATRAS sukses, daftar Wasit AKTIF otomatis ditampilkan untuk dibacakan.
// - RANDORI: modal hanya menampilkan slot Wasit yang benar-benar aktif, tidak memaksa W1-W5 kosong.
// - Tidak mengubah scoring, warning, pengesahan, drawing, jadwal, atau Layar TV.
// INPUT PENILAIAN V50 RANKING TIE-BREAK RESMI EMBU
// - Panitera dapat membuka kembali nilai satu Juri Embu tanpa mengubah Juri lain.
// - Bongkar hanya diizinkan sebelum nilai sudut disahkan final.
// - Setelah bongkar, kartu Juri kembali MENUNGGU dan SAHKAN NILAI terkunci.
// - Perangkat Juri terkait mendeteksi nilai server hilang dan dapat menilai ulang.
// - Nama W1-W3/W5 dirender langsung dari wasit_panel_assignment saat halaman dibuka.
// - PANGGIL KE MATRAS kembali memakai response JSON sederhana/stabil; nama Wasit dibaca lewat endpoint Panel Wasit setelah panggil sukses.
// - BONGKAR benar-benar menghapus nilai target tanpa langsung menulis placeholder kembali.
// - Pending Panel Wasit dipromosikan otomatis saat partai sebelumnya sudah DONE/SKIPPED.
// - Setelah PANGGIL sukses, modal pembacaan nama Juri selalu dibuka dengan panel aktif terbaru.
// - State sinkron nama Juri diinisialisasi sejak awal script untuk menghilangkan TDZ 'before initialization'.
// - Error daftar Wasit tidak lagi mengubah PANGGIL yang sudah sukses menjadi notifikasi gagal.
// - Nilai Dashboard Wasit menjadi authoritative pada live polling Input Penilaian.
// - save_temp_embu tidak lagi menulis slot Juri kosong sebagai 0/0 sehingga tidak dapat menghapus nilai Wasit karena race condition.
// - get_live_scores + fetch browser memakai no-store/cache-buster agar nilai baru langsung terbaca.
// - V45 membaca live nilai Juri LANGSUNG dari penilaian_sementara, tabel yang sama dengan Dashboard Wasit.
// - Initial render juga dioverride dari penilaian_sementara agar refresh tidak bergantung pada hasil_embu.
// - Nama kelas Embu ditampilkan satu baris horizontal penuh di panel identitas.
// - BONGKAR mencari row nilai berdasarkan Court + peserta + posisi Juri, lalu memakai sudut yang benar-benar tersimpan.
// - Server memverifikasi row benar-benar hilang sebelum mengembalikan success.
// - Jika row live Juri hilang karena BONGKAR, kartu Juri WAJIB ikut dikosongkan.
// - Saat refresh sebelum nilai final disahkan, kartu hanya mengikuti penilaian_sementara; snapshot hasil_embu tidak boleh menghidupkan nilai lama.
// - Tombol BONGKAR memakai POST form langsung (bukan AJAX), sehingga tetap bekerja walau JS/Swal bermasalah.
// - Untuk TANDOKU, seluruh row nilai Juri pada partai itu dihapus lintas-sudut agar tidak hidup kembali dari row legacy.
// INPUT PENILAIAN V38 EMBU 3/5 SYNC.
// - Jumlah Juri Embu mengikuti pengaturan_sistem.jumlah_juri_embu (3 atau 5).
// - Fallback kompatibel ke master_kelas.jumlah_wasit bila setting global belum tersedia.
// - Mode 3 Juri memakai ketiga nilai; mode 5 Juri tetap buang tertinggi/terendah.
// INPUT PENILAIAN V37 EMBU WARNING GATE
// - Jika Wasit mengirim PERINGATAN pada kelas Embu, SAHKAN NILAI langsung terkunci.
// - Panitera wajib menyelesaikan keputusan POTONG NILAI / TIDAK DENDA terlebih dahulu.
// - Tombol SAHKAN baru aktif kembali setelah warning benar-benar di-reset/diselesaikan.
// - Sebelum submit final, browser mengecek ulang pending warning untuk mencegah pengesahan prematur.
// INPUT PENILAIAN V36 PRESENSI = PESERTA AKTIF
// - Tandoku/perorangan: presensi hanya 1 atlet pada partai aktif.
// - Embu berpasangan: presensi hanya 2 atlet pasangan aktif.
// - Embu beregu: presensi tetap seluruh anggota regu aktif.
// - Tidak lagi mengambil seluruh atlet berdasarkan kategori + kontingen untuk non-beregu.
// INPUT PENILAIAN V35 FINISH -> NEXT PARTAI READY
// - SELESAI PARTAI & LANJUT tidak lagi reload peserta lama.
// - Server menghitung ulang dependency/game gate setelah current menjadi DONE.
// - Response membawa next_url authoritative ke partai SIAP berikutnya.
// - Jika tidak ada next_url, client memakai queue lokal sebagai fallback.
// INPUT PENILAIAN V34 EMBU SCORE HOLD + NO WINNER PUBLISH
// - Embu non-Double authoritative tidak memiliki pemenang Merah/Putih.
// - Publish Pemenang ke TV hanya diizinkan untuk Randori.
// - SAHKAN NILAI Embu menampilkan nilai resmi dan mempertahankan assignment ACTIVE.
// - Assignment baru DONE saat operator menekan Selesai Partai/Lanjut.
// - Final score memaksa presentasi TV kembali ke mode nilai, bukan media/standby.
// INPUT PENILAIAN V33 NAMA JURI REALTIME
// - Nama Juri 1-5 tampil pada kartu penilaian sesuai penugasan Koordinator Wasit.
// - Sinkron otomatis dari wasit_panel_assignment + daftar_wasit tanpa reload penuh.
// INPUT PENILAIAN V32 TANDOKU ONE PHOTO + PANGGIL SYNC RESTORE
// - Tandoku/Embu perorangan dipaksa hanya 1 foto pada UI + session_matras + payload TV.
// - PANGGIL KE MATRAS mengaktifkan panitera_assignment_state untuk Dashboard Wasit.
// - Hanya satu assignment ACTIVE per Court; ACTIVE lama dikembalikan ke QUEUED.
// - Session TV dan assignment ACTIVE diverifikasi server-side sebelum response success.
// - Layar TV dipaksa refresh setelah state server berhasil.
// INPUT PENILAIAN V31 DRAWING AUTHORITATIVE RANDORI POOL
// - Label Randori Pool mengikuti sumber yang sama dengan urutanmain.php V18.
// - GAME di-reset lokal per Pool (Pool A Game 1, Pool B Game 1, dst.).
// - ROUND/stage dipertahankan dari keterangan_partai.
// - HANYA PRESENTASI: tidak mengubah G-x internal, skor, bagan, hasil drawing, atau database.
// INPUT PENILAIAN V30.1 RESTORE PEMANGGILAN PESERTA
// Memulihkan tombol PEMANGGILAN PESERTA tanpa menghapus patch GAME X V30.

// INPUT PENILAIAN V30 PANITERA GAME X CONSISTENT
// GAME X selalu tampil untuk urutan yang dibaca Panitera; nomor tetap berdasarkan urutan asli sebelum status selesai disembunyikan.

    // V17 SAFE: error detail tetap masuk error_debug.log, tidak dibocorkan ke browser produksi.
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_debug.log');

// input_penilaian.php
// PATCH: RANDORI WARNING GENERIC + SCORE UNDO V1
// V17.1: GAME/BABAK + RESOLVER NAMA PESERTA UNTUK PANEL URUTAN COURT (DISPLAY-SAFE)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/aturan_pool.php';
require_once __DIR__ . '/proses_pemenang.php';
// MassKenshi V50.41 — verified locked drawing identity, SELECT only.
function a5040q(PDO $pdo,string $sql,array $args=[]):array {
    if(!preg_match('/^\s*SELECT\b/i',$sql))throw new RuntimeException('Audit hanya mengizinkan SELECT.');
    $st=$pdo->prepare($sql);$st->execute($args);return $st->fetchAll(PDO::FETCH_ASSOC)?:[];
}
function a5040n($v):string{
    $v=html_entity_decode((string)$v,ENT_QUOTES|ENT_HTML5,'UTF-8');
    $v=preg_replace('/[\s\x{00a0}]+/u',' ',trim($v))??trim($v);
    return function_exists('mb_strtolower')?mb_strtolower($v,'UTF-8'):strtolower($v);
}
function a5040blank($v):bool{return in_array(a5040n($v),['','-','—'],true);}
function a5040h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function a5040slot(string $k):?string{
    if(preg_match('/\bFINAL\b/i',$k))return null;
    if(preg_match('/\bPOOL[\s_-]*([A-I])\b/i',$k,$m)){
        $b='POOL_'.strtoupper($m[1]);
        if(!preg_match('/\bTAMPIL\s*(?:NO\.?\s*)?(\d+)\b/i',$k,$n)&&!preg_match('/\bGAME[\s_-]*(\d+)\b/i',$k,$n))return 'INVALID';
    }elseif(preg_match('/\bGAME[\s_-]*([12])\b/i',$k,$m)){
        $b='GAME_'.$m[1];if(!preg_match('/\bTAMPIL\s*(?:NO\.?\s*)?(\d+)\b/i',$k,$n))return 'INVALID';
    }else return null;
    return $b.':'.(int)$n[1];
}
function a5040load(PDO $pdo,int $kid):array{
    $db=[];
    foreach(a5040q($pdo,'SELECT peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id=?',[$kid]) as $r){
        $b=strtoupper(trim((string)$r['babak']));if(!preg_match('/^(POOL_[A-I]|GAME_[12])$/',$b))continue;
        $no=(int)$r['nomor_undian'];$id=(int)$r['peserta_id'];$key=$b.':'.$no;
        if($no<1||$id<1||isset($db[$key]))throw new RuntimeException('Slot drawing tidak valid/duplikat: '.$key);
        $db[$key]=$id;
    }
    if(!$db)return [];
    $audit=a5040q($pdo,"SELECT a.drawing_key,a.hasil_json,a.hasil_hash FROM drawing_audit_log_v2 a JOIN drawing_protocol_state s ON s.kelas_id=a.kelas_id AND s.run_id=a.run_id JOIN master_kelas k ON k.id=a.kelas_id WHERE a.kelas_id=? AND a.round_no=3 AND UPPER(TRIM(s.status))='SAVED' AND LOWER(TRIM(k.status_drawing))='sudah diundi' AND a.drawing_key IN ('pool','game1','game2')",[$kid]);
    $map=[];
    foreach($audit as $a){
        $raw=(string)$a['hasil_json'];$v=json_decode($raw,true);$hash=(string)$a['hasil_hash'];
        if(!is_array($v)||$hash===''||(!hash_equals($hash,hash('sha256',$raw))&&!hash_equals($hash,hash('sha256',(string)json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)))))throw new RuntimeException('Snapshot/hash audit tidak valid.');
        $groups=$a['drawing_key']==='pool'?($v['pools']??[]):[($a['drawing_key']==='game1'?'GAME_1':'GAME_2')=>$v];
        if(!is_array($groups))throw new RuntimeException('Struktur audit tidak valid.');
        foreach($groups as $b=>$list){
            if(!is_array($list)||!preg_match('/^(POOL_[A-I]|GAME_[12])$/',(string)$b))throw new RuntimeException('Grup audit tidak valid.');
            foreach($list as $x){
                if(!is_array($x))throw new RuntimeException('Peserta audit tidak valid.');
                $key=$b.':'.(int)($x['nomor_undian']??0);$pid=(int)($x['id']??0);
                if(!isset($db[$key])||$db[$key]!==$pid||isset($map[$key]))throw new RuntimeException('Snapshot berbeda dari hasil_drawing: '.$key);
                $map[$key]=['pid'=>$pid,'n1'=>trim((string)($x['nama']??'')),'n2'=>trim((string)($x['nama_atlet_2']??'')),'kontingen'=>trim((string)($x['kontingen']??''))];
            }
        }
    }
    if(count($map)!==count($db))throw new RuntimeException('Snapshot putaran ketiga tidak lengkap.');
    return $map;
}
function a5040ids($v):?array{
    if($v===null||trim((string)$v)==='')return [];
    $a=json_decode((string)$v,true);if(!is_array($a))return null;
    $out=[];foreach($a as $id){if(!is_scalar($id)||!ctype_digit((string)$id)||(int)$id<=0)return null;$out[]=(int)$id;}
    $out=array_values(array_unique($out));sort($out);return $out;
}
function a5040expectedIds(array $p,string $type,array $idx):?array{
    if($type==='team')return null;$out=[];
    foreach($type==='pair'?[$p['n1'],$p['n2']]:[$p['n1']] as $n){
        $x=$idx[a5040n($n)][a5040n($p['kontingen'])]??[];
        if(count($x)!==1)return null;$out[]=(int)$x[0];
    }
    if(count(array_unique($out))!==count($out))return null;sort($out);return $out;
}
function a5040compare(array $r,array $p,string $type,?array $expectedIds):array{
    $result=static fn($code,$note)=>['code'=>$code,'note'=>$note];
    $raw=trim((string)($r['atlet_merah']??''));$k=a5040n($r['kontingen_merah']??'');$want=a5040n($p['kontingen']);
    if($want===''||a5040blank($p['n1'])||($type==='pair'&&a5040blank($p['n2'])))return $result('BELUM TERVERIFIKASI','Identitas snapshot tidak lengkap.');
    if(!a5040blank($r['atlet_putih']??'')||!empty(a5040ids($r['athlete_ids_putih']??'')))return $result('KONFLIK','Slot penampilan satu sisi memiliki peserta putih.');
    $base=$raw;$inline='';
    // First match full name; parentheses are a suffix only when base is an expected identity or a placeholder.
    if(preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u',$raw,$m)){$base=trim($m[1]);$inline=a5040n($m[2]);}
    if(!a5040blank($k)&&$k!==$want)return $result('KONFLIK','Kontingen kolom terpisah berbeda dari Drawing.');
    if($inline!==''&&$inline!==$want)return $result('KONFLIK','Kontingen dalam nama berbeda dari Drawing.');
    $hasIds=false;$idsUnknown=false;
    if($type!=='team')foreach(['athlete_ids_merah','potential_athlete_ids'] as $col){
        if(!array_key_exists($col,$r))continue;$ids=a5040ids($r[$col]);
        if($ids===null){$idsUnknown=true;continue;}if(!$ids)continue;
        if($expectedIds===null){$idsUnknown=true;continue;}
        if($ids!==$expectedIds)return $result('KONFLIK','ID atlet berbeda dari master identitas Drawing ('.$col.').');
        if($col==='athlete_ids_merah')$hasIds=true;
    }
    if($type==='pair'&&preg_match('/^PASANGAN\s*#\s*(\d+)$/i',$base,$m)){
        if((int)$m[1]!==$p['pid'])return $result('BELUM TERVERIFIKASI','ID placeholder berbeda dari ID Drawing; namespace ID tidak boleh diasumsikan sama.');
        if($hasIds&&!$idsUnknown)return $result('PLACEHOLDER COCOK','ID Drawing sama dan ID kedua atlet merah cocok. Nama masih placeholder; tidak menyatakan riwayat nilai benar.');
        return $result('BELUM TERVERIFIKASI','ID placeholder sama dengan Drawing, tetapi ID kedua atlet belum dapat dipastikan.');
    }
    $nameOk=false;
    if($type==='pair'){
        $parts=strpos($base,'&')!==false?preg_split('/\s*&\s*/u',$base,-1,PREG_SPLIT_NO_EMPTY):preg_split('/\s+dan\s+/iu',$base,-1,PREG_SPLIT_NO_EMPTY);
        $a=array_map('a5040n',$parts?:[]);$b=[a5040n($p['n1']),a5040n($p['n2'])];sort($a);sort($b);$nameOk=$a===$b;
    }else{$nameOk=a5040n($base)===a5040n($p['n1'])||($type==='team'&&a5040n($base)===$want);}
    if(!$nameOk)return $result('KONFLIK','Nama peserta rundown berbeda dari Drawing.');
    if($type!=='team'&&($idsUnknown||$expectedIds===null))return $result('NAMA SESUAI / ID BELUM PASTI','Nama sesuai; ID master ambigu/tidak terbaca.');
    if($type==='team')return $result('SESUAI KONTINGEN','Identitas regu sesuai; anggota regu tidak diperiksa.');
    if(a5040blank($k)&&$inline==='' )return $result('METADATA KURANG','Nama sesuai; kontingen rundown belum tercatat.');
    if(a5040blank($k)&&$inline===$want)return $result('SESUAI FORMAT','Nama dan kontingen gabungan cocok; kolom kontingen terpisah kosong.');
    if(!$hasIds)return $result('NAMA SESUAI / ID BELUM PASTI','Nama dan kontingen cocok; ID atlet merah belum tercatat.');
    return $result('SESUAI','Nama, kontingen dan ID atlet merah cocok.');
}

function mk5041PairSlot(array $r): ?string {
    if(stripos((string)($r['nama_kategori']??''),'berpasangan')===false || stripos((string)($r['jenis_lomba']??''),'randori')!==false || stripos((string)($r['sistem_pertandingan']??''),'double')!==false) return null;
    return a5040slot((string)($r['keterangan_partai']??''));
}
function mk5041PairName(array $p): string {return $p['n1'].' & '.$p['n2'];}
function mk5041NameMatches(string $raw,array $p): bool {
    $raw=trim($raw);
    if(preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u',$raw,$m)){
        if(a5040n($m[2])!==a5040n($p['kontingen']))return false;$raw=$m[1];
    }
    $parts=preg_split('/\s*(?:&|\bdan\b)\s*/iu',$raw,-1,PREG_SPLIT_NO_EMPTY);
    $a=array_map('a5040n',$parts?:[]);$b=[a5040n($p['n1']),a5040n($p['n2'])];sort($a);sort($b);return $a===$b;
}
function mk5041Master(PDO $pdo,array $p): array {
    static $cache=[];$key=mk5041PairName($p).'|'.$p['kontingen'];if(isset($cache[$key]))return $cache[$key];
    $ids=[];$photos=[];$logo='';
    foreach([$p['n1'],$p['n2']] as $name){
        $rows=a5040q($pdo,'SELECT a.id,a.foto_atlet,k.logo_kontingen FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?)) AND LOWER(TRIM(k.nama_kontingen))=LOWER(TRIM(?))',[$name,$p['kontingen']]);
        if(count($rows)!==1||(int)$rows[0]['id']<=0)throw new RuntimeException('Master atlet tidak unik: '.$name);
        $ids[]=(int)$rows[0]['id'];$photos[]=trim((string)($rows[0]['foto_atlet']??''));$logo=trim((string)($rows[0]['logo_kontingen']??''));
    }
    if(count(array_unique($ids))!==2)throw new RuntimeException('ID atlet pasangan duplikat.');
    return $cache[$key]=['ids'=>$ids,'photos'=>$photos,'logo'=>$logo];
}
function mk5041RowIssue(array $r,array $p,array $master): string {
    if(!a5040blank($r['atlet_putih']??'')||a5040ids($r['athlete_ids_putih']??'')!==[])return 'Sudut putih tidak kosong / ID tidak valid.';
    $raw=trim((string)($r['atlet_merah']??''));$k=$r['kontingen_merah']??'';
    if(!a5040blank($k)&&a5040n($k)!==a5040n($p['kontingen']))return 'Kontingen rundown berbeda.';
    $nameOk=mk5041NameMatches($raw,$p);
    if(!$nameOk&&preg_match('/^PASANGAN\s*#\s*(\d+)$/i',$raw,$m))$nameOk=(int)$m[1]===(int)$p['pid'];
    if(!$nameOk)return 'Identitas rundown berbeda dari slot Drawing.';
    $ids=$master['ids'];sort($ids);
    foreach(['athlete_ids_merah','potential_athlete_ids'] as $c){if(!array_key_exists($c,$r))continue;$v=a5040ids($r[$c]);if($v===null||($v&&$v!==$ids))return 'ID atlet rundown berbeda/tidak valid: '.$c;}
    return '';
}
function mk5041Class(PDO $pdo,int $kid): array {
    static $cache=[];if(isset($cache[$kid]))return $cache[$kid];
    $map=a5040load($pdo,$kid);if(!$map)throw new RuntimeException('Snapshot Drawing terkunci tidak tersedia.');
    $rd=a5040q($pdo,'SELECT rd.id,rd.keterangan_partai,mk.nama_kategori,mk.jenis_lomba,mk.sistem_pertandingan FROM rundown_detail rd JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.master_kelas_id=?',[$kid]);
    $seen=[];foreach($rd as $r){$slot=mk5041PairSlot($r);if($slot===null)continue;if(!isset($map[$slot])||isset($seen[$slot]))throw new RuntimeException('Slot rundown tidak unik/cocok: '.$slot);$seen[$slot]=(int)$r['id'];}
    if(count($seen)!==count($map))throw new RuntimeException('Jumlah slot rundown dan Drawing berbeda.');
    $category=(string)($rd[0]['nama_kategori']??'');
    if(isset(mk5042Reference()[$category]))mk5041PdfCheck($category,$map);
    $sessions=[];foreach(a5040q($pdo,'SELECT sm.* FROM session_matras sm JOIN rundown_detail rd ON rd.id=sm.peserta_id WHERE rd.master_kelas_id=?',[$kid]) as $s)$sessions[(int)$s['peserta_id']][]=$s;
    return $cache[$kid]=['map'=>$map,'seen'=>$seen,'sessions'=>$sessions];
}
function mk5041Expected(PDO $pdo,array $r): ?array {
    $slot=mk5041PairSlot($r);if($slot===null)return null;
    $c=mk5041Class($pdo,(int)$r['master_kelas_id']);$p=$c['map'][$slot]??null;
    if(!$p||($c['seen'][$slot]??0)!==(int)$r['id']||a5040blank($p['n1'])||a5040blank($p['n2'])||a5040blank($p['kontingen']))throw new RuntimeException('Slot Drawing belum terverifikasi: '.$slot);
    $master=mk5041Master($pdo,$p);$issue=mk5041RowIssue($r,$p,$master);
    foreach($c['sessions'][(int)$r['id']]??[] as $s){
        if((int)$s['court_id']!==(int)$r['court']||!mk5041NameMatches((string)($s['nama_merah']??''),$p)||(!a5040blank($s['kontingen_merah']??'')&&a5040n($s['kontingen_merah'])!==a5040n($p['kontingen'])))$issue=trim($issue.' Identitas sesi Matras berbeda.');
    }
    return ['p'=>$p,'slot'=>$slot,'master'=>$master,'issue'=>$issue];
}
function mk5041Label(string $s): string {[$b,$n]=explode(':',$s,2);return strpos($b,'POOL_')===0?'Pool '.substr($b,5).' · Game '.$n:'Game '.substr($b,5).' · Tampil '.$n;}
function mk5041ApplyQueue(PDO $pdo,array $rows,array &$meta): void {
    foreach($rows as $r){$rid=(int)($r['id']??0);if($rid<=0||mk5041PairSlot($r)===null)continue;
        try{$e=mk5041Expected($pdo,$r);if(!$e)continue;$p=$e['p'];$meta[$rid]['game_label']=mk5041Label($e['slot']);
            $meta[$rid]['drawing_expected']=mk5041PairName($p).' ('.$p['kontingen'].')';
            if($e['issue']!==''){$meta[$rid]['drawing_issue']=$e['issue'];continue;}
            $meta[$rid]['nama_merah']=mk5041PairName($p);$meta[$rid]['kontingen_merah']=$p['kontingen'];
            $meta[$rid]['foto_merah_1']=$e['master']['photos'][0];$meta[$rid]['foto_merah_2']=$e['master']['photos'][1];$meta[$rid]['logo_merah']=$e['master']['logo'];
            $meta[$rid]['drawing_verified']=true;
        }catch(Throwable $ex){$meta[$rid]['drawing_issue']='Verifikasi Drawing gagal: '.$ex->getMessage();}
    }
}
// Guard only PANGGIL for ordered Embu pairs. Existing scoring and finalization unchanged.
function mk5041GuardCall(PDO $pdo,int $rid,int $court,array $post): void {
    $rs=a5040q($pdo,'SELECT rd.*,mk.nama_kategori,mk.jenis_lomba,mk.sistem_pertandingan FROM rundown_detail rd JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.id=?',[$rid]);
    if(count($rs)!==1)return; $r=$rs[0];if(ip5044Slot($r)){ip5044GuardFinal($pdo,$rid,$court,$post,$r);return;}if(mk5041PairSlot($r)===null)return;
    $e=mk5041Expected($pdo,$r);if(!$e)return;
    if((int)$r['court']!==$court||$e['issue']!=='')throw new RuntimeException('Drawing tidak sinkron. '.$e['issue'].' Gunakan Sinkron Drawing di Input Penilaian sebelum memanggil.');
    $p=$e['p'];if(!mk5041NameMatches((string)($post['nama_merah']??''),$p)||a5040n($post['kontingen_merah']??'')!==a5040n($p['kontingen']))throw new RuntimeException('Identitas pada browser berbeda dari Drawing. Refresh Input Penilaian.');
    if(!mk5041NameMatches((string)($post['nama']??''),$p)||a5040n($post['kontingen']??'')!==a5040n($p['kontingen']))throw new RuntimeException('Identitas peserta aktif berbeda. Refresh halaman.');
    if(a5040q($pdo,'SELECT 1 FROM penilaian_embu_disahkan WHERE peserta_id=? LIMIT 1',[$rid]))throw new RuntimeException('Partai sudah memiliki nilai sah. Jangan panggil ulang; nilai dilindungi.');
}
// PDF reference is a second verification, only for the explicitly requested current event audit.
function mk5041PdfCheck(string $category,array $map): void {
    $all=mk5042Reference();$ref=$all[$category]??null;
    if(!is_array($ref)||count($ref)!==count($map))throw new RuntimeException('Jumlah slot berbeda dari PDF Drawing referensi.');
    foreach($ref as $v){
        $p=$map[$v['slot']]??null;
        if(!$p||a5040n($v['kontingen'])!==a5040n($p['kontingen']))throw new RuntimeException('PDF dan snapshot berbeda pada '.$v['slot'].', halaman '.$v['page']);
        // Beregu hanya verifikasi identitas kontingen, bukan roster anggota.
        $ok=stripos($category,'beregu')!==false || (stripos($category,'berpasangan')!==false ? mk5041NameMatches($v['name'],$p) : a5040n($v['name'])===a5040n($p['n1']));
        if(!$ok)throw new RuntimeException('Nama PDF dan snapshot berbeda pada '.$v['slot'].', halaman '.$v['page']);
    }
}

function mk5042Reference():array { static $ref=null; if($ref===null)$ref=json_decode(<<<'MK5042PDF'
{
  "EMBU BEREGU CAMPURAN": [
    {
      "slot": "GAME_1:1",
      "name": "Dionisius Dwiyoga Reyhan Adi Nugroho, Ivander Cetta Praseka, Naufal Gading Arya Rakaditya, Teddy Puja Rianung",
      "kontingen": "Universitas Jenderal Soedirman",
      "page": 29
    },
    {
      "slot": "GAME_1:2",
      "name": "Afif Fadhilah Akmal, Gilang Ramadhan Al Fayed, Mazbha Wahyu Ramadhan, Sabiq Habiburrahman Zarkasi",
      "kontingen": "Universitas Diponegoro",
      "page": 29
    },
    {
      "slot": "GAME_1:3",
      "name": "Angellica Ara Silviana Aibini, Maulana Hidayah Syaif Ali Khan, Revan Catur Cakti Putra Jatayu, Sheila Wardatul Jannah",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 29
    },
    {
      "slot": "GAME_1:4",
      "name": "David Kristian Ukat, Kevin Imanuel Celsio, Maria Martina Chrisancti Fernandez, Maria Vincentia Chrisancta Fernandez",
      "kontingen": "Universitas Nusa Cendana",
      "page": 29
    },
    {
      "slot": "GAME_1:5",
      "name": "Ambrosius Putra Nurak, Gradiana Oematan, Kristin Tsiompah, Marsyanda Juliana Tara Nurak",
      "kontingen": "Universitas Timor",
      "page": 29
    },
    {
      "slot": "GAME_1:6",
      "name": "Indriyana Sari, Muhammad Azril Ar Rafif, Naurah Azarine, Yedija Oktovianus Tampani",
      "kontingen": "Universitas Mulawarman",
      "page": 29
    },
    {
      "slot": "GAME_1:7",
      "name": "Andhika Pratama, Dita Syifa Syuhada, Elysia Farahdifa, M. Adiel Fadli",
      "kontingen": "Universitas Jambi",
      "page": 29
    },
    {
      "slot": "GAME_1:8",
      "name": "Intan Sari Humairah, Muhammad Saddam Difani, Ollivia Maharani, Ridho Ananda Saputra",
      "kontingen": "Universitas Negeri Padang",
      "page": 29
    },
    {
      "slot": "GAME_1:9",
      "name": "Alaja Qiara Rendra, Hafidzah Arasy, Hanif Alrasyid, Muhammad Razan Ihsan",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 29
    },
    {
      "slot": "GAME_2:1",
      "name": "David Kristian Ukat, Kevin Imanuel Celsio, Maria Martina Chrisancti Fernandez, Maria Vincentia Chrisancta Fernandez",
      "kontingen": "Universitas Nusa Cendana",
      "page": 30
    },
    {
      "slot": "GAME_2:2",
      "name": "Afif Fadhilah Akmal, Gilang Ramadhan Al Fayed, Mazbha Wahyu Ramadhan, Sabiq Habiburrahman Zarkasi",
      "kontingen": "Universitas Diponegoro",
      "page": 30
    },
    {
      "slot": "GAME_2:3",
      "name": "Ambrosius Putra Nurak, Gradiana Oematan, Kristin Tsiompah, Marsyanda Juliana Tara Nurak",
      "kontingen": "Universitas Timor",
      "page": 30
    },
    {
      "slot": "GAME_2:4",
      "name": "Angellica Ara Silviana Aibini, Maulana Hidayah Syaif Ali Khan, Revan Catur Cakti Putra Jatayu, Sheila Wardatul Jannah",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 30
    },
    {
      "slot": "GAME_2:5",
      "name": "Intan Sari Humairah, Muhammad Saddam Difani, Ollivia Maharani, Ridho Ananda Saputra",
      "kontingen": "Universitas Negeri Padang",
      "page": 30
    },
    {
      "slot": "GAME_2:6",
      "name": "Indriyana Sari, Muhammad Azril Ar Rafif, Naurah Azarine, Yedija Oktovianus Tampani",
      "kontingen": "Universitas Mulawarman",
      "page": 30
    },
    {
      "slot": "GAME_2:7",
      "name": "Alaja Qiara Rendra, Hafidzah Arasy, Hanif Alrasyid, Muhammad Razan Ihsan",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 30
    },
    {
      "slot": "GAME_2:8",
      "name": "Dionisius Dwiyoga Reyhan Adi Nugroho, Ivander Cetta Praseka, Naufal Gading Arya Rakaditya, Teddy Puja Rianung",
      "kontingen": "Universitas Jenderal Soedirman",
      "page": 30
    },
    {
      "slot": "GAME_2:9",
      "name": "Andhika Pratama, Dita Syifa Syuhada, Elysia Farahdifa, M. Adiel Fadli",
      "kontingen": "Universitas Jambi",
      "page": 30
    }
  ],
  "EMBU BERPASANGAN KYU KENSHI CAMPURAN": [
    {
      "slot": "POOL_A:1",
      "name": "Andrian Septiano & Titi Julfika",
      "kontingen": "Universitas Mataram",
      "page": 31
    },
    {
      "slot": "POOL_A:2",
      "name": "Hafidzah Arasy & Muhammad Razan Ihsan",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 31
    },
    {
      "slot": "POOL_A:3",
      "name": "Andhika Pratama & Elysia Farahdifa",
      "kontingen": "Universitas Jambi",
      "page": 31
    },
    {
      "slot": "POOL_A:4",
      "name": "Muhammad Azril Ar Rafif & Naurah Azarine",
      "kontingen": "Universitas Mulawarman",
      "page": 31
    },
    {
      "slot": "POOL_A:5",
      "name": "Gabriel Ch. R. Ratuarat & Melissa Toh",
      "kontingen": "Universitas Nusa Cendana",
      "page": 31
    },
    {
      "slot": "POOL_A:6",
      "name": "Ellena Bekti Anjani & Satria Muktiya Raja",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 31
    },
    {
      "slot": "POOL_A:7",
      "name": "Buana Attar Ibrahim & Naila Athasyah Fikri",
      "kontingen": "Universitas Jenderal Soedirman",
      "page": 31
    },
    {
      "slot": "POOL_B:1",
      "name": "Ollivia Maharani & Tiqo Akbar",
      "kontingen": "Universitas Negeri Padang",
      "page": 32
    },
    {
      "slot": "POOL_B:2",
      "name": "Revan Catur Cakti Putra Jatayu & Sheila Wardatul Jannah",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 32
    },
    {
      "slot": "POOL_B:3",
      "name": "Haekhal Wirakusuma & Nayla Athiyah Syafiq",
      "kontingen": "Universitas Syiah Kuala",
      "page": 32
    },
    {
      "slot": "POOL_B:4",
      "name": "Muhammad Rizqan Thaiba Karsa & Sovi Herlina Putri",
      "kontingen": "Universitas Lambung Mangkurat",
      "page": 32
    },
    {
      "slot": "POOL_B:5",
      "name": "Azzam Mahardika Prabowo & Frenchiora Estriafahra",
      "kontingen": "Universitas Diponegoro",
      "page": 32
    },
    {
      "slot": "POOL_B:6",
      "name": "I Gede Arya Nandikeswara & Kadek Ayunda Widiantara Putri",
      "kontingen": "Universitas Udayana",
      "page": 32
    }
  ],
  "EMBU BERPASANGAN KYU KENSHI PUTRA": [
    {
      "slot": "POOL_A:1",
      "name": "Maulana Hidayah Syaif Ali Khan & Saddam Bintang Hermawan",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 33
    },
    {
      "slot": "POOL_A:2",
      "name": "Ridho Ananda Saputra & Tiqo Akbar",
      "kontingen": "Universitas Negeri Padang",
      "page": 33
    },
    {
      "slot": "POOL_A:3",
      "name": "Gabriel Ch. R. Ratuarat & Novaldino Seserio Naitboho",
      "kontingen": "Universitas Nusa Cendana",
      "page": 33
    },
    {
      "slot": "POOL_A:4",
      "name": "Gilang Ramadhan Al Fayed & Mazbha Wahyu Ramadhan",
      "kontingen": "Universitas Diponegoro",
      "page": 33
    },
    {
      "slot": "POOL_A:5",
      "name": "I Gede Arya Nandikeswara & I Kadek Satria Wardana",
      "kontingen": "Universitas Udayana",
      "page": 33
    },
    {
      "slot": "POOL_B:1",
      "name": "Buana Attar Ibrahim & Ivander Cetta Praseka",
      "kontingen": "Universitas Jenderal Soedirman",
      "page": 34
    },
    {
      "slot": "POOL_B:2",
      "name": "Didi Rahim Ramadhan & Mohammad Fatur Rahman",
      "kontingen": "UNIVERSITAS 17 AGUSTUS 1945 SAMARINDA",
      "page": 34
    },
    {
      "slot": "POOL_B:3",
      "name": "Hanif Alrasyid & Muhammad Rekza Khaidar Pashya",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 34
    },
    {
      "slot": "POOL_B:4",
      "name": "M. Zufar Alfa Rizki & Muhammad Idris Murtadha",
      "kontingen": "Universitas Gadjah Mada",
      "page": 34
    },
    {
      "slot": "POOL_B:5",
      "name": "Haidar Rifqy & Muhammad Nizar Hazmi Mardhotillah",
      "kontingen": "Universitas Padjadjaran",
      "page": 34
    }
  ],
  "EMBU BERPASANGAN KYU KENSHI PUTRI": [
    {
      "slot": "POOL_A:1",
      "name": "Dewi Siti Aminah & Kayla Putri Ramadhani",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 35
    },
    {
      "slot": "POOL_A:2",
      "name": "Maharani Ahlullah Qadr & Ni Nyoman Radin Listuhayu Tejamaya",
      "kontingen": "Universitas Udayana",
      "page": 35
    },
    {
      "slot": "POOL_A:3",
      "name": "Efrain Shafa Carrenisa & Georgine Najwa Ardhea Maharani",
      "kontingen": "Universitas Padjadjaran",
      "page": 35
    },
    {
      "slot": "POOL_A:4",
      "name": "Baiq Nelfia Annisa & Titi Julfika",
      "kontingen": "Universitas Mataram",
      "page": 35
    },
    {
      "slot": "POOL_A:5",
      "name": "Dita Syifa Syuhada & Thalita Charisya Ningtyas",
      "kontingen": "Universitas Jambi",
      "page": 35
    },
    {
      "slot": "POOL_A:6",
      "name": "Indriyana Sari & Naurah Azarine",
      "kontingen": "Universitas Mulawarman",
      "page": 35
    },
    {
      "slot": "POOL_B:1",
      "name": "Frenchiora Estriafahra & Imala Putri Avia",
      "kontingen": "Universitas Diponegoro",
      "page": 36
    },
    {
      "slot": "POOL_B:2",
      "name": "Iasha Vonka Rodham & Iffa Ayasha Irwanto",
      "kontingen": "Universitas Indonesia",
      "page": 36
    },
    {
      "slot": "POOL_B:3",
      "name": "Firsha Ayu Listanti & Inggar Cahya Wahyu Putri",
      "kontingen": "Universitas Airlangga",
      "page": 36
    },
    {
      "slot": "POOL_B:4",
      "name": "Angellica Ara Silviana Aibini & Sheila Wardatul Jannah",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 36
    },
    {
      "slot": "POOL_B:5",
      "name": "Raesyaulia Ifra Adiwijaya & Wanda Dian Pratiwi",
      "kontingen": "Universitas Sebelas Maret",
      "page": 36
    },
    {
      "slot": "POOL_B:6",
      "name": "Faradiba Qotrunada Fatqurochim & Navra Najma Alfurrohmah",
      "kontingen": "Universitas Jember",
      "page": 36
    }
  ],
  "EMBU BERPASANGAN YUDANSHA CAMPURAN": [
    {
      "slot": "GAME_1:1",
      "name": "Maria Martina Chrisancti Fernandez & Mario Gaudensio Anatake Herin",
      "kontingen": "Universitas Nusa Cendana",
      "page": 37
    },
    {
      "slot": "GAME_1:2",
      "name": "Anak Agung Ngurah Agung Wira Bhagawanta & Komang Adinda Maheswari Oka",
      "kontingen": "Universitas Udayana",
      "page": 37
    },
    {
      "slot": "GAME_1:3",
      "name": "Muthia Dianisa Rahmasari & Sabiq Habiburrahman Zarkasi",
      "kontingen": "Universitas Diponegoro",
      "page": 37
    },
    {
      "slot": "GAME_1:4",
      "name": "Intan Sari Humairah & Muhammad Saddam Difani",
      "kontingen": "Universitas Negeri Padang",
      "page": 37
    },
    {
      "slot": "GAME_1:5",
      "name": "Ida Bagus Kade Budiartawan & Pande Made Mirah Permata Sari",
      "kontingen": "Universitas Pendidikan Ganesha",
      "page": 37
    },
    {
      "slot": "GAME_2:1",
      "name": "Intan Sari Humairah & Muhammad Saddam Difani",
      "kontingen": "Universitas Negeri Padang",
      "page": 38
    },
    {
      "slot": "GAME_2:2",
      "name": "Anak Agung Ngurah Agung Wira Bhagawanta & Komang Adinda Maheswari Oka",
      "kontingen": "Universitas Udayana",
      "page": 38
    },
    {
      "slot": "GAME_2:3",
      "name": "Maria Martina Chrisancti Fernandez & Mario Gaudensio Anatake Herin",
      "kontingen": "Universitas Nusa Cendana",
      "page": 38
    },
    {
      "slot": "GAME_2:4",
      "name": "Ida Bagus Kade Budiartawan & Pande Made Mirah Permata Sari",
      "kontingen": "Universitas Pendidikan Ganesha",
      "page": 38
    },
    {
      "slot": "GAME_2:5",
      "name": "Muthia Dianisa Rahmasari & Sabiq Habiburrahman Zarkasi",
      "kontingen": "Universitas Diponegoro",
      "page": 38
    }
  ],
  "EMBU TANDOKU KYU 2/KYU 1 PUTRA": [
    {
      "slot": "POOL_A:1",
      "name": "Lelaki Restu Bhumi",
      "kontingen": "Institut Teknologi Sumatera",
      "page": 39
    },
    {
      "slot": "POOL_A:2",
      "name": "Muhammad Razan Ihsan",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 39
    },
    {
      "slot": "POOL_A:3",
      "name": "Muhammad Ihsan Mahardika Farid",
      "kontingen": "Universitas Padjadjaran",
      "page": 39
    },
    {
      "slot": "POOL_A:4",
      "name": "Arfan Faizan",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 39
    },
    {
      "slot": "POOL_A:5",
      "name": "Muhammad Akbar Fadillah",
      "kontingen": "Universitas Esa Unggul",
      "page": 39
    },
    {
      "slot": "POOL_A:6",
      "name": "Revan Catur Cakti Putra Jatayu",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 39
    },
    {
      "slot": "POOL_A:7",
      "name": "Favian Nabil Istiawan",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 39
    },
    {
      "slot": "POOL_A:8",
      "name": "Yedija Oktovianus Tampani",
      "kontingen": "Universitas Mulawarman",
      "page": 39
    },
    {
      "slot": "POOL_A:9",
      "name": "Candra April Ade Pratama",
      "kontingen": "Universitas Pendidikan Mandalika",
      "page": 39
    },
    {
      "slot": "POOL_B:1",
      "name": "Muhammad Fadhil",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 40
    },
    {
      "slot": "POOL_B:2",
      "name": "Andrian Septiano",
      "kontingen": "Universitas Mataram",
      "page": 40
    },
    {
      "slot": "POOL_B:3",
      "name": "Didi Rahim Ramadhan",
      "kontingen": "UNIVERSITAS 17 AGUSTUS 1945 SAMARINDA",
      "page": 40
    },
    {
      "slot": "POOL_B:4",
      "name": "Dion Kristover Sianturi",
      "kontingen": "Universitas Indonesia",
      "page": 40
    },
    {
      "slot": "POOL_B:5",
      "name": "Gabriel Ch. R. Ratuarat",
      "kontingen": "Universitas Nusa Cendana",
      "page": 40
    },
    {
      "slot": "POOL_B:6",
      "name": "Satrio Maulana Jayaningprang",
      "kontingen": "Universitas Diponegoro",
      "page": 40
    },
    {
      "slot": "POOL_B:7",
      "name": "Andhika Pratama",
      "kontingen": "Universitas Jambi",
      "page": 40
    },
    {
      "slot": "POOL_B:8",
      "name": "Muhammad Rafiq Nurfalah",
      "kontingen": "STTKD Yogyakarta",
      "page": 40
    },
    {
      "slot": "POOL_B:9",
      "name": "Dewa Made Arjuna Ararya",
      "kontingen": "Universitas Diponegoro",
      "page": 40
    },
    {
      "slot": "POOL_C:1",
      "name": "Arya Dika Saputra",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 41
    },
    {
      "slot": "POOL_C:2",
      "name": "Lalu Maman Husnul Hak",
      "kontingen": "Universitas Pendidikan Mandalika",
      "page": 41
    },
    {
      "slot": "POOL_C:3",
      "name": "I Kadek Satria Wardana",
      "kontingen": "Universitas Udayana",
      "page": 41
    },
    {
      "slot": "POOL_C:4",
      "name": "Nadhif Faal Sakhi Arkananta",
      "kontingen": "Universitas Diponegoro",
      "page": 41
    },
    {
      "slot": "POOL_C:5",
      "name": "Agus Ifan Riyadi",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 41
    },
    {
      "slot": "POOL_C:6",
      "name": "Muhammad Farel Ramadhani",
      "kontingen": "Institut Teknologi Sumatera",
      "page": 41
    },
    {
      "slot": "POOL_C:7",
      "name": "Muhammad Ridho Billah Rusnandar",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 41
    },
    {
      "slot": "POOL_C:8",
      "name": "Frederik Alvaro Hendriques",
      "kontingen": "Universitas Timor",
      "page": 41
    },
    {
      "slot": "POOL_C:9",
      "name": "Aryaseta Chandra Putra",
      "kontingen": "Universitas Sultan Ageng Tirtayasa",
      "page": 41
    },
    {
      "slot": "POOL_D:1",
      "name": "Yohanes Anselmo Mau",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 42
    },
    {
      "slot": "POOL_D:2",
      "name": "Novaldino Seserio Naitboho",
      "kontingen": "Universitas Nusa Cendana",
      "page": 42
    },
    {
      "slot": "POOL_D:3",
      "name": "Gilberto Farelino Totomone",
      "kontingen": "Universitas Pelita Harapan",
      "page": 42
    },
    {
      "slot": "POOL_D:4",
      "name": "Satria Muktiya Raja",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 42
    },
    {
      "slot": "POOL_D:5",
      "name": "William Jonas Situmorang",
      "kontingen": "Universitas Pendidikan Ganesha",
      "page": 42
    },
    {
      "slot": "POOL_D:6",
      "name": "Muhammad Rekza Khaidar Pashya",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 42
    },
    {
      "slot": "POOL_D:7",
      "name": "I Gede Arya Nandikeswara",
      "kontingen": "Universitas Udayana",
      "page": 42
    },
    {
      "slot": "POOL_D:8",
      "name": "Muhammad Aditya Kadavi",
      "kontingen": "Universitas Sultan Ageng Tirtayasa",
      "page": 42
    },
    {
      "slot": "POOL_D:9",
      "name": "Gilbran Robiansya",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 42
    },
    {
      "slot": "POOL_E:1",
      "name": "Ridho Ananda Saputra",
      "kontingen": "Universitas Negeri Padang",
      "page": 43
    },
    {
      "slot": "POOL_E:2",
      "name": "Muhamad Aldino Cafrawie",
      "kontingen": "Universitas Indonesia",
      "page": 43
    },
    {
      "slot": "POOL_E:3",
      "name": "Ade Riszki Ramadhan",
      "kontingen": "Universitas Sultan Ageng Tirtayasa",
      "page": 43
    },
    {
      "slot": "POOL_E:4",
      "name": "Berfex Ramadani",
      "kontingen": "Universitas Lambung Mangkurat",
      "page": 43
    },
    {
      "slot": "POOL_E:5",
      "name": "Wan Adlu Syazci",
      "kontingen": "Telkom University Jakarta",
      "page": 43
    },
    {
      "slot": "POOL_E:6",
      "name": "M. Zufar Alfa Rizki",
      "kontingen": "Universitas Gadjah Mada",
      "page": 43
    },
    {
      "slot": "POOL_E:7",
      "name": "Dionisius Dwiyoga Reyhan Adi Nugroho",
      "kontingen": "Universitas Jenderal Soedirman",
      "page": 43
    },
    {
      "slot": "POOL_E:8",
      "name": "Dwi Yahya Pangestu",
      "kontingen": "Universitas Terbuka Mataram",
      "page": 43
    },
    {
      "slot": "POOL_E:9",
      "name": "Azmy Aqil",
      "kontingen": "Universitas Syiah Kuala",
      "page": 43
    }
  ],
  "EMBU TANDOKU KYU 2/KYU 1 PUTRI": [
    {
      "slot": "POOL_A:1",
      "name": "Sunnia Cahaya Pertiwi",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 44
    },
    {
      "slot": "POOL_A:2",
      "name": "Dwi Nurhayati Nufus",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 44
    },
    {
      "slot": "POOL_A:3",
      "name": "Wanda Dian Pratiwi",
      "kontingen": "Universitas Sebelas Maret",
      "page": 44
    },
    {
      "slot": "POOL_A:4",
      "name": "Naila Athasyah Fikri",
      "kontingen": "Universitas Jenderal Soedirman",
      "page": 44
    },
    {
      "slot": "POOL_A:5",
      "name": "Fahmida Az-zahra Nafisa",
      "kontingen": "Universitas Sebelas Maret",
      "page": 44
    },
    {
      "slot": "POOL_A:6",
      "name": "Iasha Vonka Rodham",
      "kontingen": "Universitas Indonesia",
      "page": 44
    },
    {
      "slot": "POOL_A:7",
      "name": "Gradiana Oematan",
      "kontingen": "Universitas Timor",
      "page": 44
    },
    {
      "slot": "POOL_A:8",
      "name": "Nadifa Amira",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 44
    },
    {
      "slot": "POOL_B:1",
      "name": "Baiq Nelfia Annisa",
      "kontingen": "Universitas Mataram",
      "page": 45
    },
    {
      "slot": "POOL_B:2",
      "name": "Emanuela Maria Sekar L.p.w.",
      "kontingen": "Universitas Sebelas Maret",
      "page": 45
    },
    {
      "slot": "POOL_B:3",
      "name": "Hafidzah Arasy",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 45
    },
    {
      "slot": "POOL_B:4",
      "name": "Ellena Bekti Anjani",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 45
    },
    {
      "slot": "POOL_B:5",
      "name": "Alaja Qiara Rendra",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 45
    },
    {
      "slot": "POOL_B:6",
      "name": "Ni Nyoman Radin Listuhayu Tejamaya",
      "kontingen": "Universitas Udayana",
      "page": 45
    },
    {
      "slot": "POOL_B:7",
      "name": "Novita Sari",
      "kontingen": "Universitas Airlangga",
      "page": 45
    },
    {
      "slot": "POOL_B:8",
      "name": "Elysia Farahdifa",
      "kontingen": "Universitas Jambi",
      "page": 45
    },
    {
      "slot": "POOL_C:1",
      "name": "Sophie Nabila Ekidya",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 46
    },
    {
      "slot": "POOL_C:2",
      "name": "Ester Ardani Gok Uli",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 46
    },
    {
      "slot": "POOL_C:3",
      "name": "Kalila Emiliyana Saputri",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 46
    },
    {
      "slot": "POOL_C:4",
      "name": "Hana Azzahra",
      "kontingen": "Universitas Padjadjaran",
      "page": 46
    },
    {
      "slot": "POOL_C:5",
      "name": "Nisrina Sabina",
      "kontingen": "Universitas Sebelas Maret",
      "page": 46
    },
    {
      "slot": "POOL_C:6",
      "name": "Komang Nikita Pradnyani",
      "kontingen": "Universitas Pendidikan Ganesha",
      "page": 46
    },
    {
      "slot": "POOL_C:7",
      "name": "Salsabila Karina Novan",
      "kontingen": "Universitas Mulawarman",
      "page": 46
    },
    {
      "slot": "POOL_C:8",
      "name": "Dinda Zahra Khairunnisa",
      "kontingen": "Politeknik Pembangunan Pertanian Malang",
      "page": 46
    },
    {
      "slot": "POOL_D:1",
      "name": "Aura Vivian Budiono",
      "kontingen": "Universitas Pendidikan Mandalika",
      "page": 47
    },
    {
      "slot": "POOL_D:2",
      "name": "Ollivia Maharani",
      "kontingen": "Universitas Negeri Padang",
      "page": 47
    },
    {
      "slot": "POOL_D:3",
      "name": "Melissa Toh",
      "kontingen": "Universitas Nusa Cendana",
      "page": 47
    },
    {
      "slot": "POOL_D:4",
      "name": "Maria Devanti Yusti Nuhan",
      "kontingen": "Politeknik Negeri Kupang",
      "page": 47
    },
    {
      "slot": "POOL_D:5",
      "name": "Faradiba Qotrunada Fatqurochim",
      "kontingen": "Universitas Jember",
      "page": 47
    },
    {
      "slot": "POOL_D:6",
      "name": "Indriyana Sari",
      "kontingen": "Universitas Mulawarman",
      "page": 47
    },
    {
      "slot": "POOL_D:7",
      "name": "Dinari Tahta Arifin",
      "kontingen": "Institut Teknologi Sumatera",
      "page": 47
    },
    {
      "slot": "POOL_E:1",
      "name": "Georgine Najwa Ardhea Maharani",
      "kontingen": "Universitas Padjadjaran",
      "page": 48
    },
    {
      "slot": "POOL_E:2",
      "name": "Imala Putri Avia",
      "kontingen": "Universitas Diponegoro",
      "page": 48
    },
    {
      "slot": "POOL_E:3",
      "name": "Maharani Ahlullah Qadr",
      "kontingen": "Universitas Udayana",
      "page": 48
    },
    {
      "slot": "POOL_E:4",
      "name": "Stefani Angelita Prabudi",
      "kontingen": "Universitas Pelita Harapan",
      "page": 48
    },
    {
      "slot": "POOL_E:5",
      "name": "Kadek Ayunda Widiantara Putri",
      "kontingen": "Universitas Udayana",
      "page": 48
    },
    {
      "slot": "POOL_E:6",
      "name": "Fitri Taqiyah Hanifah",
      "kontingen": "Universitas Padjadjaran",
      "page": 48
    },
    {
      "slot": "POOL_E:7",
      "name": "Keivy Nafissa Rahadi",
      "kontingen": "Universitas Islam Negeri Mataram",
      "page": 48
    }
  ],
  "EMBU TANDOKU KYU 4/KYU 3 PUTRA": [
    {
      "slot": "GAME_1:1",
      "name": "Fahad Mahendra Ruslan Putra",
      "kontingen": "Universitas Airlangga",
      "page": 49
    },
    {
      "slot": "GAME_1:2",
      "name": "Agra Safio Sitompul",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 49
    },
    {
      "slot": "GAME_1:3",
      "name": "Dimitra Muhammad Azizi",
      "kontingen": "Universitas Gadjah Mada",
      "page": 49
    },
    {
      "slot": "GAME_1:4",
      "name": "M. Kay Arishandho Dharmawan",
      "kontingen": "Universitas Sebelas Maret",
      "page": 49
    },
    {
      "slot": "GAME_2:1",
      "name": "M. Kay Arishandho Dharmawan",
      "kontingen": "Universitas Sebelas Maret",
      "page": 50
    },
    {
      "slot": "GAME_2:2",
      "name": "Dimitra Muhammad Azizi",
      "kontingen": "Universitas Gadjah Mada",
      "page": 50
    },
    {
      "slot": "GAME_2:3",
      "name": "Fahad Mahendra Ruslan Putra",
      "kontingen": "Universitas Airlangga",
      "page": 50
    },
    {
      "slot": "GAME_2:4",
      "name": "Agra Safio Sitompul",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 50
    }
  ],
  "EMBU TANDOKU KYU 4/KYU 3 PUTRI": [
    {
      "slot": "GAME_1:1",
      "name": "Afra Celsilya Paling",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 51
    },
    {
      "slot": "GAME_1:2",
      "name": "Silva Nazuwa",
      "kontingen": "Universitas Syiah Kuala",
      "page": 51
    },
    {
      "slot": "GAME_1:3",
      "name": "Kristin Tsiompah",
      "kontingen": "Universitas Timor",
      "page": 51
    },
    {
      "slot": "GAME_1:4",
      "name": "Radiatun Safira",
      "kontingen": "Universitas Mataram",
      "page": 51
    },
    {
      "slot": "GAME_1:5",
      "name": "Irene Dopong Tonung",
      "kontingen": "Universitas Pelita Harapan",
      "page": 51
    },
    {
      "slot": "GAME_2:1",
      "name": "Silva Nazuwa",
      "kontingen": "Universitas Syiah Kuala",
      "page": 52
    },
    {
      "slot": "GAME_2:2",
      "name": "Radiatun Safira",
      "kontingen": "Universitas Mataram",
      "page": 52
    },
    {
      "slot": "GAME_2:3",
      "name": "Kristin Tsiompah",
      "kontingen": "Universitas Timor",
      "page": 52
    },
    {
      "slot": "GAME_2:4",
      "name": "Irene Dopong Tonung",
      "kontingen": "Universitas Pelita Harapan",
      "page": 52
    },
    {
      "slot": "GAME_2:5",
      "name": "Afra Celsilya Paling",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 52
    }
  ],
  "EMBU TANDOKU YUDANSHA PUTRA": [
    {
      "slot": "POOL_A:1",
      "name": "Ida Bagus Kade Budiartawan",
      "kontingen": "Universitas Pendidikan Ganesha",
      "page": 53
    },
    {
      "slot": "POOL_A:2",
      "name": "Naya Zildjian Putra Raya",
      "kontingen": "UIN SAIZU",
      "page": 53
    },
    {
      "slot": "POOL_A:3",
      "name": "Muhammad Saddam Difani",
      "kontingen": "Universitas Negeri Padang",
      "page": 53
    },
    {
      "slot": "POOL_A:4",
      "name": "Naufal Gading Arya Rakaditya",
      "kontingen": "Universitas Jenderal Soedirman",
      "page": 53
    },
    {
      "slot": "POOL_A:5",
      "name": "Anak Agung Ngurah Agung Wira Bhagawanta",
      "kontingen": "Universitas Udayana",
      "page": 53
    },
    {
      "slot": "POOL_A:6",
      "name": "Satria Bintang Randori",
      "kontingen": "Universitas Negeri Jakarta",
      "page": 53
    },
    {
      "slot": "POOL_A:7",
      "name": "Aradhea Bintang Yudanshaki",
      "kontingen": "Universitas Sebelas Maret",
      "page": 53
    },
    {
      "slot": "POOL_A:8",
      "name": "Muhammad Naafi Fadillah",
      "kontingen": "Universitas Lambung Mangkurat",
      "page": 53
    },
    {
      "slot": "POOL_A:9",
      "name": "Johannes Marulitua Christian Silitonga",
      "kontingen": "Universitas Methodist Indonesia",
      "page": 53
    },
    {
      "slot": "POOL_B:1",
      "name": "Muhammad Zacki Yuswanto",
      "kontingen": "Universitas Gadjah Mada",
      "page": 54
    },
    {
      "slot": "POOL_B:2",
      "name": "Agus Wahab Suprianto Mulyo",
      "kontingen": "Universitas Negeri Surabaya",
      "page": 54
    },
    {
      "slot": "POOL_B:3",
      "name": "Aruna Uma Prayogo",
      "kontingen": "Politeknik Perkapalan Negeri Surabaya",
      "page": 54
    },
    {
      "slot": "POOL_B:4",
      "name": "Deka Ghaniy Pratama",
      "kontingen": "Politeknik Perkapalan Negeri Surabaya",
      "page": 54
    },
    {
      "slot": "POOL_B:5",
      "name": "Kadek Agus Dwi Dharma Putra",
      "kontingen": "Universitas Udayana",
      "page": 54
    },
    {
      "slot": "POOL_B:6",
      "name": "Nicholas Joe Putra Pratama",
      "kontingen": "Politeknik ATMI Surakarta",
      "page": 54
    },
    {
      "slot": "POOL_B:7",
      "name": "Mario Gaudensio Anatake Herin",
      "kontingen": "Universitas Nusa Cendana",
      "page": 54
    },
    {
      "slot": "POOL_B:8",
      "name": "Kevin Imanuel Celsio",
      "kontingen": "Universitas Nusa Cendana",
      "page": 54
    }
  ],
  "EMBU TANDOKU YUDANSHA PUTRI": [
    {
      "slot": "POOL_A:1",
      "name": "Maria Vincentia Chrisancta Fernandez",
      "kontingen": "Universitas Nusa Cendana",
      "page": 55
    },
    {
      "slot": "POOL_A:2",
      "name": "Oryza Dyah Auliani",
      "kontingen": "Universitas Diponegoro",
      "page": 55
    },
    {
      "slot": "POOL_A:3",
      "name": "Meisya Nurnaya Putri",
      "kontingen": "Universitas Mulawarman",
      "page": 55
    },
    {
      "slot": "POOL_A:4",
      "name": "Rafida Prima Syifa",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 55
    },
    {
      "slot": "POOL_A:5",
      "name": "Komang Novy Andani",
      "kontingen": "Universitas Pendidikan Ganesha",
      "page": 55
    },
    {
      "slot": "POOL_A:6",
      "name": "Lale Azzahra Chendra Parastika Malik",
      "kontingen": "Universitas Mataram",
      "page": 55
    },
    {
      "slot": "POOL_A:7",
      "name": "Komang Adinda Maheswari Oka",
      "kontingen": "Universitas Udayana",
      "page": 55
    },
    {
      "slot": "POOL_B:1",
      "name": "Sonya Fatira Adelia",
      "kontingen": "Institut Syekh Abdul Halim Hasan Binjai",
      "page": 56
    },
    {
      "slot": "POOL_B:2",
      "name": "Melfa Noormalia Faudi",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 56
    },
    {
      "slot": "POOL_B:3",
      "name": "Winda Gusti Laila",
      "kontingen": "Universitas Negeri Padang",
      "page": 56
    },
    {
      "slot": "POOL_B:4",
      "name": "Agatha Oursula Siki",
      "kontingen": "Politeknik Negeri Kupang",
      "page": 56
    },
    {
      "slot": "POOL_B:5",
      "name": "Novika Nanda Prastika",
      "kontingen": "Universitas Negeri Yogyakarta",
      "page": 56
    },
    {
      "slot": "POOL_B:6",
      "name": "Jessica Weekly Julyansi Adoe",
      "kontingen": "Universitas Ciputra Jakarta",
      "page": 56
    },
    {
      "slot": "POOL_B:7",
      "name": "Theresia Bagur",
      "kontingen": "Universitas Nusa Cendana",
      "page": 56
    }
  ]
}
MK5042PDF
,true,512,JSON_THROW_ON_ERROR);return $ref;}

// V50.37 - authoritative locked Embu Berpasangan Pool identity. Read-only helpers.
function mk5037Norm($v): string {
    $v=trim((string)$v); $v=preg_replace('/\s+/u',' ',$v)??$v;
    return function_exists('mb_strtolower')?mb_strtolower($v,'UTF-8'):strtolower($v);
}
function mk5037Slot(array $r): ?string {
    if (stripos((string)($r['nama_kategori']??''),'berpasangan')===false || stripos((string)($r['jenis_lomba']??''),'randori')!==false) return null;
    $ket=(string)($r['keterangan_partai']??'');
    if (!preg_match('/\bPOOL[\s_-]*([A-I])\b/i',$ket,$p) || preg_match('/\bFINAL\b/i',$ket)) return null;
    if (!preg_match('/\b(?:TAMPIL\s*(?:NO\.?\s*)?|GAME[\s_-]*)(\d+)\b/i',$ket,$n)) return 'INVALID';
    return 'POOL_'.strtoupper($p[1]).':'.(int)$n[1];
}
function mk5037Query(PDO $pdo,string $sql,array $args=[]): array {
    $s=$pdo->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_ASSOC)?:[];
}
function mk5037Load(PDO $pdo,int $kid): array {
    $a=mk5037Query($pdo,"SELECT a.hasil_json,a.hasil_hash FROM drawing_audit_log_v2 a JOIN drawing_protocol_state s ON s.kelas_id=a.kelas_id AND s.run_id=a.run_id JOIN master_kelas k ON k.id=a.kelas_id WHERE a.kelas_id=? AND a.drawing_key='pool' AND a.round_no=3 AND UPPER(TRIM(s.status))='SAVED' AND LOWER(TRIM(k.status_drawing))='sudah diundi'",[$kid]);
    if(count($a)!==1) throw new RuntimeException('Audit Drawing putaran 3 terkunci tidak ditemukan/ambigu.');
    $raw=(string)$a[0]['hasil_json']; $payload=json_decode($raw,true);
    if(!is_array($payload)||!is_array($payload['pools']??null)) throw new RuntimeException('Format snapshot Pool tidak valid.');
    $hash=(string)($a[0]['hasil_hash']??'');
    $reencoded=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($hash==='' || (!hash_equals($hash,hash('sha256',$raw)) && !hash_equals($hash,hash('sha256',(string)$reencoded)))) throw new RuntimeException('Hash audit Drawing tidak cocok.');
    $map=[];$ids=[];
    foreach($payload['pools'] as $p=>$list){
        if(!preg_match('/^POOL_([A-I])$/',(string)$p)||!is_array($list)) throw new RuntimeException('Label Pool audit tidak valid.');
        foreach($list as $v){
            $id=(int)($v['id']??0);$no=(int)($v['nomor_undian']??0);$n1=trim((string)($v['nama']??''));$n2=trim((string)($v['nama_atlet_2']??''));$k=trim((string)($v['kontingen']??''));$slot=$p.':'.$no;
            if($id<=0||$no<=0||$n1===''||$n2===''||$k===''||$k==='-'||$n1==='-'||$n2==='-'||stripos($n2,'belum lengkap')!==false||isset($map[$slot])||isset($ids[$id])||mk5037Norm($n1)===mk5037Norm($n2)) throw new RuntimeException('Identitas/nomor undian audit tidak lengkap atau duplikat.');
            $ids[$id]=true;$map[$slot]=['pid'=>$id,'n1'=>$n1,'n2'=>$n2,'name'=>$n1.' & '.$n2,'kontingen'=>$k];
        }
    }
    $db=[];
    foreach(mk5037Query($pdo,"SELECT peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id=?",[$kid]) as $r){
        $b=strtoupper(trim((string)$r['babak']));if(!preg_match('/^POOL_[A-I]$/',$b))continue;
        $key=$b.':'.(int)$r['nomor_undian'];if(isset($db[$key]))throw new RuntimeException('Slot hasil_drawing duplikat.');$db[$key]=(int)$r['peserta_id'];
    }
    if(!$map||count($map)!==count($db))throw new RuntimeException('Jumlah slot snapshot dan hasil_drawing tidak sama.');
    foreach($map as $key=>$p)if(($db[$key]??0)!==$p['pid'])throw new RuntimeException('Snapshot dan hasil_drawing berbeda di '.$key.'.');
    return $map;
}
function mk5037NameMatches(string $raw,array $p): bool {
    $raw=trim($raw);
    if(preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u',$raw,$m)){
        if(mk5037Norm($m[2])!==mk5037Norm($p['kontingen']))return false;$raw=$m[1];
    }
    $parts=strpos($raw,'&')!==false ? preg_split('/\s*&\s*/u',$raw,-1,PREG_SPLIT_NO_EMPTY) : preg_split('/\s+dan\s+/iu',$raw,-1,PREG_SPLIT_NO_EMPTY);
    if(count($parts)!==2)return false;
    $a=array_map('mk5037Norm',$parts);$b=[mk5037Norm($p['n1']),mk5037Norm($p['n2'])];sort($a);sort($b);return $a===$b;
}
function mk5037Identity(PDO $pdo,array $p): array {
    $ids=[];$photos=[];
    foreach([$p['n1'],$p['n2']] as $n){
        $r=mk5037Query($pdo,"SELECT a.id,a.foto_atlet FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?)) AND LOWER(TRIM(k.nama_kontingen))=LOWER(TRIM(?))",[$n,$p['kontingen']]);
        if(count($r)!==1||(int)$r[0]['id']<=0)throw new RuntimeException('Master atlet tidak unik: '.$n);
        $ids[]=(int)$r[0]['id'];$photos[]=trim((string)($r[0]['foto_atlet']??''));
    }
    if(count(array_unique($ids))!==2)throw new RuntimeException('ID atlet pasangan duplikat.');
    return ['ids'=>$ids,'photos'=>$photos];
}
function mk5037Ids($raw): array {
    $a=json_decode((string)$raw,true);if(!is_array($a))return []; $a=array_values(array_unique(array_map('intval',$a)));sort($a);return $a;
}
function mk5037Diff(array $row,array $p,array $identity): string {
    if(!mk5037NameMatches((string)($row['atlet_merah']??''),$p))return 'Nama/ID pasangan rundown berbeda atau masih placeholder.';
    $k=mk5037Norm($row['kontingen_merah']??'');if($k!==mk5037Norm($p['kontingen']))return 'Kontingen rundown belum sesuai.';
    if(!in_array(trim((string)($row['atlet_putih']??'')),['','-'],true))return 'Sudut putih tidak kosong (bukan penampilan satu sisi).';
    $ids=$identity['ids'];sort($ids);
    if(array_key_exists('athlete_ids_merah',$row)&&mk5037Ids($row['athlete_ids_merah'])!==$ids)return 'ID atlet merah berbeda.';
    if(array_key_exists('potential_athlete_ids',$row)&&mk5037Ids($row['potential_athlete_ids'])!==$ids)return 'ID potensi atlet berbeda.';
    if(array_key_exists('athlete_ids_putih',$row)&&mk5037Ids($row['athlete_ids_putih']))return 'ID atlet putih tidak kosong.';
    return '';
}
function mk5037Expected(PDO $pdo,array $row): ?array {
    $slot=mk5037Slot($row);if($slot===null)return null;
    if($slot==='INVALID')throw new RuntimeException('Nomor tampil Pool tidak terbaca.');
    static $cache=[],$identities=[];$kid=(int)$row['master_kelas_id'];
    if(!isset($cache[$kid]))$cache[$kid]=mk5037Load($pdo,$kid);
    if(!isset($cache[$kid][$slot]))throw new RuntimeException('Slot '.$slot.' tidak ada di Drawing terkunci.');
    $p=$cache[$kid][$slot];if(!isset($identities[$kid][$slot]))$identities[$kid][$slot]=mk5037Identity($pdo,$p);$identity=$identities[$kid][$slot];
    return ['p'=>$p,'identity'=>$identity,'slot'=>$slot,'diff'=>mk5037Diff($row,$p,$identity)];
}
function mk5037Guard(PDO $pdo,int $rid): ?array {
    $r=mk5037Query($pdo,'SELECT rd.*,mk.nama_kategori,mk.jenis_lomba FROM rundown_detail rd JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.id=?',[$rid]);
    if(count($r)!==1)return null;
    $e=mk5037Expected($pdo,$r[0]);
    if($e&&$e['diff']!=='')throw new RuntimeException('V50.37: '.$e['slot'].' tidak sinkron dengan Drawing. '.$e['diff'].' Buka Audit Pool V50.37 sebelum menilai.');
    return $e;
}

function mk5037HistoricalConflict(array $v): bool {
    $r=$v['row'];$p=$v['p'];$ids=$v['identity']['ids'];sort($ids);
    if(!mk5037NameMatches((string)($r['atlet_merah']??''),$p))return true;
    $k=mk5037Norm($r['kontingen_merah']??'');if($k!==''&&$k!=='-'&&$k!==mk5037Norm($p['kontingen']))return true;
    foreach(['athlete_ids_merah','potential_athlete_ids'] as $c){$a=mk5037Ids($r[$c]??'');if($a&&$a!==$ids)return true;}
    return !in_array(trim((string)($r['atlet_putih']??'')),['','-'],true)||!empty(mk5037Ids($r['athlete_ids_putih']??''));
}

function h39($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function emptySession39(array $s): bool {
    foreach(['total_nilai_merah','total_nilai_putih'] as $c){if(!array_key_exists($c,$s)||($s[$c]!==null&&$s[$c]!==''&&(!is_numeric($s[$c])||(float)$s[$c]!=0.0)))return false;}
    return array_key_exists('pemenang',$s)&&trim((string)$s['pemenang'])===''&&array_key_exists('is_published',$s)&&(int)$s['is_published']===0&&(int)($s['is_randori']??1)===0&&(int)($s['is_berpasangan']??0)===1&&(int)($s['is_beregu']??1)===0&&strtolower((string)($s['active_corner']??''))==='merah';
}
function mk5038State(PDO $pdo,int $id): array {
    $lock=$pdo->inTransaction()?' FOR UPDATE':'';$blocks=[];$notes=[];
    $states=mk5037Query($pdo,'SELECT court_id,status,started_at,finished_at FROM panitera_assignment_state WHERE rundown_id=? ORDER BY court_id'.$lock,[$id]);
    foreach($states as $r){$status=strtolower(trim((string)$r['status']));$notes[]='Court '.$r['court_id'].' / '.$status.' / mulai '.($r['started_at']??'-');if(!in_array($status,['queued','active'],true)||!empty($r['finished_at']))$blocks[]='Status '.$status.' / selesai';}
    if(count($states)>1)$blocks[]='Penugasan ganda';
    $ss=mk5037Query($pdo,'SELECT * FROM session_matras WHERE peserta_id=?'.$lock,[$id]);$session=$ss[0]??null;
    if(count($ss)>1)$blocks[]='Sesi ganda';
    if($session&&(!in_array(trim((string)($session['nama_putih']??'')),['','-'],true)||!in_array(trim((string)($session['kontingen_putih']??'')),['','-'],true)))$blocks[]='Sesi memiliki identitas sudut putih';
    if($session&&!emptySession39($session))$blocks[]='Sesi berisi nilai, pemenang, publish, atau konteks tidak cocok';
    if($session&&(!$states||strtolower((string)$states[0]['status'])!=='active'||(int)$states[0]['court_id']!==(int)$session['court_id']))$blocks[]='Sesi tidak konsisten dengan status MAIN';
    // A row with zero score in any real score table still blocks correction.
    foreach(['penilaian_sementara','penilaian_embu_disahkan','hasil_embu','pengesahan_pertandingan'] as $t){if(mk5037Query($pdo,"SELECT 1 FROM `$t` WHERE peserta_id=? LIMIT 1".$lock,[$id]))$blocks[]=$t;}
    // Optional metadata tables: absence is permitted only for features that are optional in V50.36.
    if(mk5042TableExists($pdo,'embu_denda_state')){
        $dr=mk5037Query($pdo,'SELECT * FROM embu_denda_state WHERE peserta_id=?'.$lock,[$id]);
        foreach($dr as $d){if(!mk5042EmptyDenda($d)||($states&& (int)($d['court_id']??0)!==(int)$states[0]['court_id']))$blocks[]='Denda/timer sudah tercatat';else $notes[]='Denda awal 0 (tidak diubah)';}
    }
    if(mk5042TableExists($pdo,'audit_juri_snapshot')&&mk5037Query($pdo,'SELECT 1 FROM audit_juri_snapshot WHERE peserta_id=? LIMIT 1'.$lock,[$id]))$blocks[]='audit_juri_snapshot';
    $tv=mk5042TableExists($pdo,'tv_presensi_state')?mk5037Query($pdo,'SELECT * FROM tv_presensi_state WHERE peserta_id=?'.$lock,[$id]):[];
    foreach($tv as $t){if(!$session||(int)$t['court_id']!==(int)$session['court_id']||strtolower((string)$t['mode'])!=='team'||trim((string)($t['nama_atlet']??''))!==''||trim((string)($t['foto_atlet']??''))!==''||(int)($t['urutan_atlet']??0)!==0||(int)($t['total_atlet']??0)!==0)$blocks[]='Presensi TV bukan state awal';}
    foreach(['var_recordings','randori_warning_log','tv_embu_ranking_publish'] as $t){$exists=mk5037Query($pdo,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);if($exists&&mk5037Query($pdo,"SELECT 1 FROM `$t` WHERE peserta_id=? LIMIT 1".$lock,[$id]))$blocks[]=$t;}
    return ['blocks'=>$blocks,'notes'=>$notes,'states'=>$states,'session'=>$session,'tv'=>$tv,'denda'=>$dr??[]];
}
function mk5037Plan(PDO $pdo,int $kid,bool $lock=false): array {
    $official=a5040load($pdo,$kid); if(!$official)throw new RuntimeException('Drawing terkunci tidak tersedia.');
    foreach($official as &$p){$p['name']=mk5041PairName($p);}unset($p);
    $class=mk5037Query($pdo,'SELECT nama_kategori FROM master_kelas WHERE id=?',[$kid]);
    if(count($class)!==1)throw new RuntimeException('Kelas tidak unik.');
    mk5041PdfCheck((string)$class[0]['nama_kategori'],$official);
    $rows=mk5037Query($pdo,'SELECT rd.*,mk.nama_kategori,mk.jenis_lomba,mk.sistem_pertandingan FROM rundown_detail rd JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.master_kelas_id=? ORDER BY rd.hari,rd.court,rd.urutan,rd.id'.($lock?' FOR UPDATE':''),[$kid]);
    $seen=[];$out=[];
    foreach($rows as $r){
        $slot=mk5041PairSlot($r);if($slot===null)continue;
        if(!isset($official[$slot])||isset($seen[$slot]))throw new RuntimeException('Slot rundown tidak cocok/duplikat: '.$slot);
        $seen[$slot]=true;$p=$official[$slot];$identity=mk5037Identity($pdo,$p);$diff=mk5037Diff($r,$p,$identity);
        // Names may be correct even if blank metadata: do not rename historical participants.
        $state=mk5038State($pdo,(int)$r['id']);
        if($state['session'] && (!mk5037NameMatches((string)($state['session']['nama_merah']??''),$p)||mk5037Norm($state['session']['kontingen_merah']??'')!==mk5037Norm($p['kontingen'])||!mk5037NameMatches((string)($state['session']['nama']??''),$p)||mk5037Norm($state['session']['kontingen']??'')!==mk5037Norm($p['kontingen']))) $diff=trim($diff.' Identitas sesi aktif berbeda.');
        $protected=implode('; ',$state['blocks']);
        if ($state['session'] && (int)$state['session']['court_id'] !== (int)$r['court']) $protected.='; Court sesi berbeda';
        foreach($state['states'] as $as) if((int)$as['court_id'] !== (int)$r['court']) $protected.='; Court penugasan berbeda';
        $legacyIds=[(int)$p['pid']];
        if(preg_match('/^PASANGAN\s*#\s*(\d+)$/i',trim((string)$r['atlet_merah']),$old))$legacyIds[]=(int)$old[1];
        foreach(array_unique($legacyIds) as $legacyId){
            if(mk5037Query($pdo,'SELECT 1 FROM hasil_embu WHERE kelas_id=? AND peserta_id=? LIMIT 1'.($lock?' FOR UPDATE':''),[$kid,$legacyId]))$protected.='; hasil_embu ID peserta legacy';
        }
        if(preg_match('/\bG-?\s*(\d+)\b/i',(string)$r['keterangan_partai'],$g)){
            if(mk5037Query($pdo,'SELECT 1 FROM log_skor_bagan WHERE kelas_id=? AND match_id=? LIMIT 1'.($lock?' FOR UPDATE':''),[$kid,'G-'.(int)$g[1]]))$protected.='; log_skor_bagan';
        }
        if(!in_array(trim((string)($r['atlet_putih']??'')),['','-'],true)||a5040ids($r['athlete_ids_putih']??'')!==[])$protected.='; Sudut putih tidak kosong; perlu telaah manual';
        $out[]=['row'=>$r,'p'=>$p,'identity'=>$identity,'slot'=>$slot,'diff'=>$diff,'protected'=>$protected,'state'=>$state];
    }
    if(count($seen)!==count($official))throw new RuntimeException('Jumlah slot rundown dan Drawing tidak sama. Tidak boleh memperbaiki otomatis.');
    return $out;
}

function media39($v):string{$v=trim((string)$v);return $v===''||$v==='-'?'':(preg_match('~^(https?://|data:image/|/|\./|uploads/|assets/)~i',$v)?$v:'uploads/'.ltrim($v,'/'));}
function fingerprint39(array $v):string{return hash('sha256',serialize($v));}
function write39(PDO $pdo,string $table,array $data,string $where,array $args):void{
    if(!in_array($table,['rundown_detail','session_matras'],true))throw new RuntimeException('Tabel tidak diizinkan');
    $set=[];foreach(array_keys($data) as $c)$set[]='`'.$c.'`=?';$q=$pdo->prepare('UPDATE '.$table.' SET '.implode(',',$set).' WHERE '.$where);$q->execute(array_merge(array_values($data),$args));
}
function apply39(PDO $pdo,array $v):void{
    if($v['protected']!==''||$v['diff']==='')throw new RuntimeException('Slot tidak layak dikoreksi.');
    $r=$v['row'];$p=$v['p'];$i=$v['identity'];$rid=(int)$r['id'];$kid=(int)$r['master_kelas_id'];$state=mk5038State($pdo,$rid);
    if($state['blocks']||$state!==$v['state'])throw new RuntimeException('Bukti aktivitas berubah; ulang audit.');
    $logoRows=mk5037Query($pdo,'SELECT logo_kontingen FROM kontingen WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?))',[$p['kontingen']]);if(count($logoRows)!==1)throw new RuntimeException('Kontingen tidak unik.');$logo=media39($logoRows[0]['logo_kontingen']);
    $data=['atlet_merah'=>$p['name'],'kontingen_merah'=>$p['kontingen']];
    foreach(['athlete_ids_merah','potential_athlete_ids'] as $c)if(array_key_exists($c,$r))$data[$c]=json_encode($i['ids']);
    foreach(['foto_1'=>0,'foto_2'=>1,'foto_merah_1'=>0,'foto_merah_2'=>1] as $c=>$j)if(array_key_exists($c,$r))$data[$c]=$i['photos'][$j];
    if(array_key_exists('logo_kontingen',$r))$data['logo_kontingen']=$logo;
    write39($pdo,'rundown_detail',$data,'id=? AND master_kelas_id=?',[$rid,$kid]);
    $new=mk5037Query($pdo,'SELECT * FROM rundown_detail WHERE id=?',[$rid]);if(count($new)!==1||mk5037Diff($new[0],$p,$i)!=='')throw new RuntimeException('Verifikasi rundown gagal.');
    foreach($r as $c=>$old)if(array_key_exists($c,$new[0])&&!array_key_exists($c,$data)&&$c!=='updated_at'&&$new[0][$c]!==$old)throw new RuntimeException('Kolom rundown lain berubah: '.$c);
    if($state['session']){
        $s=$state['session'];$dataS=['nama'=>$p['name'],'kontingen'=>$p['kontingen'],'nama_merah'=>$p['name'],'kontingen_merah'=>$p['kontingen'],'foto_1'=>media39($i['photos'][0]),'foto_2'=>media39($i['photos'][1]),'foto_merah_1'=>media39($i['photos'][0]),'foto_merah_2'=>media39($i['photos'][1]),'logo_kontingen'=>$logo];
        foreach(array_keys($dataS) as $c)if(!array_key_exists($c,$s))throw new RuntimeException('Skema sesi tidak cocok: '.$c);
        write39($pdo,'session_matras',$dataS,'court_id=? AND peserta_id=?',[(int)$r['court'],$rid]);
        $now=mk5037Query($pdo,'SELECT * FROM session_matras WHERE court_id=? AND peserta_id=?',[(int)$r['court'],$rid]);if(count($now)!==1||!emptySession39($now[0]))throw new RuntimeException('Verifikasi sesi gagal.');
        foreach($s as $c=>$old)if(!array_key_exists($c,$dataS)&&$c!=='updated_at'&&$now[0][$c]!==$old)throw new RuntimeException('Kolom sesi lain berubah: '.$c);
        foreach($dataS as $c=>$val)if((string)$now[0][$c]!==$val)throw new RuntimeException('Identitas sesi tidak sesuai: '.$c);
    }
    $after=mk5038State($pdo,$rid);if($after['blocks']||$after['states']!==$state['states']||$after['tv']!==$state['tv']||$after['denda']!==$state['denda'])throw new RuntimeException('Status/bukti aktivitas berubah.');
}
function supported39(array $c):bool{return stripos($c['nama_kategori'],'embu')!==false&&stripos($c['nama_kategori'],'berpasangan')!==false&&strtolower(trim($c['status_drawing']))==='sudah diundi'&&isset(mk5042Reference()[$c['nama_kategori']]);}
// Read-only audit for other Embu ordered appearances. Never compare bracket G-x
// to seed number; such slots require bracket topology and winner propagation.
function inspectOther39(PDO $pdo,array $c):array {
    if(stripos($c['nama_kategori'],'randori')!==false)return ['INVENTARIS RANDORI','Bagan PDF dapat memotong nama; jalur pemenang dan skor tidak diubah.'];
    $map=a5040load($pdo,(int)$c['id']);if(!$map)return ['BELUM TERVERIFIKASI','Snapshot tidak tersedia.'];
    mk5041PdfCheck((string)$c['nama_kategori'],$map);
    $type=stripos($c['nama_kategori'],'berpasangan')!==false?'pair':(stripos($c['nama_kategori'],'beregu')!==false?'team':'single');
    $idx=[];foreach(a5040q($pdo,'SELECT a.id,a.nama_lengkap,k.nama_kontingen FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id') as $x)$idx[a5040n($x['nama_lengkap'])][a5040n($x['nama_kontingen'])][]=(int)$x['id'];
    $counts=[];$seen=[];foreach(a5040q($pdo,'SELECT * FROM rundown_detail WHERE master_kelas_id=?',[(int)$c['id']]) as $r){$slot=a5040slot((string)$r['keterangan_partai']);if($slot===null)continue;$p=$map[$slot]??null;if(!$p||isset($seen[$slot])){$code='KONFLIK SLOT';}else{$seen[$slot]=true;$code=a5040compare($r,$p,$type,a5040expectedIds($p,$type,$idx))['code'];}$counts[$code]=($counts[$code]??0)+1;}
    foreach($map as $slot=>$p)if(!isset($seen[$slot]))$counts['SLOT HILANG']=($counts['SLOT HILANG']??0)+1;
    $text=[];foreach($counts as $code=>$n)$text[]=$code.': '.$n;
    return ['AUDIT READ ONLY',implode(' · ',$text).' · Final/bracket tidak termasuk.'];
}



function mk5042TableExists(PDO $pdo,string $t):bool{
    static $cache=[];if(!array_key_exists($t,$cache))$cache[$t]=(bool)mk5037Query($pdo,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);return $cache[$t];
}
function mk5042EmptyDenda(array $d):bool{
    foreach(['denda_manual','denda_waktu'] as $k){if(!array_key_exists($k,$d)||!is_numeric($d[$k])||(float)$d[$k]!==0.0)return false;}
    return array_key_exists('waktu_terpakai_detik',$d)&&($d['waktu_terpakai_detik']===null||(is_numeric($d['waktu_terpakai_detik'])&&(float)$d['waktu_terpakai_detik']===0.0));
}
function mk5042StorageCheck(PDO $pdo):void{
    foreach(['rundown_detail','session_matras'] as $t){
        $e=mk5037Query($pdo,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
        if(strtoupper((string)($e[0]['ENGINE']??''))!=='INNODB')throw new RuntimeException('Tabel bukan InnoDB: '.$t);
        if(mk5037Query($pdo,"SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=? AND EVENT_MANIPULATION='UPDATE'",[$t]))throw new RuntimeException('Trigger UPDATE ditemukan: '.$t);
    }
}
function mk5042Page(PDO $pdo):void{
    if(empty($_SESSION['admin_logged_in'])){http_response_code(403);exit('Login Admin MassKenshi untuk sinkronisasi.');}
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    header('Cache-Control: no-store');header('Content-Type: text/html; charset=UTF-8');
    if(empty($_SESSION['mk5042_csrf']))$_SESSION['mk5042_csrf']=bin2hex(random_bytes(32));$csrf=$_SESSION['mk5042_csrf'];session_write_close();
    $kid=max(1,(int)($_POST['kelas_id']??$_GET['kelas_id']??95));$court=max(1,(int)($_GET['court_id']??2));$rid=max(0,(int)($_GET['peserta_id']??0));
    $msgs=[];$errors=[];$plan=[];$classes=[];$summary=[];$selected=null;
    try{
        $classes=mk5037Query($pdo,'SELECT id,nama_kategori,status_drawing FROM master_kelas ORDER BY nama_kategori');
        foreach($classes as $c)if((int)$c['id']===$kid)$selected=$c;
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!hash_equals($csrf,(string)($_POST['csrf']??''))||($_POST['confirm']??'')!=='yes')throw new RuntimeException('Konfirmasi keamanan belum dicentang.');
            if(!$selected||!supported39($selected))throw new RuntimeException('Kelas bukan kelas pasangan yang dapat dikoreksi.');
            $items=$_POST['slots']??[];$fps=$_POST['fp']??[];
            if(!is_array($items)||!is_array($fps)||!$items||count($items)>50)throw new RuntimeException('Pilih slot yang dipastikan belum tampil.');
            mk5042StorageCheck($pdo);
            // Each selected row is independently rechecked in a transaction. Never undo another slot's successful correction.
            foreach(array_unique(array_map('intval',$items)) as $id){
                try{
                    $pdo->beginTransaction();mk5037Query($pdo,'SELECT id FROM master_kelas WHERE id=? FOR UPDATE',[$kid]);
                    $locked=mk5037Plan($pdo,$kid,true);$target=null;
                    foreach($locked as $v)if((int)$v['row']['id']===$id){$target=$v;break;}
                    if(!$target||!hash_equals(fingerprint39($target),(string)($fps[$id]??'')))throw new RuntimeException('Data berubah sejak halaman dibuka; periksa ulang.');
                    apply39($pdo,$target);$pdo->commit();$msgs[]='ID '.$id.' / '.$target['slot'].' → '.$target['p']['name'].' ('.$target['p']['kontingen'].')';
                }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$errors[]='ID '.$id.': '.$e->getMessage();}
            }
        }
        if($selected&&supported39($selected))$plan=mk5037Plan($pdo,$kid);
        // Other classes: only evaluate when asked, so emergency route is fast.
        if(($_GET['semua']??'')==='1')foreach($classes as $c){
            try{if(supported39($c)){$pp=mk5037Plan($pdo,(int)$c['id']);$ok=$safe=$blocked=0;foreach($pp as $v){if($v['diff']==='')$ok++;elseif($v['protected']==='')$safe++;else $blocked++;}$summary[]=[$c,'Sesuai '.$ok.' / Dapat dikoreksi '.$safe.' / Dilindungi '.$blocked];}else{[$s,$d]=inspectOther39($pdo,$c);$summary[]=[$c,$s.' — '.$d];}}
            catch(Throwable $e){$summary[]=[$c,'GAGAL DIPERIKSA: '.$e->getMessage()];}
        }
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$errors[]=$e->getMessage();}
    $return='input_penilaian.php?court_id='.$court.'&kelas_id='.$kid.($rid?'&peserta_id='.$rid:'');
    $base='input_penilaian.php?sync_drawing=1&court_id='.$court.'&kelas_id='.$kid.($rid?'&peserta_id='.$rid:'');
    ?>
    <!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sinkron Darurat V50.42</title><style>body{font:15px system-ui;background:#0b1220;color:#e2e8f0;margin:18px}main{max-width:1450px;margin:auto}a{color:#7dd3fc}table{border-collapse:collapse;width:100%}td,th{padding:9px;border:1px solid #334155;text-align:left;vertical-align:top}th{background:#1e293b}section{background:#111827;padding:14px;margin:14px 0;border-radius:9px;overflow:auto}button{background:#047857;color:white;border:0;border-radius:7px;padding:11px 16px;font-weight:bold;cursor:pointer}input[type=checkbox]{width:20px;height:20px;vertical-align:middle}.ok{color:#86efac}.err{color:#fca5a5}.warn{color:#fde68a}select{padding:8px;max-width:100%}h1{font-size:24px}</style><main>
    <h1>Sinkron Penugasan Darurat V50.42</h1><p>PDF Drawing 5 Desember 2026 + snapshot terkunci + hasil_drawing. Tidak mengubah nilai, nomor partai, Court, jam, atau status. Hanya koreksi identitas slot pasangan yang belum tampil.</p>
    <p><a href="<?=h39($return)?>">← Kembali ke Input Penilaian</a> · <a href="<?=h39($base.'&semua=1')?>">Periksa semua kelas</a></p>
    <form method="get"><input type="hidden" name="sync_drawing" value="1"><input type="hidden" name="court_id" value="<?=$court?>"><select name="kelas_id" onchange="this.form.submit()">
    <?php foreach($classes as $c):?><option value="<?=(int)$c['id']?>" <?=((int)$c['id']===$kid?'selected':'')?>><?=h39($c['nama_kategori'])?></option><?php endforeach?></select> <button>Periksa</button></form>
    <?php foreach($msgs as $m):?><p class="ok">BERHASIL: <?=h39($m)?></p><?php endforeach;foreach($errors as $m):?><p class="err">TIDAK DIUBAH: <?=h39($m)?></p><?php endforeach?>
    <?php if($plan):?><section><h2><?=h39($selected['nama_kategori'])?></h2><form method="post" action="<?=h39($base)?>"><input type="hidden" name="kelas_id" value="<?=$kid?>"><input type="hidden" name="csrf" value="<?=h39($csrf)?>"><p class="warn">Centang hanya peserta yang Panitera pastikan belum tampil dan belum dinilai di kertas maupun aplikasi. Backup database; tutup perangkat untuk kelas terkait sebelum menekan tombol. Jangan centang partai yang sudah berjalan.</p><table><tr><th>Pilih</th><th>Slot / Court / ID</th><th>Penugasan lama</th><th>Drawing resmi</th><th>Keamanan</th></tr>
    <?php foreach($plan as $v):$r=$v['row'];$id=(int)$r['id'];$ok=$v['diff']!==''&&$v['protected']==='';?><tr><td><?php if($ok):?><input type="checkbox" name="slots[]" value="<?=$id?>" <?=($id===$rid?'checked':'')?>><input type="hidden" name="fp[<?=$id?>]" value="<?=h39(fingerprint39($v))?>"><?php else:?>—<?php endif?></td><td><?=h39($v['slot'])?><br>Court <?=h39($r['court'])?> · #<?=h39($r['urutan'])?><br>ID <?=$id?></td><td><?=h39($r['atlet_merah'])?><br><?=h39($r['kontingen_merah']??'')?></td><td><strong><?=h39($v['p']['name'])?></strong><br><?=h39($v['p']['kontingen'])?></td><td><?php if(!$v['diff']):?><span class="ok">SESUAI</span><?php elseif($ok):?><span class="ok">DAPAT DIKOREKSI jika belum tampil</span><?php else:?><span class="err">DILINDUNGI: <?=h39($v['protected'])?></span><?php endif?><br><?=h39($v['diff'])?><br><?=h39(implode(' · ',$v['state']['notes']))?></td></tr><?php endforeach?></table><p><label><input type="checkbox" name="confirm" value="yes" required> Backup telah dibuat; perangkat ditutup; semua slot yang saya centang dipastikan Panitera belum tampil/dinilai.</label></p><button type="submit">SINKRONKAN SLOT TERPILIH</button></form></section><?php elseif($selected):?><p>Koreksi otomatis hanya pasangan. Untuk kelas lain, gunakan Periksa semua kelas.</p><?php endif?>
    <?php if($summary):?><section><h2>Pemeriksaan seluruh kelas</h2><table><tr><th>Kelas</th><th>Hasil</th></tr><?php foreach($summary as [$c,$s]):?><tr><td><a href="?sync_drawing=1&court_id=<?=$court?>&kelas_id=<?=(int)$c['id']?>"><?=h39($c['nama_kategori'])?></a></td><td><?=h39($s)?></td></tr><?php endforeach?></table></section><?php endif?></main></html>
    <?php exit;
}

if(($_GET['sync_drawing']??'')==='1'){mk5042Page($pdo);}


function ip5044_mkV70FinalDisplayPool($value): string {
    $v=strtoupper(trim((string)$value));
    return preg_match('/^POOL[ _-]*([A-I])$/D',$v,$m)?'POOL_'.$m[1]:'';
}
function ip5044_mkV70FinalDisplayNameKey($value): string {
    $s=trim((string)$value);$s=preg_replace('/\s+/u',' ',$s)??$s;
    return function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);
}
function ip5044_mkV70FinalDisplayIdentityMap(array $audit,array $drawing,bool $pair): array {
    $raw=(string)($audit['hasil_json']??'');$hash=(string)($audit['hasil_hash']??'');
    $payload=json_decode($raw,true);
    if(!is_array($payload)||!is_array($payload['pools']??null))throw new RuntimeException('Snapshot Drawing Pool tidak valid.');
    $canonical=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($hash===''||(!hash_equals($hash,hash('sha256',$raw))&&!hash_equals($hash,hash('sha256',(string)$canonical))))throw new RuntimeException('Hash Drawing Pool tidak cocok.');
    $slots=[];$map=[];$ids=[];
    foreach($drawing as $d){
        $pool=ip5044_mkV70FinalDisplayPool($d['babak']??'');if($pool==='')continue;
        $no=(int)($d['nomor_undian']??0);$id=(int)($d['peserta_id']??0);$key=$pool.':'.$no;
        if($no<1||$id<1||isset($slots[$key])||isset($ids[$id]))throw new RuntimeException('Slot/ID Drawing Pool tidak unik.');
        $slots[$key]=$id;$ids[$id]=true;
    }
    foreach($payload['pools'] as $poolRaw=>$items){
        $pool=ip5044_mkV70FinalDisplayPool($poolRaw);
        if($pool===''||!is_array($items))throw new RuntimeException('Pool snapshot tidak valid.');
        foreach($items as $item){
            if(!is_array($item))throw new RuntimeException('Identitas snapshot tidak valid.');
            $pid=(int)($item['id']??0);$no=(int)($item['nomor_undian']??0);$key=$pool.':'.$no;
            if($pid<1||$no<1||($slots[$key]??0)!==$pid||isset($map[$pid]))throw new RuntimeException('Snapshot dan Drawing berbeda di '.$key.'.');
            $n=trim((string)($item['nama']??''));$n2=trim((string)($item['nama_atlet_2']??''));$k=trim((string)($item['kontingen']??''));
            if($n===''||$n==='-'||$k===''||$k==='-'||preg_match('/#\s*\d+$/',$n))throw new RuntimeException('Nama/kontingen Drawing belum lengkap di '.$key.'.');
            if($pair&&($n2===''||$n2==='-'||stripos($n2,'belum lengkap')!==false||preg_match('/#\s*\d+$/',$n2)||ip5044_mkV70FinalDisplayNameKey($n)===ip5044_mkV70FinalDisplayNameKey($n2)))throw new RuntimeException('Pasangan Drawing belum lengkap di '.$key.'.');
            $map[$pid]=['nama'=>$pair?$n.' & '.$n2:$n,'kontingen'=>$k,'pool'=>$pool,'no'=>$no];
        }
    }
    if(!$map||count($map)!==count($slots))throw new RuntimeException('Jumlah slot Drawing dan snapshot tidak sesuai.');
    return $map;
}
function ip5044_mkV70FinalDisplayLoad(PDO $pdo,int $kelasId): array {
    $q=$pdo->prepare("SELECT a.hasil_json,a.hasil_hash,k.nama_kategori FROM drawing_audit_log_v2 a JOIN drawing_protocol_state s ON s.kelas_id=a.kelas_id AND s.run_id=a.run_id JOIN master_kelas k ON k.id=a.kelas_id WHERE a.kelas_id=? AND a.drawing_key='pool' AND a.round_no=3 AND UPPER(TRIM(s.status))='SAVED' AND LOWER(TRIM(k.status_drawing))='sudah diundi'");
    $q->execute([$kelasId]);$a=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
    if(count($a)!==1)throw new RuntimeException('Snapshot resmi Drawing Pool putaran 3 tidak tersedia atau tidak unik.');
    $q=$pdo->prepare('SELECT peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id=?');$q->execute([$kelasId]);
    $pair=stripos((string)$a[0]['nama_kategori'],'berpasangan')!==false;
    return ip5044_mkV70FinalDisplayIdentityMap($a[0],$q->fetchAll(PDO::FETCH_ASSOC)?:[],$pair);
}
function ip5044_fsq(PDO $pdo,string $sql,array $params=[]):array{$q=$pdo->prepare($sql);$q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC)?:[];}
function ip5044_fsh($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function ip5044_fsblank($v):bool{return in_array(trim((string)$v),['','-','—','–'],true);}
function ip5044_fsSlot($v):int{return preg_match('/^\s*FINAL\s*(?:[•·:\-]\s*)?TAMPIL\s+NO\.?\s*(\d+)\s*$/iu',(string)$v,$m)?(int)$m[1]:0;}
function ip5044_fsPlaceholder($v,int $no):bool{return (bool)preg_match('/^FINALIS\s+'.preg_quote((string)$no,'/').'\s*(?:[·•:\-]\s*)?(?:MENUNGGU HASIL POOL)?\s*$/iu',trim((string)$v));}
function ip5044_fsNameKey($v):string{return ip5044_mkV70FinalDisplayNameKey($v);}
function ip5044_fsMatches($raw,array $p):bool{
    $raw=trim((string)$raw);if(preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u',$raw,$m)&&ip5044_fsNameKey($m[2])===ip5044_fsNameKey($p['kontingen']))$raw=$m[1];
    $a=array_map('ip5044_fsNameKey',preg_split('/\s*(?:&|\bdan\b)\s*/iu',$raw,-1,PREG_SPLIT_NO_EMPTY)?:[]);
    $b=array_map('ip5044_fsNameKey',preg_split('/\s*&\s*/u',$p['nama'],-1,PREG_SPLIT_NO_EMPTY)?:[]);sort($a);sort($b);return $a===$b;
}
function ip5044_fsIds($raw):?array{
    if($raw===null||trim((string)$raw)==='')return [];$a=json_decode((string)$raw,true);if(!is_array($a))return null;
    $ids=[];foreach($a as $i){if(!is_scalar($i)||!ctype_digit((string)$i)||(int)$i<=0)return null;$ids[]=(int)$i;}
    $ids=array_values(array_unique($ids));sort($ids);return $ids;
}
// Final audit and locked state must agree with every persisted final slot and finalist.
function ip5044_fsFinalMap(array $state,array $audit,array $draw,array $finalists,array $pool):array{
    if(strtoupper((string)($state['status']??''))!=='LOCKED'||(int)($state['current_round']??0)!==3||(int)($audit['round_no']??0)!==3)throw new RuntimeException('Drawing Final belum terkunci putaran 3.');
    $raw=(string)($audit['hasil_json']??'');$hash=(string)($audit['hasil_hash']??'');$snap=json_decode($raw,true);
    if(!is_array($snap)||!$snap||$hash===''||!hash_equals($hash,hash('sha256',$raw))||!hash_equals($hash,(string)($state['final_hash']??'')))throw new RuntimeException('Hash Drawing Final tidak cocok.');
    $n=(int)$state['final_count'];if($n<1||count($snap)!==$n||count($draw)!==$n||count($finalists)!==$n)throw new RuntimeException('Jumlah finalis berbeda dari Drawing terkunci.');
    $dmap=[];$fmap=[];$out=[];$used=[];
    foreach($draw as $d){$no=(int)$d['nomor_undian'];$pid=(int)$d['peserta_id'];if($no<1||$pid<1||isset($dmap[$no]))throw new RuntimeException('Slot FINAL duplikat.');$dmap[$no]=$pid;}
    foreach($finalists as $f){$pid=(int)$f['peserta_id'];if($pid<1||isset($fmap[$pid]))throw new RuntimeException('Finalis duplikat.');$fmap[$pid]=$f;}
    foreach($snap as $x){$no=(int)($x['no_tampil']??0);$pid=(int)($x['peserta_id']??0);$p=$pool[$pid]??null;$f=$fmap[$pid]??null;
        if($no<1||$no>$n||isset($out[$no])||isset($used[$pid])||($dmap[$no]??0)!==$pid||!$p||!$f||(int)$f['selection_order']!==$no)throw new RuntimeException('Identitas/nomor tampil FINAL tidak konsisten: '.$no);
        if(ip5044_mkV70FinalDisplayPool($x['asal_pool']??'')!==$p['pool']||ip5044_mkV70FinalDisplayPool($f['pool_label']??'')!==$p['pool']||(int)($x['pool_rank']??0)!==(int)$f['pool_rank'])throw new RuntimeException('Asal kelolosan tidak cocok: '.$no);
        $out[$no]=$p+['pid'=>$pid,'rank'=>(int)$f['pool_rank'],'source_rundown_id'=>(int)$f['source_rundown_id']];$used[$pid]=true;
    }ksort($out);return $out;
}
function ip5044_fsLoad(PDO $pdo,int $kid,bool $lock):array{
    $suffix=$lock?' FOR UPDATE':'';
    $c=ip5044_fsq($pdo,'SELECT * FROM master_kelas WHERE id=?'.$suffix,[$kid]);if(count($c)!==1||stripos((string)$c[0]['nama_kategori'],'berpasangan')===false||strcasecmp(trim((string)$c[0]['jenis_lomba']),'embu')!==0)throw new RuntimeException('Patch ini khusus Embu Berpasangan Pool.');
    $st=ip5044_fsq($pdo,'SELECT * FROM embu_final_drawing_state WHERE kelas_id=?'.$suffix,[$kid]);$a=ip5044_fsq($pdo,'SELECT * FROM embu_final_drawing_audit WHERE kelas_id=? AND round_no=3'.$suffix,[$kid]);
    if(count($st)!==1||count($a)!==1)throw new RuntimeException('Drawing Final resmi belum tersedia.');
    $draw=ip5044_fsq($pdo,"SELECT * FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak))='FINAL'".$suffix,[$kid]);
    $f=ip5044_fsq($pdo,'SELECT * FROM embu_pool_finalis WHERE kelas_id=?'.$suffix,[$kid]);
    $pool=ip5044_mkV70FinalDisplayLoad($pdo,$kid);return ip5044_fsFinalMap($st[0],$a[0],$draw,$f,$pool);
}
function ip5044_fsIdentity(PDO $pdo,array $p):array{
    $names=preg_split('/\s*&\s*/u',$p['nama'],-1,PREG_SPLIT_NO_EMPTY);if(count($names)!==2)throw new RuntimeException('Nama pasangan tidak lengkap.');$ids=[];$photos=[];$logo='';
    foreach($names as $n){$q=ip5044_fsq($pdo,'SELECT a.id,a.foto_atlet,k.logo_kontingen FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?)) AND LOWER(TRIM(k.nama_kontingen))=LOWER(TRIM(?))',[$n,$p['kontingen']]);if(count($q)!==1||(int)$q[0]['id']<1)throw new RuntimeException('Master atlet tidak unik: '.$n);$ids[]=(int)$q[0]['id'];$photos[]=(string)($q[0]['foto_atlet']??'');$logo=(string)($q[0]['logo_kontingen']??'');}
    if(count(array_unique($ids))!==2)throw new RuntimeException('ID atlet duplikat.');return ['ids'=>$ids,'photos'=>$photos,'logo'=>$logo];
}


// V50.44 — FINAL Pool Embu Berpasangan: no legacy ID resolver for this stage.
function ip5044Slot(array $r): int {
    if(stripos((string)($r['nama_kategori']??''),'berpasangan')===false || strcasecmp(trim((string)($r['jenis_lomba']??'')),'embu')!==0 || stripos((string)($r['sistem_pertandingan']??''),'double')!==false) return 0;
    return ip5044_fsSlot($r['keterangan_partai']??'');
}
function ip5044Class(PDO $pdo,int $kid): array {
    static $cache=[];
    if(isset($cache[$kid])) return $cache[$kid];
    $map=ip5044_fsLoad($pdo,$kid,false);
    $rows=ip5044_fsq($pdo,'SELECT * FROM rundown_detail WHERE master_kelas_id=? ORDER BY id',[$kid]);
    $slots=[];$byId=[];
    foreach($rows as $r){$byId[(int)$r['id']]=$r;$n=ip5044_fsSlot($r['keterangan_partai']);if(!$n)continue;if(!isset($map[$n])||isset($slots[$n]))throw new RuntimeException('Slot FINAL rundown tidak unik/cocok.');$slots[$n]=(int)$r['id'];}
    if(count($slots)!==count($map))throw new RuntimeException('Jumlah slot FINAL tidak cocok.');
    foreach($map as $n=>$p){$source=$byId[$p['source_rundown_id']]??null;
        if(!$source||!preg_match('/^POOL\s+([A-I])\s*.*?Tampil\s+No\.?\s*(\d+)/iu',(string)$source['keterangan_partai'],$m)||'POOL_'.strtoupper($m[1])!==$p['pool']||(int)$m[2]!==$p['no'])throw new RuntimeException('Slot sumber penyisihan tidak cocok: FINAL '.$n);
        $raw=trim((string)$source['atlet_merah']);if(!ip5044_fsMatches($raw,$p)&&!preg_match('/^PASANGAN\s*#\s*'.preg_quote((string)$p['pid'],'/').'$/i',$raw))throw new RuntimeException('Identitas penyisihan bertentangan: FINAL '.$n);
    }
    return $cache[$kid]=['map'=>$map,'slots'=>$slots];
}
function ip5044Expected(PDO $pdo,array $r):array {
    $no=ip5044Slot($r);$c=ip5044Class($pdo,(int)$r['master_kelas_id']);
    if(!$no||($c['slots'][$no]??0)!==(int)$r['id'])throw new RuntimeException('Slot FINAL tidak terverifikasi.');
    $p=$c['map'][$no];$i=ip5044_fsIdentity($pdo,$p);$ids=$i['ids'];sort($ids);
    $same=ip5044_fsMatches($r['atlet_merah']??'',$p)&&ip5044_fsNameKey($r['kontingen_merah']??'')===ip5044_fsNameKey($p['kontingen'])&&ip5044_fsIds($r['athlete_ids_merah']??null)===$ids&&ip5044_fsIds($r['potential_athlete_ids']??null)===$ids&&ip5044_fsblank($r['atlet_putih']??'')&&ip5044_fsblank($r['kontingen_putih']??'')&&ip5044_fsIds($r['athlete_ids_putih']??null)===[];
    return ['p'=>$p,'i'=>$i,'same'=>$same];
}
function ip5044ApplyFinal(PDO $pdo,array $rows,array &$meta):void {
    foreach($rows as $r){$no=ip5044Slot($r);if(!$no)continue;$id=(int)$r['id'];
        // Final label is authoritative from reserved slot, not participant occurrence.
        // On conflict keep actual stored identity, never relabel an existing score.
        $meta[$id]=['game_label'=>'Final · Game '.$no,'nama_merah'=>(string)($r['atlet_merah']??'-'),'kontingen_merah'=>(string)($r['kontingen_merah']??''),'nama_putih'=>(string)($r['atlet_putih']??'-'),'kontingen_putih'=>(string)($r['kontingen_putih']??'')];
        try{$e=ip5044Expected($pdo,$r);$p=$e['p'];$i=$e['i'];$meta[$id]['drawing_expected']=$p['nama'].' ('.$p['kontingen'].')';
            if(!$e['same']){$meta[$id]['drawing_issue']='Identitas FINAL rundown belum sesuai. Sinkronkan slot aman dahulu.';continue;}
            // Do not hide a conflict with a currently stored Matras identity.
            foreach(ip5044_fsq($pdo,'SELECT * FROM session_matras WHERE peserta_id=?',[$id]) as $s){
                if((int)$s['court_id']!==(int)$r['court']||!ip5044_fsMatches($s['nama_merah']??'',$p)||ip5044_fsNameKey($s['kontingen_merah']??'')!==ip5044_fsNameKey($p['kontingen']))throw new RuntimeException('Identitas sesi Matras berbeda; perlu telaah manual.');
            }
            $meta[$id]['nama_merah']=$p['nama'];$meta[$id]['kontingen_merah']=$p['kontingen'];$meta[$id]['foto_merah_1']=$i['photos'][0];$meta[$id]['foto_merah_2']=$i['photos'][1];$meta[$id]['logo_merah']=$i['logo'];$meta[$id]['drawing_verified']=true;
        }catch(Throwable $ex){$meta[$id]['drawing_issue']='Verifikasi FINAL: '.$ex->getMessage();}
    }
}
function ip5044GuardFinal(PDO $pdo,int $rid,int $court,array $post,array $r):void{
    if(!ip5044Slot($r))return;
    $e=ip5044Expected($pdo,$r);$p=$e['p'];
    if((int)$r['court']!==$court||!$e['same'])throw new RuntimeException('Slot FINAL belum sesuai Drawing. Gunakan Sinkron Final.');
    foreach([['nama_merah','kontingen_merah'],['nama','kontingen']] as [$n,$k])if(!ip5044_fsMatches($post[$n]??'',$p)||ip5044_fsNameKey($post[$k]??'')!==ip5044_fsNameKey($p['kontingen']))throw new RuntimeException('Identitas FINAL browser berbeda. Refresh halaman.');
    // Existing Panggil can erase scores; never re-call an already scored final.
    foreach(['penilaian_embu_disahkan','penilaian_sementara','hasil_embu'] as $t)if(ip5044_fsq($pdo,"SELECT 1 FROM `$t` WHERE peserta_id=? LIMIT 1",[$rid]))throw new RuntimeException('FINAL memiliki riwayat nilai. Jangan panggil ulang.');
    foreach(ip5044_fsq($pdo,'SELECT * FROM session_matras WHERE peserta_id=?',[$rid]) as $s)if((int)$s['court_id']!==$court||!ip5044_fsMatches($s['nama_merah']??'',$p)||ip5044_fsNameKey($s['kontingen_merah']??'')!==ip5044_fsNameKey($p['kontingen']))throw new RuntimeException('Identitas sesi FINAL berbeda; perlu telaah manual.');
}

// 1. Tangkap parameter dari URL agar variabelnya dikenali
$kelas_id_terpilih = isset($_GET['kelas_id']) ? (int)$_GET['kelas_id'] : 0;
$peserta_id_terpilih = isset($_GET['peserta_id']) ? (int)$_GET['peserta_id'] : 0;
$kelas_id_request = $kelas_id_terpilih; // simpan pilihan kelas dari URL agar dropdown kategori benar-benar dihormati

// 2. Ambil nama kelas dari database
$nama_kelas_bersih = 'Kelas_Tidak_Diketahui';

if ($kelas_id_terpilih > 0) {
    $stmt_kelas_var = $pdo->prepare("SELECT nama_kategori FROM master_kelas WHERE id = ?");
    $stmt_kelas_var->execute([$kelas_id_terpilih]);
    $data_kelas_var = $stmt_kelas_var->fetch(PDO::FETCH_ASSOC);

    $nama_kategori_asli = $data_kelas_var ? $data_kelas_var['nama_kategori'] : 'Kelas_'.$kelas_id_terpilih;

    $nama_kelas_bersih = preg_replace('/[^A-Za-z0-9]/', '_', $nama_kategori_asli);
    $nama_kelas_bersih = preg_replace('/_+/', '_', $nama_kelas_bersih); 
}

// TANGKAP PROSES UPLOAD REKAMAN VAR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_var') {
    header('Content-Type: application/json');
    try {
        $authorizedVar = !empty($_SESSION['admin_logged_in']) || !empty($_SESSION['panitera_logged_in'])
            || !empty($_SESSION['wasit_logged_in'])
            || (!empty($_SESSION['wasit_auth']) && is_array($_SESSION['wasit_auth']) && !empty($_SESSION['wasit_auth']['is_logged_in']));
        if (!$authorizedVar) throw new Exception('Sesi tidak valid. Silakan login kembali.');

        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $video_data = (string)($_POST['video_data'] ?? '');
        if ($kelas_id <= 0 || $peserta_id <= 0 || $video_data === '') {
            throw new Exception('Data rekaman VAR tidak lengkap.');
        }

        // OPTIMASI A2: tabel var_recordings dipasang saat instalasi, bukan dibuat pada request pertandingan.
        $stmt_var = $pdo->prepare("INSERT INTO var_recordings (court_id, kelas_id, peserta_id, video_data, created_at)
                                  VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)");
        $stmt_var->execute([$court_id, $kelas_id, $peserta_id, $video_data]);

        echo json_encode(['status' => 'success', 'message' => 'Video VAR berhasil diarsipkan ke server!']);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan VAR: ' . $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 1. VALIDASI AKSES KEAMANAN
// --------------------------------------------------------------------------
$is_admin_login = !empty($_SESSION['admin_logged_in']);
$is_panitera_login = !empty($_SESSION['panitera_logged_in']);
$is_wasit_login = !empty($_SESSION['wasit_logged_in'])
    || (!empty($_SESSION['wasit_auth']) && is_array($_SESSION['wasit_auth']) && !empty($_SESSION['wasit_auth']['is_logged_in']));

if (!$is_admin_login && !$is_wasit_login && !$is_panitera_login) {
    header("Location: login_admin.php");
    exit;
}

// V50.43: token untuk POST langsung penyelesaian Embu yang sudah disahkan.
if (($is_admin_login || $is_panitera_login) && session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['mk5043_finish_csrf'])) {
    $_SESSION['mk5043_finish_csrf'] = bin2hex(random_bytes(32));
}

// OPTIMASI A2: setelah autentikasi selesai, lepaskan lock PHP session.
// Halaman ini hanya membaca \$_SESSION; tidak ada penulisan session setelah titik ini.
// Ini mencegah api_tv_snapshot.php / request AJAX lain menunggu request penilaian selesai.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

function mk139AssignmentSignature(array $rows):string {
    $v=[];foreach($rows as $r)$v[]=[(int)$r['id'],(int)$r['court'],(int)$r['hari'],(int)$r['urutan'],(string)($r['waktu_mulai_rencana']??''),(string)($r['waktu_selesai_rencana']??'')];
    return hash('sha256',serialize($v));
}
if ($_SERVER['REQUEST_METHOD']==='GET' && ($_GET['action']??'')==='mk139_assignment_revision') {
    header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
    if(!$is_admin_login&&!$is_panitera_login){http_response_code(403);exit(json_encode(['status'=>'error']));}
    $c=(int)($_GET['court_id']??0);if(!$is_admin_login)$c=(int)($_SESSION['court']??0);
    if($c<1){http_response_code(400);exit(json_encode(['status'=>'error']));}
    try{$st=$pdo->prepare('SELECT id,court,hari,urutan,waktu_mulai_rencana,waktu_selesai_rencana FROM rundown_detail WHERE court=? ORDER BY hari,urutan,id');$st->execute([$c]);echo json_encode(['status'=>'success','revision'=>mk139AssignmentSignature($st->fetchAll(PDO::FETCH_ASSOC))]);}
    catch(Throwable $e){http_response_code(503);echo json_encode(['status'=>'error']);}exit;
}
$system_errors = [];

// ============================================================================
// V50.32 FAST OPEN — CACHE METADATA DATABASE PER REQUEST
// ============================================================================
function ipV5032TableHasColumn(PDO $pdo, string $table, string $column): bool {
    static $cache = [];

    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
        return false;
    }

    $key = strtolower($table . '.' . $column);
    if (array_key_exists($key, $cache)) return (bool)$cache[$key];

    try {
        $st = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
        $cache[$key] = (bool)($st && $st->fetch(PDO::FETCH_ASSOC));
    } catch (Throwable $e) {
        $cache[$key] = false;
    }

    return (bool)$cache[$key];
}


function ipV38EmbuJudgeCount(PDO $pdo, int $kelasId = 0): int {
    // Sumber utama baru: satu setting event untuk seluruh Embu.
    try {
        $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='jumlah_juri_embu' ORDER BY id DESC LIMIT 1");
        $st->execute();
        $v = (int)($st->fetchColumn() ?: 0);
        if (in_array($v,[3,5],true)) return $v;
    } catch (Throwable $e) {}

    // Fallback kompatibilitas data lama per kelas.
    if ($kelasId > 0) {
        try {
            $col = ipV5032TableHasColumn($pdo, 'master_kelas', 'jumlah_wasit');
            if ($col) {
                $st = $pdo->prepare("SELECT jumlah_wasit FROM master_kelas WHERE id=? LIMIT 1");
                $st->execute([$kelasId]);
                $v = (int)($st->fetchColumn() ?: 0);
                if (in_array($v,[3,5],true)) return $v;
            }
        } catch (Throwable $e) {}
    }
    return 5;
}


/**
 * V42 — PROMOSI PANEL WASIT "BERIKUTNYA" MENJADI AKTIF.
 *
 * Panel Wasit menyimpan pergantian yang dijadwalkan pada pending_wasit_id dan
 * pending_after_peserta_id. Input Penilaian sebelumnya hanya membaca wasit_id,
 * sehingga nama yang sudah dipilih Koordinator bisa belum muncul di meja Panitera.
 *
 * Promosi hanya terjadi bila partai acuan sudah DONE/SKIPPED.
 */
function ipV42PromoteFinishedPendingJudges(PDO $pdo, int $courtId): int {
    if ($courtId <= 0) return 0;

    try {
        $st = $pdo->prepare("
            UPDATE wasit_panel_assignment a
            INNER JOIN panitera_assignment_state ps
                ON ps.court_id = a.court_id
               AND ps.rundown_id = a.pending_after_peserta_id
            SET a.wasit_id = a.pending_wasit_id,
                a.assignment_version = a.assignment_version + 1,
                a.assigned_at = NOW(),
                a.assigned_by = COALESCE(a.pending_requested_by,a.assigned_by,'AUTO_NEXT_INPUT'),
                a.pending_wasit_id = NULL,
                a.pending_after_peserta_id = NULL,
                a.pending_requested_at = NULL,
                a.pending_requested_by = NULL
            WHERE a.court_id = ?
              AND a.pending_wasit_id IS NOT NULL
              AND ps.status IN ('done','skipped')
        ");
        $st->execute([$courtId]);
        return (int)$st->rowCount();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Baca snapshot panel aktif untuk Panitera.
 * Selalu mengembalikan slot 1..jumlahJuri agar modal tidak pernah "kosong".
 */
function ipV42ReadActiveJudgePanel(PDO $pdo, int $courtId, int $jumlahJuri): array {
    $jumlahJuri = in_array($jumlahJuri,[3,5],true) ? $jumlahJuri : 5;
    $byPos = [];

    try {
        $st = $pdo->prepare("
            SELECT
                a.posisi_juri,
                a.wasit_id,
                a.pending_wasit_id,
                w.nama AS nama_wasit,
                p.nama AS pending_nama
            FROM wasit_panel_assignment a
            LEFT JOIN daftar_wasit w ON w.id = a.wasit_id
            LEFT JOIN daftar_wasit p ON p.id = a.pending_wasit_id
            WHERE a.court_id = ?
            ORDER BY a.posisi_juri ASC
        ");
        $st->execute([$courtId]);

        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $pos = (int)($r['posisi_juri'] ?? 0);
            if ($pos < 1 || $pos > 5) continue;

            $activeId = (int)($r['wasit_id'] ?? 0);
            $activeName = trim((string)($r['nama_wasit'] ?? ''));
            $pendingId = (int)($r['pending_wasit_id'] ?? 0);
            $pendingName = trim((string)($r['pending_nama'] ?? ''));

            $byPos[$pos] = [
                'posisi'=>$pos,
                'wasit_id'=>$activeId,
                'nama'=>$activeName,
                'pending_wasit_id'=>$pendingId,
                'pending_nama'=>$pendingName,
                'source'=>$activeId > 0 ? 'active' : ($pendingId > 0 ? 'pending' : 'empty'),
            ];
        }
    } catch (Throwable $e) {}

    $panel = [];
    $lengkap = true;

    for ($i=1; $i<=$jumlahJuri; $i++) {
        $row = $byPos[$i] ?? [
            'posisi'=>$i,
            'wasit_id'=>0,
            'nama'=>'',
            'pending_wasit_id'=>0,
            'pending_nama'=>'',
            'source'=>'empty',
        ];

        if ((int)$row['wasit_id'] <= 0 || trim((string)$row['nama']) === '') {
            $lengkap = false;
        }

        $panel[] = $row;
    }

    return [
        'panel'=>$panel,
        'lengkap'=>$lengkap,
    ];
}



// ============================================================================
// V48 — BONGKAR NILAI DIRECT POST
// ----------------------------------------------------------------------------
// Jalur ini sengaja tidak bergantung pada fetch/Swal. Tombol kartu melakukan
// POST form biasa, server menghapus row authoritative, verifikasi delete,
// lalu redirect kembali ke partai yang sama.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'unlock_embu_judge_score_page') {
    try {
        if (!$is_admin_login && !$is_panitera_login) {
            throw new RuntimeException('Hanya Admin/Panitera yang boleh membongkar nilai Juri.');
        }

        $courtV48   = max(1, (int)($_POST['court_id'] ?? 0));
        $kelasV48   = max(0, (int)($_POST['kelas_id'] ?? 0));
        $pesertaV48 = max(0, (int)($_POST['peserta_id'] ?? 0));
        $posV48     = max(0, (int)($_POST['posisi_juri'] ?? 0));
        $sudutV48   = strtolower(trim((string)($_POST['sudut'] ?? 'merah')));

        if ($sudutV48 === 'aka') $sudutV48 = 'merah';
        if ($sudutV48 === 'shiro') $sudutV48 = 'putih';
        if (!in_array($sudutV48,['merah','putih'],true)) $sudutV48 = 'merah';

        if ($kelasV48 <= 0 || $pesertaV48 <= 0 || $posV48 <= 0) {
            throw new RuntimeException('Konteks Bongkar Nilai tidak lengkap.');
        }

        $jumlahJuriV48 = ipV38EmbuJudgeCount($pdo,$kelasV48);
        if ($posV48 > $jumlahJuriV48) {
            throw new RuntimeException('Juri '.$posV48.' tidak aktif pada konfigurasi '.$jumlahJuriV48.' Juri.');
        }

        $namaKategoriV48 = '';
        $jenisLombaV48 = '';
        try {
            $stKelasV48 = $pdo->prepare("SELECT nama_kategori,jenis_lomba FROM master_kelas WHERE id=? LIMIT 1");
            $stKelasV48->execute([$kelasV48]);
            $krV48 = $stKelasV48->fetch(PDO::FETCH_ASSOC) ?: [];
            $namaKategoriV48 = trim((string)($krV48['nama_kategori'] ?? ''));
            $jenisLombaV48 = strtolower(trim((string)($krV48['jenis_lomba'] ?? '')));
        } catch (Throwable $e) {}

        if ($jenisLombaV48 === 'randori' || stripos($namaKategoriV48,'randori') !== false) {
            throw new RuntimeException('Bongkar nilai per Juri ini khusus Embu.');
        }

        $isTandokuV48 = stripos($namaKategoriV48,'tandoku') !== false;

        // Nilai final tidak boleh dibuka diam-diam.
        if ($isTandokuV48) {
            $stFinalV48 = $pdo->prepare("
                SELECT 1 FROM penilaian_embu_disahkan
                WHERE court_id=? AND peserta_id=?
                LIMIT 1
            ");
            $stFinalV48->execute([$courtV48,$pesertaV48]);
        } else {
            $stFinalV48 = $pdo->prepare("
                SELECT 1 FROM penilaian_embu_disahkan
                WHERE court_id=? AND peserta_id=? AND sudut=?
                LIMIT 1
            ");
            $stFinalV48->execute([$courtV48,$pesertaV48,$sudutV48]);
        }
        if ($stFinalV48->fetchColumn()) {
            throw new RuntimeException('Nilai sudah DISAHKAN. Bongkar hanya boleh sebelum SAHKAN NILAI.');
        }

        $pdo->beginTransaction();

        if ($isTandokuV48) {
            // TANDOKU = satu peserta/satu penampilan.
            // Hapus semua label sudut legacy untuk Juri target.
            $stDeleteV48 = $pdo->prepare("
                DELETE FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=? AND posisi_juri=?
            ");
            $stDeleteV48->execute([$courtV48,$pesertaV48,$posV48]);

            $stVerifyV48 = $pdo->prepare("
                SELECT COUNT(*) FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=? AND posisi_juri=?
            ");
            $stVerifyV48->execute([$courtV48,$pesertaV48,$posV48]);
        } else {
            $stDeleteV48 = $pdo->prepare("
                DELETE FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=? AND posisi_juri=? AND sudut=?
            ");
            $stDeleteV48->execute([$courtV48,$pesertaV48,$posV48,$sudutV48]);

            $stVerifyV48 = $pdo->prepare("
                SELECT COUNT(*) FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=? AND posisi_juri=? AND sudut=?
            ");
            $stVerifyV48->execute([$courtV48,$pesertaV48,$posV48,$sudutV48]);
        }

        if ((int)$stVerifyV48->fetchColumn() !== 0) {
            throw new RuntimeException('Nilai Juri masih ada di database setelah proses bongkar.');
        }

        // Best effort: bersihkan Juri target dari snapshot hasil_embu.
        // Live Input Penilaian tetap authoritative dari penilaian_sementara.
        try {
            $stRemainV48 = $pdo->prepare("
                SELECT posisi_juri,nilai_komposisi,nilai_teknik,sudut
                FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=?
                ORDER BY posisi_juri ASC
            ");
            $stRemainV48->execute([$courtV48,$pesertaV48]);
            $remainingV48 = $stRemainV48->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $bySudutV48 = ['merah'=>[],'putih'=>[]];
            foreach ($remainingV48 as $rrV48) {
                $sv48 = strtolower(trim((string)($rrV48['sudut'] ?? 'merah')));
                if (!isset($bySudutV48[$sv48])) continue;
                $k48 = (float)($rrV48['nilai_komposisi'] ?? 0);
                $t48 = (float)($rrV48['nilai_teknik'] ?? 0);
                if ($k48 <= 0 && $t48 <= 0) continue;
                $bySudutV48[$sv48][] = [
                    'juri'=>(int)($rrV48['posisi_juri'] ?? 0),
                    'posisi'=>(int)($rrV48['posisi_juri'] ?? 0),
                    'komposisi'=>$k48,
                    'teknik'=>$t48,
                    'subtotal'=>$k48,
                    'dianulir'=>false,
                ];
            }

            $stHasilV48 = $pdo->prepare("
                SELECT id FROM hasil_embu
                WHERE peserta_id=? AND kelas_id=?
                ORDER BY id DESC LIMIT 1
            ");
            $stHasilV48->execute([$pesertaV48,$kelasV48]);
            $hasilIdV48 = (int)($stHasilV48->fetchColumn() ?: 0);

            if ($hasilIdV48 > 0) {
                $merahJsonV48 = json_encode($bySudutV48['merah'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: '[]';
                $putihJsonV48 = json_encode($bySudutV48['putih'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: '[]';

                $upHasilV48 = $pdo->prepare("
                    UPDATE hasil_embu
                    SET detail_juri=?,
                        detail_juri_merah=?,
                        detail_juri_putih=?
                    WHERE id=?
                ");
                $upHasilV48->execute([$merahJsonV48,$merahJsonV48,$putihJsonV48,$hasilIdV48]);
            }
        } catch (Throwable $eSnapshotV48) {}

        $pdo->commit();

        $redirectV48 = 'input_penilaian.php?court_id='.rawurlencode((string)$courtV48)
            .'&kelas_id='.rawurlencode((string)$kelasV48)
            .'&peserta_id='.rawurlencode((string)$pesertaV48)
            .'&bongkar=success&juri='.rawurlencode((string)$posV48);

        header('Location: '.$redirectV48, true, 303);
        exit;

    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $e2) {}
        }

        $courtErrV48 = max(1,(int)($_POST['court_id'] ?? 1));
        $kelasErrV48 = max(0,(int)($_POST['kelas_id'] ?? 0));
        $pesertaErrV48 = max(0,(int)($_POST['peserta_id'] ?? 0));
        $posErrV48 = max(0,(int)($_POST['posisi_juri'] ?? 0));

        $redirectErrV48 = 'input_penilaian.php?court_id='.rawurlencode((string)$courtErrV48)
            .'&kelas_id='.rawurlencode((string)$kelasErrV48)
            .'&peserta_id='.rawurlencode((string)$pesertaErrV48)
            .'&bongkar=error&juri='.rawurlencode((string)$posErrV48)
            .'&msg='.rawurlencode($e->getMessage());

        header('Location: '.$redirectErrV48, true, 303);
        exit;
    }
}

// ============================================================================
// V39 — BONGKAR NILAI SATU JURI EMBU
// ----------------------------------------------------------------------------
// Hanya Admin/Panitera yang boleh membuka nilai. Nilai final yang sudah SAH
// tidak boleh dibongkar melalui fitur ini; gunakan mekanisme koreksi final terpisah.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'unlock_embu_judge_score') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    try {
        if (!$is_admin_login && !$is_panitera_login) {
            http_response_code(403);
            throw new RuntimeException('Hanya Admin/Panitera yang boleh membongkar nilai Juri.');
        }

        $courtIdV46   = max(1, (int)($_POST['court_id'] ?? 0));
        $pesertaIdV46 = max(0, (int)($_POST['peserta_id'] ?? 0));
        $kelasIdV46   = max(0, (int)($_POST['kelas_id'] ?? 0));
        $posisiV46    = max(0, (int)($_POST['posisi_juri'] ?? 0));
        $requestedSudutV46 = strtolower(trim((string)($_POST['sudut'] ?? 'merah')));

        if ($requestedSudutV46 === 'aka') $requestedSudutV46 = 'merah';
        if ($requestedSudutV46 === 'shiro') $requestedSudutV46 = 'putih';
        if (!in_array($requestedSudutV46, ['merah','putih'], true)) {
            $requestedSudutV46 = 'merah';
        }

        if ($pesertaIdV46 <= 0 || $posisiV46 <= 0) {
            throw new RuntimeException('Konteks Bongkar Nilai tidak lengkap.');
        }

        $jumlahJuriV46 = ipV38EmbuJudgeCount($pdo, $kelasIdV46);
        if ($posisiV46 > $jumlahJuriV46) {
            throw new RuntimeException(
                'Juri '.$posisiV46.' tidak aktif pada konfigurasi '.$jumlahJuriV46.' Juri Embu.'
            );
        }

        // Validasi kelas hanya untuk memastikan target bukan Randori.
        // Tidak lagi memaksa rd.court/master_kelas_id harus identik karena itu dapat
        // menolak nilai live yang valid pada data rundown lama.
        if ($kelasIdV46 > 0) {
            try {
                $stJenisV46 = $pdo->prepare("
                    SELECT nama_kategori,jenis_lomba
                    FROM master_kelas
                    WHERE id=?
                    LIMIT 1
                ");
                $stJenisV46->execute([$kelasIdV46]);
                $jenisRowV46 = $stJenisV46->fetch(PDO::FETCH_ASSOC) ?: [];
                $jenisV46 = strtolower(trim((string)($jenisRowV46['jenis_lomba'] ?? '')));
                $katV46 = strtolower(trim((string)($jenisRowV46['nama_kategori'] ?? '')));
                if ($jenisV46 === 'randori' || strpos($katV46,'randori') !== false) {
                    throw new RuntimeException('Bongkar nilai per Juri ini khusus kelas Embu.');
                }
            } catch (RuntimeException $e) {
                throw $e;
            } catch (Throwable $e) {
                // Bila master kelas sementara tidak terbaca, row live tetap menjadi sumber utama.
            }
        }

        $pdo->beginTransaction();

        // V46: cari row yang BENAR-BENAR tersimpan.
        // Prioritaskan sudut yang diminta UI, tetapi untuk Tandoku/satu sisi
        // tetap temukan row Juri walaupun Dashboard menyimpannya pada label sudut lain.
        $stFindV46 = $pdo->prepare("
            SELECT id,sudut,nilai_komposisi,nilai_teknik
            FROM penilaian_sementara
            WHERE court_id=?
              AND peserta_id=?
              AND posisi_juri=?
            ORDER BY CASE WHEN sudut=? THEN 0 ELSE 1 END, id DESC
            LIMIT 1
            FOR UPDATE
        ");
        $stFindV46->execute([
            $courtIdV46,
            $pesertaIdV46,
            $posisiV46,
            $requestedSudutV46
        ]);
        $rowV46 = $stFindV46->fetch(PDO::FETCH_ASSOC) ?: null;

        if (!$rowV46) {
            throw new RuntimeException(
                'Nilai Juri '.$posisiV46.' tidak ditemukan pada nilai live partai ini. Refresh halaman lalu coba lagi.'
            );
        }

        $rowIdV46 = (int)($rowV46['id'] ?? 0);
        $actualSudutV46 = strtolower(trim((string)($rowV46['sudut'] ?? $requestedSudutV46)));
        if (!in_array($actualSudutV46,['merah','putih'],true)) {
            $actualSudutV46 = $requestedSudutV46;
        }

        // Nilai yang sudah final tetap tidak boleh dibuka dari fitur ini.
        $stFinalV46 = $pdo->prepare("
            SELECT 1
            FROM penilaian_embu_disahkan
            WHERE court_id=? AND peserta_id=? AND sudut=?
            LIMIT 1
        ");
        $stFinalV46->execute([$courtIdV46,$pesertaIdV46,$actualSudutV46]);
        if ($stFinalV46->fetchColumn()) {
            throw new RuntimeException(
                'Nilai sudut ini sudah DISAHKAN. Bongkar per-Juri hanya dapat dilakukan sebelum SAHKAN NILAI.'
            );
        }

        // Hapus berdasarkan PRIMARY KEY row yang sudah dikunci FOR UPDATE.
        $stDeleteV46 = $pdo->prepare("DELETE FROM penilaian_sementara WHERE id=?");
        $stDeleteV46->execute([$rowIdV46]);

        if ($stDeleteV46->rowCount() !== 1) {
            throw new RuntimeException('Database tidak menghapus nilai Juri '.$posisiV46.'.');
        }

        // Verifikasi fisik: success hanya boleh dikirim bila row benar-benar sudah hilang.
        $stVerifyDeleteV46 = $pdo->prepare("
            SELECT COUNT(*)
            FROM penilaian_sementara
            WHERE id=?
        ");
        $stVerifyDeleteV46->execute([$rowIdV46]);
        if ((int)$stVerifyDeleteV46->fetchColumn() !== 0) {
            throw new RuntimeException('Bongkar belum terverifikasi. Nilai Juri masih ada di database.');
        }

        // Bersihkan snapshot hasil_embu secara best-effort.
        // Sumber live utama tetap penilaian_sementara.
        try {
            $stRemainV46 = $pdo->prepare("
                SELECT posisi_juri,nilai_komposisi,nilai_teknik
                FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=? AND sudut=?
                ORDER BY posisi_juri ASC
            ");
            $stRemainV46->execute([$courtIdV46,$pesertaIdV46,$actualSudutV46]);

            $detailV46 = [];
            $scoresV46 = [];
            foreach ($stRemainV46->fetchAll(PDO::FETCH_ASSOC) as $rrV46) {
                $pV46 = (int)($rrV46['posisi_juri'] ?? 0);
                $kV46 = (float)($rrV46['nilai_komposisi'] ?? 0);
                $tV46 = (float)($rrV46['nilai_teknik'] ?? 0);
                if ($pV46 <= 0 || ($kV46 <= 0 && $tV46 <= 0)) continue;

                $detailV46[] = [
                    'juri'=>$pV46,
                    'posisi'=>$pV46,
                    'komposisi'=>$kV46,
                    'teknik'=>$tV46,
                    'subtotal'=>$kV46,
                    'dianulir'=>false
                ];
                $scoresV46[] = ['idx'=>count($detailV46)-1,'k'=>$kV46];
            }

            $nilaiMurniV46 = 0.0;
            if (count($scoresV46) === 5) {
                usort($scoresV46, static function($a,$b){
                    if ((float)$a['k'] === (float)$b['k']) return (int)$a['idx'] <=> (int)$b['idx'];
                    return ((float)$a['k'] < (float)$b['k']) ? -1 : 1;
                });
                if (isset($detailV46[$scoresV46[0]['idx']])) $detailV46[$scoresV46[0]['idx']]['dianulir']=true;
                if (isset($detailV46[$scoresV46[4]['idx']])) $detailV46[$scoresV46[4]['idx']]['dianulir']=true;
                for ($iV46=1;$iV46<=3;$iV46++) $nilaiMurniV46 += (float)$scoresV46[$iV46]['k'];
            } else {
                foreach ($scoresV46 as $svV46) $nilaiMurniV46 += (float)$svV46['k'];
            }

            if ($kelasIdV46 > 0) {
                $stHasilV46 = $pdo->prepare("
                    SELECT id FROM hasil_embu
                    WHERE peserta_id=? AND kelas_id=?
                    ORDER BY id DESC LIMIT 1
                ");
                $stHasilV46->execute([$pesertaIdV46,$kelasIdV46]);
                $hasilIdV46 = (int)($stHasilV46->fetchColumn() ?: 0);

                if ($hasilIdV46 > 0) {
                    $detailJsonV46 = json_encode($detailV46,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                    if ($detailJsonV46 === false) $detailJsonV46='[]';

                    if ($actualSudutV46 === 'putih') {
                        $stUpV46 = $pdo->prepare("
                            UPDATE hasil_embu
                            SET total_nilai_putih=?, detail_juri_putih=?
                            WHERE id=?
                        ");
                        $stUpV46->execute([$nilaiMurniV46,$detailJsonV46,$hasilIdV46]);
                    } else {
                        $stUpV46 = $pdo->prepare("
                            UPDATE hasil_embu
                            SET total_nilai_merah=?, detail_juri_merah=?, detail_juri=?
                            WHERE id=?
                        ");
                        $stUpV46->execute([$nilaiMurniV46,$detailJsonV46,$detailJsonV46,$hasilIdV46]);
                    }
                }
            }
        } catch (Throwable $eSnapshotV46) {
            // Snapshot tidak boleh menggagalkan delete authoritative.
        }

        $pdo->commit();

        echo json_encode([
            'status'=>'success',
            'verified_deleted'=>true,
            'message'=>'Nilai Juri '.$posisiV46.' berhasil dibongkar. Perangkat Juri dapat menilai ulang.',
            'row_id'=>$rowIdV46,
            'posisi_juri'=>$posisiV46,
            'requested_sudut'=>$requestedSudutV46,
            'actual_sudut'=>$actualSudutV46,
            'old_k'=>(float)($rowV46['nilai_komposisi'] ?? 0),
            'old_t'=>(float)($rowV46['nilai_teknik'] ?? 0),
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $rollbackV46) {}
        }
        if (http_response_code() < 400) http_response_code(400);
        echo json_encode([
            'status'=>'error',
            'verified_deleted'=>false,
            'message'=>$e->getMessage()
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// ============================================================================
// AUDIT JURI V2 - SNAPSHOT IDENTITAS PANEL SAAT SAHKAN NILAI
// ---------------------------------------------------------------------------
// Snapshot hanya dilakukan pada momen SAHKAN, bukan pada live scoring.
// Jika tabel audit_juri_snapshot belum diinstal, proses SAHKAN tetap berjalan
// normal karena seluruh proses snapshot dibungkus try/catch.
// ============================================================================
function captureAuditJudgeSnapshot(PDO $pdo, int $courtId, int $pesertaId, int $kelasId, string $sudut): void {
    if ($courtId <= 0 || $pesertaId <= 0 || !in_array($sudut, ['merah','putih'], true)) return;

    try {
        $courtKode = 'COURT-' . $courtId;
        for ($pos = 1; $pos <= 5; $pos++) {
            $row = null;
            $wasitId = null;
            $source = 'sahkan_snapshot';
            $likePos = 'JURI ' . $pos . '%';

            // PANEL WASIT V1: sumber utama identitas adalah slot aktif Court saat SAHKAN.
            // Dengan demikian pergantian Juri tidak bergantung pada "login terakhir".
            try {
                $stPanel = $pdo->prepare("SELECT a.wasit_id, w.nama AS nama_wasit, a.assigned_at AS waktu_login
                                          FROM wasit_panel_assignment a
                                          INNER JOIN daftar_wasit w ON w.id=a.wasit_id
                                          WHERE a.court_id=? AND a.posisi_juri=? AND a.wasit_id IS NOT NULL
                                          LIMIT 1");
                $stPanel->execute([$courtId, $pos]);
                $pr = $stPanel->fetch(PDO::FETCH_ASSOC);
                if ($pr && trim((string)($pr['nama_wasit'] ?? '')) !== '') {
                    $wasitId = (int)($pr['wasit_id'] ?? 0) ?: null;
                    $row = [
                        'nama_wasit' => trim((string)$pr['nama_wasit']),
                        'session_token' => null,
                        'waktu_login' => $pr['waktu_login'] ?? null,
                    ];
                    $source = 'panel_assignment';
                    // Token login hanya metadata; cari sesi terbaru milik orang yang sama bila tersedia.
                    try {
                        $stTok = $pdo->prepare("SELECT session_token, COALESCE(login_at,created_at) AS waktu_login
                                               FROM wasit_sessions_log
                                               WHERE court_kode=? AND LOWER(TRIM(nama_wasit))=LOWER(TRIM(?))
                                               ORDER BY COALESCE(login_at,created_at) DESC,id DESC LIMIT 1");
                        $stTok->execute([$courtKode, $row['nama_wasit']]);
                        if ($tok=$stTok->fetch(PDO::FETCH_ASSOC)) {
                            $row['session_token'] = $tok['session_token'] ?? null;
                            if (empty($row['waktu_login'])) $row['waktu_login'] = $tok['waktu_login'] ?? null;
                        }
                    } catch (Throwable $e) {}
                }
            } catch (Throwable $e) {
                // Instalasi lama tanpa Panel Wasit tetap memakai log login.
            }

            // Fallback kompatibilitas: log login berdasarkan Court + posisi.
            if (!$row) {
                try {
                    $st = $pdo->prepare("SELECT nama_wasit, session_token, COALESCE(login_at, created_at) AS waktu_login
                                         FROM wasit_sessions_log
                                         WHERE court_kode = ?
                                           AND (posisi_juri = ? OR posisi_wasit LIKE ?)
                                           AND COALESCE(login_at, created_at) <= NOW()
                                         ORDER BY COALESCE(login_at, created_at) DESC, id DESC
                                         LIMIT 1");
                    $st->execute([$courtKode, $pos, $likePos]);
                    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                } catch (Throwable $e) {
                    try {
                        $st = $pdo->prepare("SELECT nama_wasit, NULL AS session_token, created_at AS waktu_login
                                             FROM wasit_sessions_log
                                             WHERE court_kode = ? AND posisi_wasit LIKE ?
                                             ORDER BY id DESC LIMIT 1");
                        $st->execute([$courtKode, $likePos]);
                        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                    } catch (Throwable $e2) {}
                }
            }

            if (!$row || trim((string)($row['nama_wasit'] ?? '')) === '') continue;

            if (!$wasitId) {
                try {
                    $stW = $pdo->prepare("SELECT id FROM daftar_wasit WHERE LOWER(TRIM(nama)) = LOWER(TRIM(?)) LIMIT 1");
                    $stW->execute([(string)$row['nama_wasit']]);
                    $tmpId = $stW->fetchColumn();
                    if ($tmpId !== false) $wasitId = (int)$tmpId;
                } catch (Throwable $e) {}
            }

            $stSave = $pdo->prepare("INSERT INTO audit_juri_snapshot
                (court_id, peserta_id, kelas_id, sudut, posisi_juri, wasit_id, nama_wasit, session_token, login_at, source, captured_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    kelas_id = VALUES(kelas_id),
                    wasit_id = VALUES(wasit_id),
                    nama_wasit = VALUES(nama_wasit),
                    session_token = VALUES(session_token),
                    login_at = VALUES(login_at),
                    source = VALUES(source),
                    captured_at = VALUES(captured_at)");
            $stSave->execute([
                $courtId, $pesertaId, $kelasId, $sudut, $pos, $wasitId,
                trim((string)$row['nama_wasit']),
                $row['session_token'] ?? null,
                $row['waktu_login'] ?? null,
                $source,
            ]);
        }
    } catch (Throwable $e) {
        // Snapshot audit tidak boleh pernah menggagalkan SAHKAN NILAI.
    }
}

// ============================================================================
// DOUBLE ELIMINATION CROSS - SATU SUMBER KEBENARAN UNTUK RUNDOWN
// ============================================================================
// Jangan lagi memaksa manajemen_jadwal.php melakukan regenerate hanya karena
// halaman penilaian dibuka. Regenerate generik dapat menimpa jalur G-5 s.d G-15
// yang sudah mengikuti Double Elimination Cross.
//
// Fungsi di bawah menghitung peserta turunan langsung dari:
//   1) peserta G-1 s.d G-4 yang sudah ada di rundown,
//   2) skor final pada log_skor_bagan,
//   3) aturan BYE,
// lalu memperbarui G-5 s.d G-15 secara deterministik.
function deCrossExtractGameId(string $text): int {
    if (preg_match('/\\bG-?\\s*(\\d+)\\b/i', $text, $m)) return (int)$m[1];
    return 0;
}

function deCrossIsPlaceholder($name): bool {
    $name = trim((string)$name);
    return (bool)preg_match('/^(?:Pemenang|Kalah)\\s+G-?\\s*\\d+$/i', $name);
}

function deCrossIsBye($name): bool {
    $name = trim((string)$name);
    if ($name === '' || $name === '-') return true;
    return stripos($name, 'BYE') !== false;
}

// ============================================================================
// C1 - GAME DEPENDENCY LOCK
// Mencegah game turunan dimainkan sebelum sumbernya benar-benar menghasilkan
// pemenang/kalah. BYE dianggap selesai otomatis dan tidak perlu dimainkan.
// ============================================================================
function gameGateCrossDependencies(): array {
    return [
        5 => [1, 3],
        6 => [2, 4],
        7 => [1, 2],
        8 => [3, 4],
        9 => [7, 5],
        10 => [6, 8],
        11 => [7, 8],
        12 => [9, 10],
        13 => [12, 11],
        14 => [11, 13],
        15 => [14],
    ];
}

function gameGatePlaceholderRefs(string $value): array {
    $refs = [];
    if (preg_match_all('/(?:Pemenang|Kalah)\\s+G-?\\s*(\\d+)/i', $value, $m)) {
        foreach ($m[1] as $n) $refs[] = (int)$n;
    }
    return array_values(array_unique(array_filter($refs, fn($n) => $n > 0)));
}

function gameGatePairResolved(array $pair, ?array $score): bool {
    $r = trim((string)($pair['r'] ?? ''));
    $b = trim((string)($pair['b'] ?? ''));
    if ($r === '' || $b === '' || deCrossIsPlaceholder($r) || deCrossIsPlaceholder($b)) return false;

    $rBye = deCrossIsBye($r);
    $bBye = deCrossIsBye($b);
    if ($rBye xor $bBye) return true;     // BYE = lolos otomatis
    if ($rBye && $bBye) return false;

    if (!$score || $score['r'] === null || $score['b'] === null) return false;
    return (float)$score['r'] !== (float)$score['b']; // hasil harus punya pemenang
}

function gameGateEvaluateRow(array $row, array $pairMap, array $scoreMap, bool $isDouble): array {
    $g = deCrossExtractGameId((string)($row['keterangan_partai'] ?? ''));
    $label = $g > 0 ? ('G-' . $g) : ('Partai #' . (int)($row['urutan'] ?? 0));
    $base = [
        'ready' => true,
        'game_id' => $g,
        'label' => $label,
        'waiting_games' => [],
        'reason' => '',
        'auto' => false,
        'not_required' => false,
    ];
    if ($g <= 0) return $base;

    $r = trim((string)($row['atlet_merah'] ?? ''));
    $b = trim((string)($row['atlet_putih'] ?? ''));

    if ($isDouble) {
        $depsMap = gameGateCrossDependencies();
        $waiting = [];
        foreach (($depsMap[$g] ?? []) as $dep) {
            if (!gameGatePairResolved($pairMap[$dep] ?? [], $scoreMap[$dep] ?? null)) $waiting[] = $dep;
        }
        if ($waiting) {
            $games = implode(', ', array_map(fn($n) => 'G-' . $n, $waiting));
            return array_merge($base, [
                'ready' => false,
                'waiting_games' => $waiting,
                'reason' => $label . ' belum dapat dimainkan. Selesaikan ' . $games . ' terlebih dahulu.'
            ]);
        }

        // Reset final G-15 hanya dimainkan jika sisi Loser Bracket (PUTIH) menang G-14.
        if ($g === 15) {
            $g14Score = $scoreMap[14] ?? null;
            if (!$g14Score || $g14Score['r'] === null || $g14Score['b'] === null || (float)$g14Score['r'] === (float)$g14Score['b']) {
                return array_merge($base, [
                    'ready' => false,
                    'waiting_games' => [14],
                    'reason' => 'G-15 belum dapat dimainkan. Selesaikan G-14 terlebih dahulu.'
                ]);
            }
            if ((float)$g14Score['r'] > (float)$g14Score['b']) {
                return array_merge($base, [
                    'ready' => false,
                    'not_required' => true,
                    'reason' => 'G-15 tidak perlu dimainkan karena juara Winner Bracket memenangkan G-14. Final selesai di G-14.'
                ]);
            }
        }
    }

    $placeholderRefs = array_values(array_unique(array_merge(
        gameGatePlaceholderRefs($r),
        gameGatePlaceholderRefs($b)
    )));
    if ($placeholderRefs) {
        $games = implode(', ', array_map(fn($n) => 'G-' . $n, $placeholderRefs));
        return array_merge($base, [
            'ready' => false,
            'waiting_games' => $placeholderRefs,
            'reason' => $label . ' belum dapat dimainkan karena peserta masih menunggu hasil ' . $games . '.'
        ]);
    }

    $rBye = deCrossIsBye($r);
    $bBye = deCrossIsBye($b);
    if ($rBye xor $bBye) {
        return array_merge($base, [
            'ready' => false,
            'auto' => true,
            'reason' => $label . ' adalah BYE dan tidak perlu dimainkan. Peserta lolos otomatis ke game berikutnya.'
        ]);
    }
    if ($rBye && $bBye) {
        return array_merge($base, [
            'ready' => false,
            'auto' => true,
            'reason' => $label . ' belum memiliki pasangan pertandingan yang valid.'
        ]);
    }

    return $base;
}

function gameGateBuildMap(PDO $pdo, array $rows, array $displayMetaSeedV5032 = []): array {
    if (!$rows) return [];

    // C1.3 - GAME DEPENDENCY GLOBAL LINTAS COURT
    // ------------------------------------------------------------
    // Input $rows boleh hanya berisi rundown Court yang sedang dibuka.
    // Namun dependency bracket (G-1, G-2, dst.) adalah milik KELAS,
    // bukan milik Court. Karena hasil generate jadwal dapat menyebarkan
    // game satu kelas ke Court A/B/C yang berbeda, maka untuk menghitung
    // gate kita wajib mengambil SELURUH rundown dari kelas-kelas yang
    // muncul pada Court aktif.
    $classIds = [];
    foreach ($rows as $row) {
        $kid = (int)($row['master_kelas_id'] ?? 0);
        if ($kid > 0) $classIds[$kid] = true;
    }

    $ids = array_keys($classIds);
    if (!$ids) return [];

    // Ambil seluruh game dari kelas terkait, tanpa filter Court.
    // Ini membuat G-7 di Court A tetap dapat membaca hasil G-1/G-2
    // walaupun G-1/G-2 dimainkan di Court B atau Court C.
    $globalRows = [];
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stGlobal = $pdo->prepare("SELECT rd.*, mk.sistem_pertandingan
                                   FROM rundown_detail rd
                                   LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                                   WHERE rd.master_kelas_id IN ($ph)
                                   ORDER BY rd.master_kelas_id ASC, rd.hari ASC, rd.urutan ASC, rd.id ASC");
        $stGlobal->execute($ids);
        $globalRows = $stGlobal->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        // Fallback aman: bila query global gagal, jangan mematikan halaman.
        $globalRows = $rows;
    }

    $classRows = [];
    $classDouble = [];
    foreach ($globalRows as $row) {
        $kid = (int)($row['master_kelas_id'] ?? 0);
        if ($kid <= 0) continue;
        $classRows[$kid][] = $row;
        $sys = strtolower(trim((string)($row['sistem_pertandingan'] ?? '')));
        if (strpos($sys, 'double') !== false || strpos($sys, 'ganda') !== false) {
            $classDouble[$kid] = true;
        }
    }

    // Fallback untuk data lama: hasil_drawing DOUBLE_ELIM tetap dikenali.
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT DISTINCT kelas_id
                             FROM hasil_drawing
                             WHERE kelas_id IN ($ph)
                               AND UPPER(COALESCE(babak,'')) = 'DOUBLE_ELIM'");
        $st->execute($ids);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $kid) {
            $classDouble[(int)$kid] = true;
        }
    } catch (Throwable $e) {}

    // Skor bracket memang global per kelas + G-x, tidak bergantung Court.
    $scoreByClass = [];
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT kelas_id, match_id, skor_merah, skor_putih
                             FROM log_skor_bagan
                             WHERE kelas_id IN ($ph)");
        $st->execute($ids);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $sc) {
            $kid = (int)($sc['kelas_id'] ?? 0);
            $g = deCrossExtractGameId((string)($sc['match_id'] ?? ''));
            if ($kid <= 0 || $g <= 0) continue;
            $scoreByClass[$kid][$g] = [
                'r' => ($sc['skor_merah'] === null || $sc['skor_merah'] === '') ? null : (float)$sc['skor_merah'],
                'b' => ($sc['skor_putih'] === null || $sc['skor_putih'] === '') ? null : (float)$sc['skor_putih'],
            ];
        }
    } catch (Throwable $e) {}

    $out = [];
    foreach ($classRows as $kid => $rowsInClass) {
        // Pair map G-x dibangun dari SELURUH Court pada kelas yang sama.
        $pairs = [];
        foreach ($rowsInClass as $r) {
            $g = deCrossExtractGameId((string)($r['keterangan_partai'] ?? ''));
            if ($g <= 0 || isset($pairs[$g])) continue;
            $pairs[$g] = [
                'r' => trim((string)($r['atlet_merah'] ?? '')),
                'b' => trim((string)($r['atlet_putih'] ?? '')),
            ];
        }

        // V50.30 — label visual dependency mengikuti mesin display yang sama
        // dengan Urutan Penugasan / Drawing authoritative.
        // G-x tetap menjadi ID internal; operator melihat label Pool/Game/Stage.
        $displayMetaV5030 = [];
        try {
            // V50.32: halaman utama sudah membangun metadata presentasi sekali.
            // Pakai ulang hasil itu; query ulang hanya untuk row kelas yang berada di Court lain.
            $missingMetaRowsV5032 = [];
            foreach ($rowsInClass as $metaRowV5032) {
                $metaRidV5032 = (int)($metaRowV5032['id'] ?? 0);
                if ($metaRidV5032 > 0 && isset($displayMetaSeedV5032[$metaRidV5032])) {
                    $displayMetaV5030[$metaRidV5032] = $displayMetaSeedV5032[$metaRidV5032];
                } else {
                    $missingMetaRowsV5032[] = $metaRowV5032;
                }
            }

            if ($missingMetaRowsV5032 && function_exists('ipV17BuildDisplayMeta')) {
                $builtMetaV5032 = ipV17BuildDisplayMeta($pdo, $missingMetaRowsV5032);
                if (is_array($builtMetaV5032)) {
                    foreach ($builtMetaV5032 as $metaRidV5032 => $metaValV5032) {
                        $displayMetaV5030[(int)$metaRidV5032] = $metaValV5032;
                    }
                }
            }
        } catch (Throwable $e) {
            $displayMetaV5030 = [];
        }

        // Index lokasi + label visual setiap G-x pada kelas ini.
        $gameLocationV5028 = [];
        foreach ($rowsInClass as $locRowV5028) {
            $gLocV5028 = deCrossExtractGameId((string)($locRowV5028['keterangan_partai'] ?? ''));
            if ($gLocV5028 <= 0 || isset($gameLocationV5028[$gLocV5028])) continue;

            $ridLocV5030 = (int)($locRowV5028['id'] ?? 0);
            $visualLabelV5030 = trim((string)($displayMetaV5030[$ridLocV5030]['game_label'] ?? ''));

            // Fallback aman: ambil stage yang sudah tersimpan di rundown,
            // baru terakhir gunakan G-x bila label visual benar-benar tidak tersedia.
            if ($visualLabelV5030 === '') {
                $ketLocV5030 = trim((string)($locRowV5028['keterangan_partai'] ?? ''));
                $stageLocV5030 = preg_replace('/^\s*G-?\s*\d+\s*-\s*/i', '', $ketLocV5030);
                $stageLocV5030 = trim((string)$stageLocV5030);
                $visualLabelV5030 = $stageLocV5030 !== ''
                    ? $stageLocV5030
                    : ('G-' . $gLocV5028);
            }

            $courtIdV5028 = (int)($locRowV5028['court'] ?? 0);
            $courtLabelV5028 = $courtIdV5028 > 0
                ? ('Court ' . chr(64 + max(1, min(26, $courtIdV5028))))
                : 'Court belum ditentukan';

            $gameLocationV5028[$gLocV5028] = [
                'court_id' => $courtIdV5028,
                'court_label' => $courtLabelV5028,
                'urutan' => (int)($locRowV5028['urutan'] ?? 0),
                'visual_label' => $visualLabelV5030,
                'internal_game' => 'G-' . $gLocV5028,
            ];
        }

        foreach ($rowsInClass as $r) {
            $rid = (int)($r['id'] ?? 0);
            if ($rid <= 0) continue;

            $gateV5028 = gameGateEvaluateRow(
                $r,
                $pairs,
                $scoreByClass[$kid] ?? [],
                !empty($classDouble[$kid])
            );

            // V50.28 — perkaya reason hanya untuk dependency G-x yang memang ditunggu.
            $waitingV5028 = is_array($gateV5028['waiting_games'] ?? null)
                ? array_values(array_filter(array_map('intval', $gateV5028['waiting_games']), fn($n) => $n > 0))
                : [];

            if (empty($gateV5028['ready']) && $waitingV5028) {
                $detailPartsV5028 = [];

                foreach ($waitingV5028 as $waitGameV5028) {
                    $locV5028 = $gameLocationV5028[$waitGameV5028] ?? null;
                    if ($locV5028) {
                        $urutanV5029 = (int)($locV5028['urutan'] ?? 0);
                        $visualV5030 = trim((string)($locV5028['visual_label'] ?? ''));
                        if ($visualV5030 === '') $visualV5030 = 'G-' . $waitGameV5028;

                        $detailPartsV5028[] = $visualV5030
                            . ($urutanV5029 > 0 ? ' · Urut #' . $urutanV5029 : '')
                            . ' · ' . (string)$locV5028['court_label'];
                    } else {
                        $detailPartsV5028[] = 'Partai sumber G-' . $waitGameV5028
                            . ' · Court belum ditemukan';
                    }
                }

                if ($detailPartsV5028) {
                    $gateV5028['dependency_detail'] = $detailPartsV5028;
                    // V50.30: detail dependency adalah label visual operator.
                    // Reason existing dipertahankan sebagai konteks, lalu daftar "Menunggu"
                    // memakai nama yang sama seperti Urutan Main/Bagan.
                    $gateV5028['reason'] = rtrim((string)($gateV5028['reason'] ?? ''), " .")
                        . '. Menunggu '
                        . implode(count($detailPartsV5028) > 1 ? '; ' : '', $detailPartsV5028)
                        . ' dimainkan/selesai terlebih dahulu.';
                }
            }

            $out[$rid] = $gateV5028;
        }
    }

    return $out;
}

function gameGateForRundown(PDO $pdo, int $rundownId): array {
    if ($rundownId <= 0) return ['ready'=>false,'reason'=>'Partai tidak valid.','game_id'=>0,'label'=>'Partai'];
    $st = $pdo->prepare("SELECT rd.*, mk.sistem_pertandingan FROM rundown_detail rd LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.id=? LIMIT 1");
    $st->execute([$rundownId]);
    $target = $st->fetch(PDO::FETCH_ASSOC);
    if (!$target) return ['ready'=>false,'reason'=>'Data rundown partai tidak ditemukan.','game_id'=>0,'label'=>'Partai'];

    $kid = (int)($target['master_kelas_id'] ?? 0);
    $sys = strtolower(trim((string)($target['sistem_pertandingan'] ?? '')));
    $isDouble = (strpos($sys, 'double') !== false || strpos($sys, 'ganda') !== false);
    if (!$isDouble && $kid > 0) {
        try {
            $stD = $pdo->prepare("SELECT 1 FROM hasil_drawing WHERE kelas_id=? AND UPPER(COALESCE(babak,''))='DOUBLE_ELIM' LIMIT 1");
            $stD->execute([$kid]);
            $isDouble = (bool)$stD->fetchColumn();
        } catch (Throwable $e) {}
    }

    // Pastikan pasangan turunan terbaru sebelum validasi server-side.
    if ($isDouble && $kid > 0) {
        try { ipV5032SyncDoubleEliminationCrossRundownOnce($pdo, $kid); } catch (Throwable $e) {}
    }

    $stRows = $pdo->prepare("SELECT rd.*, mk.sistem_pertandingan FROM rundown_detail rd LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.master_kelas_id=? ORDER BY rd.hari ASC, rd.urutan ASC, rd.id ASC");
    $stRows->execute([$kid]);
    $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);
    $map = gameGateBuildMap($pdo, $rows);
    return $map[$rundownId] ?? ['ready'=>true,'reason'=>'','game_id'=>0,'label'=>'Partai'];
}

function assertGameInputAllowed(PDO $pdo, int $rundownId): void {
    $gate = gameGateForRundown($pdo, $rundownId);
    if (empty($gate['ready'])) {
        throw new RuntimeException((string)($gate['reason'] ?? 'Partai ini belum dapat dimainkan.'));
    }
}

function syncDoubleEliminationCrossRundown(PDO $pdo, int $kelasId): int {
    if ($kelasId <= 0) return 0;

    // Hanya bekerja untuk kelas Double Elimination.
    $isDouble = false;
    try {
        $st = $pdo->prepare("SELECT sistem_pertandingan FROM master_kelas WHERE id = ? LIMIT 1");
        $st->execute([$kelasId]);
        $sistem = strtolower((string)$st->fetchColumn());
        $isDouble = (strpos($sistem, 'double') !== false || strpos($sistem, 'ganda') !== false);
    } catch (Throwable $e) {}

    if (!$isDouble) {
        try {
            $st = $pdo->prepare("SELECT 1 FROM hasil_drawing WHERE kelas_id = ? AND UPPER(COALESCE(babak,'')) = 'DOUBLE_ELIM' LIMIT 1");
            $st->execute([$kelasId]);
            $isDouble = (bool)$st->fetchColumn();
        } catch (Throwable $e) {}
    }
    if (!$isDouble) return 0;

    // Nama atlet dan nama kontingen harus berjalan sebagai satu paket supaya
    // peserta turunan G-5 s.d. G-15 tidak kehilangan identitas kontingennya.
    $stRows = $pdo->prepare("SELECT id, keterangan_partai, atlet_merah, atlet_putih, kontingen_merah, kontingen_putih
                             FROM rundown_detail
                             WHERE master_kelas_id = ?
                             ORDER BY urutan ASC, id ASC");
    $stRows->execute([$kelasId]);
    $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return 0;

    $rowIds = [];
    $pair = [];
    foreach ($rows as $row) {
        $g = deCrossExtractGameId((string)($row['keterangan_partai'] ?? ''));
        if ($g <= 0) continue;
        $rowIds[$g][] = (int)$row['id'];
        if (!isset($pair[$g])) {
            $pair[$g] = [
                'r'  => trim((string)($row['atlet_merah'] ?? '')),
                'rk' => trim((string)($row['kontingen_merah'] ?? '')),
                'b'  => trim((string)($row['atlet_putih'] ?? '')),
                'bk' => trim((string)($row['kontingen_putih'] ?? '')),
            ];
        }
    }

    // Struktur Cross 8 peserta membutuhkan G-1..G-4 sebagai sumber awal.
    if (!isset($pair[1], $pair[2], $pair[3], $pair[4])) return 0;

    $scores = [];
    try {
        $stSc = $pdo->prepare("SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ?");
        $stSc->execute([$kelasId]);
        foreach ($stSc->fetchAll(PDO::FETCH_ASSOC) as $sc) {
            $g = deCrossExtractGameId((string)($sc['match_id'] ?? ''));
            if ($g <= 0) continue;
            $scores[$g] = [
                'r' => ($sc['skor_merah'] === null || $sc['skor_merah'] === '') ? null : (float)$sc['skor_merah'],
                'b' => ($sc['skor_putih'] === null || $sc['skor_putih'] === '') ? null : (float)$sc['skor_putih'],
            ];
        }
    } catch (Throwable $e) {}

    $outcome = function(int $g) use (&$pair, &$scores): array {
        $p = $pair[$g] ?? ['r'=>'', 'rk'=>'', 'b'=>'', 'bk'=>''];
        $r = trim((string)($p['r'] ?? ''));
        $b = trim((string)($p['b'] ?? ''));
        $rk = trim((string)($p['rk'] ?? ''));
        $bk = trim((string)($p['bk'] ?? ''));

        $kosong = ['w'=>null, 'wk'=>'', 'l'=>null, 'lk'=>''];

        // Jangan menentukan hasil bila salah satu sisi masih berupa referensi game.
        if (deCrossIsPlaceholder($r) || deCrossIsPlaceholder($b)) return $kosong;

        $rBye = deCrossIsBye($r);
        $bBye = deCrossIsBye($b);
        if (!$rBye && $bBye) return ['w'=>$r, 'wk'=>$rk, 'l'=>'BYE', 'lk'=>''];
        if ($rBye && !$bBye) return ['w'=>$b, 'wk'=>$bk, 'l'=>'BYE', 'lk'=>''];
        if ($rBye && $bBye) return $kosong;

        $sc = $scores[$g] ?? null;
        if (!$sc || $sc['r'] === null || $sc['b'] === null) return $kosong;
        if ($sc['r'] > $sc['b']) return ['w'=>$r, 'wk'=>$rk, 'l'=>$b, 'lk'=>$bk];
        if ($sc['b'] > $sc['r']) return ['w'=>$b, 'wk'=>$bk, 'l'=>$r, 'lk'=>$rk];
        return $kosong; // skor imbang belum boleh dipropagasikan
    };

    $desired = [];
    $slot = function($name, $kontingen, string $fallback): array {
        $name = trim((string)($name ?? ''));
        $kontingen = trim((string)($kontingen ?? ''));
        if ($name === '') return ['name'=>$fallback, 'kontingen'=>''];
        return ['name'=>$name, 'kontingen'=>$kontingen];
    };
    $setPair = function(int $g, array $r, array $b) use (&$pair, &$desired): void {
        $pair[$g] = [
            'r'  => $r['name'],
            'rk' => $r['kontingen'],
            'b'  => $b['name'],
            'bk' => $b['kontingen'],
        ];
        $desired[$g] = $pair[$g];
    };

    // ROUND 1 -> Winner Round dan Loser Round 1 (CROSS)
    $m1 = $outcome(1); $m2 = $outcome(2); $m3 = $outcome(3); $m4 = $outcome(4);
    $setPair(5, $slot($m1['l'], $m1['lk'], 'Kalah G-1'), $slot($m3['l'], $m3['lk'], 'Kalah G-3'));
    $setPair(6, $slot($m2['l'], $m2['lk'], 'Kalah G-2'), $slot($m4['l'], $m4['lk'], 'Kalah G-4'));
    $setPair(7, $slot($m1['w'], $m1['wk'], 'Pemenang G-1'), $slot($m2['w'], $m2['wk'], 'Pemenang G-2'));
    $setPair(8, $slot($m3['w'], $m3['wk'], 'Pemenang G-3'), $slot($m4['w'], $m4['wk'], 'Pemenang G-4'));

    // Cross hanya pada awal turun ke Loser Bracket. Setelah itu jalur kembali lurus.
    $m5 = $outcome(5); $m6 = $outcome(6); $m7 = $outcome(7); $m8 = $outcome(8);
    $setPair(9,  $slot($m7['l'], $m7['lk'], 'Kalah G-7'), $slot($m5['w'], $m5['wk'], 'Pemenang G-5'));
    $setPair(10, $slot($m6['w'], $m6['wk'], 'Pemenang G-6'), $slot($m8['l'], $m8['lk'], 'Kalah G-8'));
    $setPair(11, $slot($m7['w'], $m7['wk'], 'Pemenang G-7'), $slot($m8['w'], $m8['wk'], 'Pemenang G-8'));

    $m9 = $outcome(9); $m10 = $outcome(10); $m11 = $outcome(11);
    $setPair(12, $slot($m9['w'], $m9['wk'], 'Pemenang G-9'), $slot($m10['w'], $m10['wk'], 'Pemenang G-10'));

    $m12 = $outcome(12);
    $setPair(13, $slot($m12['w'], $m12['wk'], 'Pemenang G-12'), $slot($m11['l'], $m11['lk'], 'Kalah G-11'));

    $m13 = $outcome(13);
    $setPair(14, $slot($m11['w'], $m11['wk'], 'Pemenang G-11'), $slot($m13['w'], $m13['wk'], 'Pemenang G-13'));

    $m14 = $outcome(14);
    $setPair(15, $slot($m14['w'], $m14['wk'], 'Pemenang G-14'), $slot($m14['l'], $m14['lk'], 'Kalah G-14'));

    $stUpd = $pdo->prepare("UPDATE rundown_detail
                            SET atlet_merah = ?, kontingen_merah = ?, atlet_putih = ?, kontingen_putih = ?
                            WHERE id = ? AND master_kelas_id = ?");
    $updated = 0;
    foreach ($desired as $g => $baru) {
        if (empty($rowIds[$g])) continue;
        foreach ($rowIds[$g] as $rowId) {
            $stUpd->execute([
                $baru['r'], $baru['rk'], $baru['b'], $baru['bk'],
                $rowId, $kelasId
            ]);
            if ($stUpd->rowCount() > 0) $updated++;
        }
    }
    return $updated;
}

// V50.32: satu kelas cukup disinkron sekali dalam satu HTTP request.
// Endpoint scoring tetap mendapat request baru, jadi propagasi hasil pertandingan tetap realtime.
function ipV5032SyncDoubleEliminationCrossRundownOnce(PDO $pdo, int $kelasId): int {
    static $done = [];
    if ($kelasId <= 0) return 0;
    if (array_key_exists($kelasId, $done)) return (int)$done[$kelasId];

    $done[$kelasId] = syncDoubleEliminationCrossRundown($pdo, $kelasId);
    return (int)$done[$kelasId];
}

// --------------------------------------------------------------------------
// 2. SCHEMA DATABASE - OPTIMASI RESOURCE A2
// --------------------------------------------------------------------------
// Seluruh CREATE TABLE / ALTER TABLE dipindahkan keluar dari request pertandingan.
// Schema wajib sudah terpasang sebelum event. Ini menghindari metadata lock dan lonjakan
// Entry Processes / Number of Processes pada shared hosting.

// --------------------------------------------------------------------------
// 3. HELPER FUNCTIONS
// --------------------------------------------------------------------------

function parseNameAndKontingen($rawName, $rawKontingen = '-') {
    $nama = trim($rawName ?? '');
    $kontingen = trim($rawKontingen ?? '-');
    if (empty($kontingen) || $kontingen === '-') {
        if (preg_match('/^(.*?)\s*\((.*?)\)\s*$/', $nama, $m)) {
            $nama = trim($m[1]);
            $kontingen = trim($m[2]);
        }
    }
    return ['nama' => $nama ?: '-', 'kontingen' => $kontingen ?: '-'];
}


// ============================================================================
// V50.31 — RANDORI KONTINGEN AUTHORITATIVE FALLBACK
// ----------------------------------------------------------------------------
// Rundown lama dapat menyimpan nama atlet dengan benar tetapi kontingen kosong/'-'.
// Untuk Randori (single athlete per side), resolve kontingen berdasarkan:
// 1) pendaftaran_atlet pada kelas aktif,
// 2) pemetaan_by_name pada kelas/kategori aktif,
// 3) master atlet -> kontingen bila nama atlet unik.
// READ ONLY: tidak melakukan UPDATE database.
// ============================================================================
function ipV5031ResolveKontingenRandori(
    PDO $pdo,
    int $kelasId,
    string $kategori,
    string $namaAtlet,
    string $fallback = '-'
): string {
    $fallback = trim($fallback);
    if ($fallback !== '' && $fallback !== '-') return $fallback;

    $namaAtlet = trim((string)preg_replace('/\s*\([^)]*\)\s*$/u', '', $namaAtlet));
    $namaAtlet = trim((string)preg_replace('/\s+/u', ' ', $namaAtlet));
    if ($namaAtlet === '' || $namaAtlet === '-') return '-';

    // 1. pendaftaran_atlet authoritative untuk kelas aktif.
    try {
        $st = $pdo->prepare("
            SELECT k.nama_kontingen
            FROM pendaftaran_atlet pa
            INNER JOIN atlet a ON a.id=pa.atlet_id
            INNER JOIN kontingen k ON k.id=a.kontingen_id
            WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
              AND (
                    pa.kelas_id=?
                    OR (
                        ? <> ''
                        AND LOWER(TRIM(COALESCE(pa.nama_kategori,'')))=LOWER(TRIM(?))
                    )
                  )
            ORDER BY CASE WHEN pa.kelas_id=? THEN 0 ELSE 1 END, pa.id ASC
            LIMIT 1
        ");
        $st->execute([$namaAtlet,$kelasId,$kategori,$kategori,$kelasId]);
        $v = trim((string)($st->fetchColumn() ?: ''));
        if ($v !== '') return $v;
    } catch (Throwable $e) {}

    // 2. By Name authoritative/fallback untuk kelas aktif.
    try {
        $hasKelasId = false;
        try {
            $hasKelasId = ipV5032TableHasColumn($pdo, 'pemetaan_by_name', 'kelas_id');
        } catch (Throwable $e) {}

        if ($hasKelasId) {
            $st = $pdo->prepare("
                SELECT k.nama_kontingen
                FROM pemetaan_by_name pbn
                INNER JOIN atlet a ON a.id=pbn.atlet_id
                INNER JOIN kontingen k ON k.id=a.kontingen_id
                WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
                  AND (
                        COALESCE(pbn.kelas_id,0)=?
                        OR (
                            ? <> ''
                            AND LOWER(TRIM(COALESCE(pbn.kategori_tanding,'')))=LOWER(TRIM(?))
                        )
                      )
                ORDER BY CASE WHEN COALESCE(pbn.kelas_id,0)=? THEN 0 ELSE 1 END, pbn.id ASC
                LIMIT 1
            ");
            $st->execute([$namaAtlet,$kelasId,$kategori,$kategori,$kelasId]);
        } else {
            $st = $pdo->prepare("
                SELECT k.nama_kontingen
                FROM pemetaan_by_name pbn
                INNER JOIN atlet a ON a.id=pbn.atlet_id
                INNER JOIN kontingen k ON k.id=a.kontingen_id
                WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
                  AND (
                        ? = ''
                        OR LOWER(TRIM(COALESCE(pbn.kategori_tanding,'')))=LOWER(TRIM(?))
                      )
                ORDER BY pbn.id ASC
                LIMIT 1
            ");
            $st->execute([$namaAtlet,$kategori,$kategori]);
        }

        $v = trim((string)($st->fetchColumn() ?: ''));
        if ($v !== '') return $v;
    } catch (Throwable $e) {}

    // 3. Fallback master atlet. Hanya gunakan bila nama mengarah ke satu kontingen unik.
    try {
        $st = $pdo->prepare("
            SELECT DISTINCT k.nama_kontingen
            FROM atlet a
            INNER JOIN kontingen k ON k.id=a.kontingen_id
            WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
            LIMIT 2
        ");
        $st->execute([$namaAtlet]);
        $vals = array_values(array_filter(array_map(
            static fn($v)=>trim((string)$v),
            $st->fetchAll(PDO::FETCH_COLUMN) ?: []
        )));
        $vals = array_values(array_unique($vals));
        if (count($vals) === 1) return $vals[0];
    } catch (Throwable $e) {}

    return '-';
}

function extractPairNames($fullName) {
    $clean = preg_replace('/\s*\(.*?\)\s*/', '', $fullName ?? '');
    $split = preg_split('/\s*(\/|,|&|\bdan\b|\bDAN\b)\s*/i', $clean);
    return [
        'n1' => trim($split[0] ?? ''),
        'n2' => trim($split[1] ?? '')
    ];
}


// ============================================================================
// V17 - DISPLAY META URUTAN MAIN
// ----------------------------------------------------------------------------
// Tujuan:
// 1) Label GAME mengikuti hasil_drawing.babak: GAME_1/GAME_2/POOL_X.
// 2) Placeholder PASANGAN/PESERTA/ATLET/REGU #ID ditampilkan sebagai identitas nyata.
// 3) HANYA mengubah data presentasi di halaman ini. Tidak UPDATE rundown/drawing/nilai.
// ============================================================================
function ipV17Placeholder(string $value): array {
    $value = trim($value);
    if (preg_match('/\\b(PASANGAN|PESERTA|ATLET|REGU)\\s*#\\s*(\\d+)\\b/i', $value, $m)) {
        return ['type'=>strtoupper($m[1]), 'id'=>(int)$m[2]];
    }
    return ['type'=>'', 'id'=>0];
}

function ipV17BabakLabel(string $babak): string {
    $b = strtoupper(trim($babak));
    if ($b === 'GAME_1') return 'Game 1';
    if ($b === 'GAME_2') return 'Game 2';
    if (preg_match('/^POOL_([A-Z])$/', $b, $m)) return 'Pool ' . $m[1];
    return '';
}

function ipV17FallbackGameLabel(array $row): string {
    $ket = trim((string)($row['keterangan_partai'] ?? ''));
    if (preg_match('/\\bGAME[_\\s-]*([12])\\b/i', $ket, $m)) return 'Game ' . (int)$m[1];
    if (preg_match('/\\bPOOL[_\\s-]*([A-Z])\\b/i', $ket, $m)) return 'Pool ' . strtoupper($m[1]);
    if (preg_match('/\\bG-?\\s*(\\d+)\\b/i', $ket, $m)) return 'G-' . (int)$m[1];
    if (preg_match('/(?:game|partai)\\s*#?\\s*(\\d+)/i', $ket, $m)) return 'Game ' . (int)$m[1];
    return !empty($row['urutan']) ? ('#' . (int)$row['urutan']) : '-';
}

function ipV19AuthoritativeGameLabel(array $row): string {
    $ket = trim((string)($row['keterangan_partai'] ?? ''));
    $sys = strtolower(trim((string)($row['sistem_pertandingan'] ?? '')));
    $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
    $kategori = strtolower(trim((string)($row['nama_kategori'] ?? '')));
    $isRandori = ($jenis === 'randori' || strpos($kategori,'randori') !== false);

    $isPool = (strpos($sys,'pool') !== false);
    $isGame12 = (strpos($sys,'babak 1') !== false || strpos($sys,'non pool') !== false || strpos($sys,'2 x') !== false || strpos($sys,'dua kali') !== false);

    if ($isPool || $isRandori) {
        if (preg_match('/\bPOOL[_\s-]*([A-Z])\b/i',$ket,$m)) return 'Pool '.strtoupper($m[1]);
    }
    if ($isGame12) {
        if (preg_match('/\b(?:GAME|BABAK|PENAMPILAN)[_\s-]*([12])\b/i',$ket,$m)) return 'Game '.(int)$m[1];
    }
    if (preg_match('/\bG-?\s*(\d+)\b/i',$ket,$m)) return 'G-'.(int)$m[1];

    // Jangan tampilkan metadata POOL/GAME lama jika sistem authoritative bukan itu.
    return !empty($row['urutan']) ? ('Partai #'.(int)$row['urutan']) : '-';
}


// ============================================================================
// V30 PANITERA GAME X CONSISTENT
// Setiap baris yang dibaca Panitera mendapat label GAME X yang stabil.
// Nomor dihitung dari SELURUH urutan asli, sehingga saat Game 1 selesai,
// baris berikutnya tetap Game 2 (tidak renumber menjadi Game 1).
// ============================================================================
function ipV30ExtractPoolLabel(array $row, array $meta = []): string {
    $candidates = [
        (string)($meta['game_label'] ?? ''),
        (string)($row['keterangan_partai'] ?? '')
    ];
    foreach ($candidates as $v) {
        if (preg_match('/\bPOOL[_\s-]*([A-Z])\b/i', $v, $m)) return strtoupper($m[1]);
    }
    return '';
}

function ipV30ApplyReadableGameNumbers(array $rows, array &$meta): void {
    $counter = [];

    foreach ($rows as $row) {
        $rid = (int)($row['id'] ?? 0);
        $kid = (int)($row['master_kelas_id'] ?? 0);
        if ($rid <= 0 || $kid <= 0) continue;

        $label = trim((string)($meta[$rid]['game_label'] ?? ''));
        $ket = trim((string)($row['keterangan_partai'] ?? ''));
        $pool = ipV30ExtractPoolLabel($row, $meta[$rid] ?? []);

        // Bila Drawing/rundown sudah menyimpan Game eksplisit, hormati nomor itu.
        if (preg_match('/\bGAME[_\s-]*(\d+)\b/i', $label . ' ' . $ket, $m)) {
            $game = max(1, (int)$m[1]);
            $meta[$rid]['game_label'] = $pool !== ''
                ? 'Pool ' . $pool . ' · Game ' . $game
                : 'Game ' . $game;
            continue;
        }

        // POOL (Embu maupun Randori): nomor Game lokal per Pool berdasarkan urutan asli.
        if ($pool !== '') {
            $key = $kid . '|POOL|' . $pool;
            $counter[$key] = ($counter[$key] ?? 0) + 1;
            $meta[$rid]['game_label'] = 'Pool ' . $pool . ' · Game ' . $counter[$key];
            continue;
        }

        // Bracket non-pool Randori: G-x tetap internal, tetapi operator membaca Game X.
        if (preg_match('/\bG-?\s*(\d+)\b/i', $ket, $m)) {
            $meta[$rid]['game_label'] = 'Game ' . (int)$m[1];
            continue;
        }

        // Untuk baris Embu/partai biasa yang belum memiliki nomor Game,
        // gunakan urutan lokal per kelas agar Panitera tetap memiliki penanda bacaan.
        if ($label === '' || $label === '-' || stripos($label, 'Partai #') === 0 || preg_match('/^#\d+$/', $label)) {
            $key = $kid . '|CLASS';
            $counter[$key] = ($counter[$key] ?? 0) + 1;
            $meta[$rid]['game_label'] = 'Game ' . $counter[$key];
        }
    }
}


// ============================================================================
// V31 DRAWING AUTHORITATIVE RANDORI POOL
// ----------------------------------------------------------------------------
// Menyamakan label Randori dengan urutanmain.php V18:
// internal G-x -> Pool authoritative -> Game lokal per Pool -> stage/round.
// READ ONLY: hanya mengubah $meta['game_label'].
// ============================================================================
function ipV31BuildRandoriMaps(PDO $pdo, array $rows): array {
    $targetClasses = [];

    foreach ($rows as $row) {
        $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
        $kat   = strtolower(trim((string)($row['nama_kategori'] ?? '')));
        if ($jenis === 'randori' || strpos($jenis, 'randori') !== false || strpos($kat, 'randori') !== false) {
            $kid = (int)($row['master_kelas_id'] ?? 0);
            if ($kid > 0) $targetClasses[$kid] = true;
        }
    }

    $poolMap = [];
    $localMap = [];
    if (!$targetClasses) return ['pool'=>$poolMap, 'local'=>$localMap];

    $buildMap = static function(array $poolCounts): array {
        $out = [];
        $gStart = 1;

        foreach (['A','B','C','D'] as $letter) {
            $cnt = max(0, (int)($poolCounts[$letter] ?? 0));
            if ($cnt <= 0) continue;

            $size = 2;
            while ($size < max(2, $cnt)) $size *= 2;

            $matches = max(1, $size - 1);
            $gEnd = $gStart + $matches - 1;

            for ($g = $gStart; $g <= $gEnd; $g++) {
                $out[$g] = 'POOL ' . $letter;
            }
            $gStart = $gEnd + 1;
        }

        return $out;
    };

    // Sumber utama: snapshot Drawing authoritative yang sama dengan urutanmain.php.
    // V50.32: jangan scan seluruh audit Randori event; batasi ke kelas yang tampil pada Court ini.
    try {
        $targetIdsV5032 = array_values(array_map('intval', array_keys($targetClasses)));
        $phV5032 = implode(',', array_fill(0, count($targetIdsV5032), '?'));
        $st = $pdo->prepare("
            SELECT a.kelas_id, a.hasil_json
            FROM drawing_audit_log_v2 a
            INNER JOIN drawing_protocol_state s
                ON s.kelas_id = a.kelas_id AND s.run_id = a.run_id
            INNER JOIN master_kelas mk ON mk.id = a.kelas_id
            WHERE a.kelas_id IN ($phV5032)
              AND a.drawing_key = 'main'
              AND a.round_no = 3
              AND LOWER(TRIM(COALESCE(mk.jenis_lomba,''))) = 'randori'
        ");
        $st->execute($targetIdsV5032);

        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $ar) {
            $kid = (int)($ar['kelas_id'] ?? 0);
            if ($kid <= 0 || empty($targetClasses[$kid])) continue;

            $payload = json_decode((string)($ar['hasil_json'] ?? ''), true);
            if (!is_array($payload) || strtolower(trim((string)($payload['type'] ?? ''))) !== 'randori_pool_v60') {
                continue;
            }

            $pools = $payload['pools'] ?? null;
            if (!is_array($pools) || count($pools) < 2) continue;

            $counts = [];
            foreach ($pools as $poolKey => $rowsPool) {
                $key = strtoupper(trim((string)$poolKey));
                $key = (string)preg_replace('/^POOL[_\s-]*/', '', $key);

                if (!in_array($key, ['A','B','C','D'], true) || !is_array($rowsPool)) continue;
                $counts[$key] = count($rowsPool);
            }

            if (count($counts) >= 2) {
                $poolMap[$kid] = $buildMap($counts);
            }
        }
    } catch (Throwable $e) {
        // Fallback di bawah tetap menjaga halaman scoring berjalan.
    }

    // Fallback kompatibilitas bila audit Drawing belum tersedia.
    try {
        $ids = array_keys($targetClasses);
        $ph = implode(',', array_fill(0, count($ids), '?'));

        $st = $pdo->prepare("
            SELECT hd.kelas_id, COUNT(DISTINCT hd.peserta_id) AS jumlah
            FROM hasil_drawing hd
            INNER JOIN master_kelas mk ON mk.id = hd.kelas_id
            WHERE hd.kelas_id IN ($ph)
              AND LOWER(TRIM(COALESCE(mk.jenis_lomba,''))) = 'randori'
            GROUP BY hd.kelas_id
        ");
        $st->execute($ids);

        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fr) {
            $kid = (int)($fr['kelas_id'] ?? 0);
            $n   = (int)($fr['jumlah'] ?? 0);

            if ($kid <= 0 || isset($poolMap[$kid])) continue;

            $poolCount = ($n >= 17 && $n <= 32) ? 4 : (($n >= 9 && $n <= 16) ? 2 : 0);
            if ($poolCount < 2) continue;

            $counts = [];
            for ($i = 0; $i < $n; $i++) {
                $letter = chr(65 + ($i % $poolCount));
                $counts[$letter] = (int)($counts[$letter] ?? 0) + 1;
            }

            $poolMap[$kid] = $buildMap($counts);
        }
    } catch (Throwable $e) {}

    // Nomor Game lokal: reset dari 1 pada tiap Pool.
    foreach ($poolMap as $kid => $gPoolMap) {
        $counter = [];
        ksort($gPoolMap, SORT_NUMERIC);

        foreach ($gPoolMap as $g => $poolLabel) {
            $poolKey = strtoupper(trim((string)$poolLabel));
            $counter[$poolKey] = (int)($counter[$poolKey] ?? 0) + 1;
            $localMap[(int)$kid][(int)$g] = $counter[$poolKey];
        }
    }

    return ['pool'=>$poolMap, 'local'=>$localMap];
}

function ipV31ApplyDrawingAuthoritativeRandoriLabels(PDO $pdo, array $rows, array &$meta): void {
    if (!$rows) return;

    $maps = ipV31BuildRandoriMaps($pdo, $rows);
    $poolMap  = $maps['pool'] ?? [];
    $localMap = $maps['local'] ?? [];

    foreach ($rows as $row) {
        $rid = (int)($row['id'] ?? 0);
        $kid = (int)($row['master_kelas_id'] ?? 0);
        if ($rid <= 0 || $kid <= 0) continue;

        $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
        $kat   = strtolower(trim((string)($row['nama_kategori'] ?? '')));
        $isRandori = ($jenis === 'randori' || strpos($jenis, 'randori') !== false || strpos($kat, 'randori') !== false);
        if (!$isRandori) continue;

        $ket = trim((string)($row['keterangan_partai'] ?? ''));

        $g = 0;
        if (preg_match('/\bG-?\s*(\d+)\b/i', $ket, $gm)) {
            $g = (int)$gm[1];
        }

        $pool = '';
        if (preg_match('/\bPOOL[_\s-]*([A-D])\b/i', $ket, $pm)) {
            $pool = strtoupper($pm[1]);
        }

        // Drawing authoritative mengalahkan POOL/GAME legacy di rundown.
        if ($g > 0 && !empty($poolMap[$kid][$g])) {
            $pool = strtoupper(trim((string)preg_replace('/^POOL\s*/i', '', (string)$poolMap[$kid][$g])));
        }

        if ($pool !== '' && $g > 0) {
            $local = (int)($localMap[$kid][$g] ?? 0);

            // Fallback lokal bila map game belum lengkap.
            if ($local <= 0) {
                $poolGs = [];

                foreach ($rows as $rr) {
                    if ((int)($rr['master_kelas_id'] ?? 0) !== $kid) continue;

                    $rk = trim((string)($rr['keterangan_partai'] ?? ''));
                    if (!preg_match('/\bG-?\s*(\d+)\b/i', $rk, $rgm)) continue;

                    $rg = (int)$rgm[1];
                    $rp = '';

                    if (!empty($poolMap[$kid][$rg])) {
                        $rp = strtoupper(trim((string)preg_replace('/^POOL\s*/i', '', (string)$poolMap[$kid][$rg])));
                    } elseif (preg_match('/\bPOOL[_\s-]*([A-D])\b/i', $rk, $rpm)) {
                        $rp = strtoupper($rpm[1]);
                    }

                    if ($rp === $pool) $poolGs[$rg] = true;
                }

                $poolGs = array_keys($poolGs);
                sort($poolGs, SORT_NUMERIC);
                $pos = array_search($g, $poolGs, true);
                $local = ($pos === false) ? $g : ($pos + 1);
            }

            // Pertahankan stage seperti ROUND 1, QF, dst.
            $stage = $ket;
            $stage = preg_replace('/^\s*G-?\s*\d+\s*-\s*/i', '', $stage);
            $stage = preg_replace('/^\s*POOL\s+[A-D]\s*-\s*/i', '', $stage);
            $stage = trim((string)$stage);

            $label = 'Pool ' . $pool . ' · Game ' . $local;

            if ($stage !== '' && !preg_match('/^POOL\s+[A-D]$/i', $stage)) {
                $label .= ' · ' . $stage;
            }

            if (!isset($meta[$rid])) $meta[$rid] = [];
            $meta[$rid]['game_label'] = $label;
            continue;
        }

        // Bracket Randori non-pool tetap memakai stage yang memang tersimpan.
        if (preg_match('/\b(QF\s*\d+|SEMIFINAL\s*\d+|GRAND\s+FINAL(?:\s*\(JIKA\s+PERLU\))?)\b/i', $ket)) {
            $stage = preg_replace('/^\s*G-?\s*\d+\s*-\s*/i', '', $ket);
            if (!isset($meta[$rid])) $meta[$rid] = [];
            $meta[$rid]['game_label'] = trim((string)$stage);
            continue;
        }

        // Untuk non-pool, jangan mengubah G-x internal selain display GAME.
        if ($g > 0) {
            $stage = preg_replace('/^\s*G-?\s*\d+\s*-\s*/i', '', $ket);
            $stage = trim((string)$stage);

            if (!isset($meta[$rid])) $meta[$rid] = [];
            $meta[$rid]['game_label'] = 'Game ' . $g . ($stage !== '' ? ' · ' . $stage : '');
        }
    }
}


function ipV17BuildDisplayMeta(PDO $pdo, array $rows): array {
    if (!$rows) return [];
    $byClass = [];
    foreach ($rows as $r) {
        $kid = (int)($r['master_kelas_id'] ?? 0);
        $rid = (int)($r['id'] ?? 0);
        if ($kid > 0 && $rid > 0) $byClass[$kid][] = $r;
    }
    $out = [];

    foreach ($byClass as $kid => $classRows) {
        $kategori = trim((string)($classRows[0]['nama_kategori'] ?? ''));
        $jenisClassV18 = strtolower(trim((string)($classRows[0]['jenis_lomba'] ?? '')));
        $sysClassV18 = strtolower(trim((string)($classRows[0]['sistem_pertandingan'] ?? '')));
        $isRandoriClassV18 = ($jenisClassV18 === 'randori' || strpos(strtolower($kategori), 'randori') !== false);
        $allowDrawingBabakLabelV18 = $isRandoriClassV18
            || strpos($sysClassV18, 'pool') !== false
            || strpos($sysClassV18, 'babak 1') !== false
            || strpos($sysClassV18, 'non pool') !== false
            || strpos($sysClassV18, '2 x') !== false;
        $pairByPbn = [];
        $singleByPbn = [];
        $singleByAthlete = [];
        $teamByKontingen = [];

        // Bangun identitas peserta memakai aturan grouping yang sama dengan Drawing V58.
        if ($kategori !== '') {
            try {
                $st = $pdo->prepare("SELECT pbn.id AS pbn_id,a.kontingen_id,a.id AS atlet_id,a.nama_lengkap,a.foto_atlet,k.nama_kontingen
                                     FROM pemetaan_by_name pbn
                                     JOIN atlet a ON a.id=pbn.atlet_id
                                     LEFT JOIN kontingen k ON k.id=a.kontingen_id
                                     WHERE LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?))
                                     ORDER BY a.kontingen_id ASC,pbn.id ASC");
                $st->execute([$kategori]);
                $pbnRows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $groups = [];
                foreach ($pbnRows as $pr) {
                    $pbnId=(int)($pr['pbn_id']??0); $aid=(int)($pr['atlet_id']??0); $cid=(int)($pr['kontingen_id']??0);
                    $name=trim((string)($pr['nama_lengkap']??'')); $kont=trim((string)($pr['nama_kontingen']??''));
                    if ($pbnId>0 && $name!=='') $singleByPbn[$pbnId]=['name'=>$name,'kontingen'=>$kont];
                    if ($aid>0 && $name!=='') $singleByAthlete[$aid]=['name'=>$name,'kontingen'=>$kont];
                    if ($cid>0) $groups[$cid][]=['pbn_id'=>$pbnId,'atlet_id'=>$aid,'name'=>$name,'kontingen'=>$kont];
                }
                foreach ($groups as $cid=>$members) {
                    $allNames=[];
                    foreach ($members as $m) if ($m['name']!=='') $allNames[]=$m['name'];
                    $kont=trim((string)($members[0]['kontingen']??''));
                    if ($cid>0 && $allNames) $teamByKontingen[$cid]=['name'=>($kont!==''?$kont:('Regu #'.$cid)),'members'=>$allNames,'kontingen'=>$kont];
                    for ($i=0;$i<count($members);$i+=2) {
                        $a=$members[$i]; $b=$members[$i+1]??null;
                        if (!$a || (int)$a['pbn_id']<=0) continue;
                        $label=$a['name'];
                        if ($b && trim((string)$b['name'])!=='') $label .= ' & ' . trim((string)$b['name']);
                        $pair=['name'=>$label,'kontingen'=>$kont];
                        $pairByPbn[(int)$a['pbn_id']]=$pair;
                        if ($b && (int)$b['pbn_id']>0) $pairByPbn[(int)$b['pbn_id']]=$pair;
                    }
                }
            } catch (Throwable $e) {}
        }

        // V17.2: resolver identitas mengikuti sumber Layar TV: pemetaan_by_name -> atlet.kontingen_id -> kontingen.
        // V17.1: fallback authoritative untuk placeholder PASANGAN #ID.
        // ID pasangan pada Drawing Embu adalah pemetaan_by_name.id atlet pertama.
        // Jangan bergantung pada kecocokan teks nama kategori rundown, karena histori
        // jadwal lama dapat memakai variasi label kategori. Cari mapping_id secara
        // langsung, lalu bentuk pasangan dengan aturan Drawing: dua row berurutan
        // dalam kategori_tanding + kontingen yang sama.
        $placeholderPairIds = [];
        foreach ($classRows as $rr) {
            foreach ([(string)($rr['atlet_merah'] ?? ''), (string)($rr['atlet_putih'] ?? '')] as $rawPh) {
                $phx = ipV17Placeholder($rawPh);
                if (($phx['type'] ?? '') === 'PASANGAN' && (int)($phx['id'] ?? 0) > 0) {
                    $placeholderPairIds[(int)$phx['id']] = true;
                }
            }
        }
        foreach (array_keys($placeholderPairIds) as $pbnTargetId) {
            if (isset($pairByPbn[$pbnTargetId])) continue;
            try {
                $stSeed = $pdo->prepare("SELECT pbn.id AS pbn_id,a.kontingen_id,pbn.kategori_tanding,
                                               a.id AS atlet_id,a.nama_lengkap,a.foto_atlet,k.nama_kontingen
                                        FROM pemetaan_by_name pbn
                                        JOIN atlet a ON a.id=pbn.atlet_id
                                        LEFT JOIN kontingen k ON k.id=a.kontingen_id
                                        WHERE pbn.id=? LIMIT 1");
                $stSeed->execute([$pbnTargetId]);
                $seed = $stSeed->fetch(PDO::FETCH_ASSOC);
                if (!$seed) continue;

                $cidSeed = (int)($seed['kontingen_id'] ?? 0);
                $katSeed = trim((string)($seed['kategori_tanding'] ?? ''));
                if ($cidSeed <= 0 || $katSeed === '') continue;

                $stPair = $pdo->prepare("SELECT pbn.id AS pbn_id,a.kontingen_id,
                                               a.id AS atlet_id,a.nama_lengkap,a.foto_atlet,k.nama_kontingen
                                        FROM pemetaan_by_name pbn
                                        JOIN atlet a ON a.id=pbn.atlet_id
                                        LEFT JOIN kontingen k ON k.id=a.kontingen_id
                                        WHERE a.kontingen_id=?
                                          AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?))
                                        ORDER BY pbn.id ASC");
                $stPair->execute([$cidSeed,$katSeed]);
                $members = $stPair->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $targetIndex = -1;
                foreach ($members as $ix=>$mm) {
                    if ((int)($mm['pbn_id'] ?? 0) === $pbnTargetId) { $targetIndex=$ix; break; }
                }
                if ($targetIndex < 0) continue;
                $pairStart = intdiv($targetIndex, 2) * 2;
                $a = $members[$pairStart] ?? null;
                $b = $members[$pairStart+1] ?? null;
                if (!$a) continue;
                $n1 = trim((string)($a['nama_lengkap'] ?? ''));
                $n2 = $b ? trim((string)($b['nama_lengkap'] ?? '')) : '';
                $kontPair = trim((string)($a['nama_kontingen'] ?? ($seed['nama_kontingen'] ?? '')));
                $labelPair = $n1;
                if ($n2 !== '') $labelPair .= ' & ' . $n2;
                if ($labelPair === '') continue;
                $pairResolved = ['name'=>$labelPair,'kontingen'=>$kontPair];
                foreach ([$a,$b] as $memberPair) {
                    if (!$memberPair) continue;
                    $mid = (int)($memberPair['pbn_id'] ?? 0);
                    if ($mid>0) $pairByPbn[$mid]=$pairResolved;
                    $aid = (int)($memberPair['atlet_id'] ?? 0);
                    $an = trim((string)($memberPair['nama_lengkap'] ?? ''));
                    if ($aid>0 && $an!=='') $singleByAthlete[$aid]=['name'=>$an,'kontingen'=>$kontPair];
                }
            } catch (Throwable $e) {
                // Fallback display tidak boleh mengganggu scoring.
            }
        }

        $hdByParticipant=[];
        try {
            $stHd=$pdo->prepare("SELECT id,peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id=? ORDER BY id ASC");
            $stHd->execute([$kid]);
            foreach ($stHd->fetchAll(PDO::FETCH_ASSOC) as $hd) {
                $pid=(int)($hd['peserta_id']??0);
                if ($pid>0) $hdByParticipant[$pid][]=$hd;
            }
        } catch (Throwable $e) {}

        $occ=[];
        foreach ($classRows as $row) {
            $rid=(int)$row['id'];
            $rawM=trim((string)($row['atlet_merah']??'-'));
            $rawP=trim((string)($row['atlet_putih']??'-'));
            $km=trim((string)($row['kontingen_merah']??''));
            $kp=trim((string)($row['kontingen_putih']??''));

            $resolve = static function(string $raw, string $kont, array $pairByPbn, array $singleByPbn, array $singleByAthlete, array $teamByKontingen): array {
                $ph=ipV17Placeholder($raw); $id=(int)$ph['id']; $type=(string)$ph['type'];
                if ($id<=0) return ['name'=>$raw!==''?$raw:'-','kontingen'=>$kont,'pid'=>0];
                $cand=null;
                if ($type==='PASANGAN') $cand=$pairByPbn[$id]??null;
                elseif ($type==='ATLET') $cand=$singleByAthlete[$id]??($singleByPbn[$id]??null);
                elseif ($type==='REGU') {
                    $t=$teamByKontingen[$id]??null;
                    if ($t) $cand=['name'=>$t['name'] . (!empty($t['members']) ? ' — ' . implode(', ', $t['members']) : ''),'kontingen'=>$t['kontingen']??''];
                } else $cand=$pairByPbn[$id]??($singleByAthlete[$id]??($singleByPbn[$id]??null));
                if (!$cand) return ['name'=>$raw,'kontingen'=>$kont,'pid'=>$id];
                return ['name'=>(string)$cand['name'],'kontingen'=>($kont!==''&&$kont!=='-')?$kont:(string)($cand['kontingen']??''),'pid'=>$id];
            };

            $m=$resolve($rawM,$km,$pairByPbn,$singleByPbn,$singleByAthlete,$teamByKontingen);
            $p=$resolve($rawP,$kp,$pairByPbn,$singleByPbn,$singleByAthlete,$teamByKontingen);

            $game='';
            // Untuk Game 1/2 atau Pool, participant-id hasil drawing adalah sumber paling kuat.
            $pid=(int)($m['pid']?:$p['pid']);
            if ($allowDrawingBabakLabelV18 && $pid>0 && !empty($hdByParticipant[$pid])) {
                $idx=(int)($occ[$pid]??0);
                $cands=$hdByParticipant[$pid];
                $hd=$cands[min($idx,count($cands)-1)]??null;
                $occ[$pid]=$idx+1;
                if ($hd) $game=ipV17BabakLabel((string)($hd['babak']??''));
            }
            // V19: sistem authoritative menentukan apakah label POOL/GAME boleh dipakai.
            // Metadata lama tidak boleh mengalahkan master_kelas.sistem_pertandingan.
            if ($game==='') $game=ipV19AuthoritativeGameLabel($row);

            $out[$rid]=[
                'game_label'=>$game,
                'nama_merah'=>(string)$m['name'], 'kontingen_merah'=>(string)$m['kontingen'],
                'nama_putih'=>(string)$p['name'], 'kontingen_putih'=>(string)$p['kontingen'],
            ];
        }
    }
    return $out;
}



// ============================================================================
// V49 — PUBLISH PERINGKAT EMBU
// ============================================================================
function ipV49NormIdentity(string $nama, string $kontingen=''): string {
    $s = trim($nama).'|'.trim($kontingen);
    $s = preg_replace('/\s+/u',' ', $s) ?? $s;
    return function_exists('mb_strtolower') ? mb_strtolower($s,'UTF-8') : strtolower($s);
}

function ipV49StageInfo(array $row, array $meta, string $system): array {
    $gameLabel = trim((string)($meta['game_label'] ?? ''));
    $ket = trim((string)($row['keterangan_partai'] ?? ''));
    $blob = strtoupper($gameLabel.' '.$ket);
    $sys = strtolower(trim($system));

    if (preg_match('/\b(GRAND\s+FINAL|FINAL|BABAK\s+FINAL)\b/i',$blob)) {
        return ['key'=>'FINAL','label'=>'Final','kind'=>'final','publish_type'=>'winners','button'=>'🏆 PUBLISH PEMENANG'];
    }
    if (preg_match('/\bPOOL[\s_-]*([A-Z])\b/i',$blob,$m)) {
        $p=strtoupper($m[1]);
        return ['key'=>'POOL_'.$p,'label'=>'Pool '.$p,'kind'=>'pool','publish_type'=>'ranking','button'=>'📊 PUBLISH PERINGKAT'];
    }
    if (preg_match('/\bGAME[\s_-]*([12])\b/i',$blob,$m)) {
        $g=(int)$m[1];
        return ['key'=>'GAME_'.$g,'label'=>'Game '.$g,'kind'=>$g===2?'game2':'game1',
                'publish_type'=>$g===2?'final_ranking':'ranking',
                'button'=>$g===2?'🏆 PUBLISH PERINGKAT AKHIR':'📊 PUBLISH PERINGKAT'];
    }
    if (strpos($sys,'pool')!==false) {
        return ['key'=>'FINAL','label'=>'Final','kind'=>'final','publish_type'=>'winners','button'=>'🏆 PUBLISH PEMENANG'];
    }
    return ['key'=>'HASIL_AKHIR','label'=>'Hasil Akhir','kind'=>'single','publish_type'=>'winners','button'=>'🏆 PUBLISH PEMENANG'];
}

function ipV49LoadClassRows(PDO $pdo,int $kelasId): array {
    if($kelasId<=0) return [];
    $st=$pdo->prepare("SELECT rd.*,mk.nama_kategori,mk.jenis_lomba,mk.sistem_pertandingan
                       FROM rundown_detail rd
                       LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                       WHERE rd.master_kelas_id=?
                       ORDER BY COALESCE(rd.hari,1),rd.urutan,rd.id");
    $st->execute([$kelasId]);
    $rows=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
    return array_values(array_filter($rows,static function($r){
        return !isByeMatch($r['atlet_merah']??'',$r['atlet_putih']??'',
                           $r['jenis_lomba']??'',$r['nama_kategori']??'');
    }));
}

function ipV49BuildClassMeta(PDO $pdo,array $rows): array {
    $meta=ipV17BuildDisplayMeta($pdo,$rows);
    $meta=ipV18EnrichDisplayMeta($pdo,$rows,$meta);
    ipV30ApplyReadableGameNumbers($rows,$meta);
    ip5044ApplyFinal($pdo,$rows,$meta);
    return $meta;
}

function ipV49ParticipantFromRow(array $row,array $meta): array {
    $nama=trim((string)($meta['nama_merah']??($row['atlet_merah']??'')));
    $kont=trim((string)($meta['kontingen_merah']??($row['kontingen_merah']??'')));
    if($nama===''||$nama==='-'){
        $nama=trim((string)($row['atlet_putih']??'-'));
        $kont=trim((string)($row['kontingen_putih']??$kont));
    }
    return [
        'key'=>ipV49NormIdentity($nama,$kont),
        'name'=>$nama!==''?$nama:'-',
        'kontingen'=>$kont!==''?$kont:'-',
        'rundown_id'=>(int)($row['id']??0),
        'urutan'=>(int)($row['urutan']??0),
    ];
}


/**
 * V50 — METRIK TIE-BREAK RESMI EMBU
 *
 * Urutan:
 * 1. Total Akhir (score)
 * 2. Jumlah T dari Juri yang DIPAKAI
 * 3. K / Total Juri 1 (Wasit Utama)
 * 4. T / Teknik Juri 1 (Wasit Utama)
 * 5. Keputusan Wasit Utama bila seluruh angka sama.
 */
function ipV50TieMetricsFromDetail($detailJson): array {
    $fallback = [
        'active_t'=>0.0,
        'chief_k'=>0.0,
        'chief_t'=>0.0,
        'active_count'=>0,
    ];

    if (empty($detailJson)) return $fallback;
    $detail = is_array($detailJson) ? $detailJson : json_decode((string)$detailJson,true);
    if (!is_array($detail) || !$detail) return $fallback;

    $rows = [];
    foreach ($detail as $idx=>$dj) {
        if (!is_array($dj)) continue;
        $pos = (int)($dj['juri'] ?? $dj['posisi'] ?? ($idx+1));
        $rows[] = [
            'idx'=>(int)$idx,
            'pos'=>$pos,
            'k'=>embuJudgeKFromDetail($dj),
            't'=>embuJudgeTFromDetail($dj),
            'dianulir'=>!empty($dj['dianulir']),
        ];
    }
    if (!$rows) return $fallback;

    $active = array_values(array_filter($rows,static fn($r)=>empty($r['dianulir'])));

    // Histori defensif: 5 Juri tanpa flag valid -> buang K terendah & tertinggi.
    if (count($rows)===5 && count($active)!==3) {
        $sorted=$rows;
        usort($sorted,static function($a,$b){
            if (abs((float)$a['k']-(float)$b['k'])>0.000001) {
                return ((float)$a['k'] < (float)$b['k']) ? -1 : 1;
            }
            return (int)$a['idx'] <=> (int)$b['idx'];
        });
        $active=array_slice($sorted,1,3);
    }

    // Mode 3 Juri: ketiganya dipakai.
    if (count($rows)===3) $active=$rows;

    $activeT=0.0;
    foreach($active as $r) $activeT+=(float)$r['t'];

    $chief=null;
    foreach($rows as $r) {
        if ((int)$r['pos']===1) { $chief=$r; break; }
    }

    return [
        'active_t'=>$activeT,
        'chief_k'=>$chief ? (float)$chief['k'] : 0.0,
        'chief_t'=>$chief ? (float)$chief['t'] : 0.0,
        'active_count'=>count($active),
    ];
}

function ipV50CompareRanking(array $a,array $b): int {
    $eps=0.0001;
    foreach (['score','active_t','chief_k','chief_t'] as $key) {
        $av=(float)($a[$key] ?? 0);
        $bv=(float)($b[$key] ?? 0);
        if (abs($av-$bv)>$eps) return $av>$bv ? -1 : 1;
    }
    // Seluruh tahap numerik sama: keputusan Wasit Utama diperlukan.
    // Jangan pakai alfabet sebagai kriteria; hanya stabilkan urutan tampilan.
    $au=(int)($a['urutan_tampil'] ?? 0);
    $bu=(int)($b['urutan_tampil'] ?? 0);
    if ($au!==$bu) return $au<=>$bu;
    return strcasecmp((string)($a['name']??''),(string)($b['name']??''));
}

function ipV50FirstDifference(array $a,array $b): array {
    $eps=0.0001;
    $defs=[
        ['key'=>'active_t','type'=>'active_t','label'=>'T 3 JURI'],
        ['key'=>'chief_k','type'=>'chief_k','label'=>'K JURI 1'],
        ['key'=>'chief_t','type'=>'chief_t','label'=>'T JURI 1'],
    ];
    foreach($defs as $d){
        $av=(float)($a[$d['key']]??0);
        $bv=(float)($b[$d['key']]??0);
        if(abs($av-$bv)>$eps){
            return [
                'type'=>$d['type'],
                'label'=>$d['label'],
                'a_value'=>$av,
                'b_value'=>$bv,
                'unresolved'=>false,
            ];
        }
    }
    return [
        'type'=>'chief_decision',
        'label'=>'KEPUTUSAN WASIT UTAMA',
        'a_value'=>null,
        'b_value'=>null,
        'unresolved'=>true,
    ];
}

/**
 * Tambahkan rank + nilai pembeda untuk kelompok yang Total Akhirnya sama.
 * Bila seluruh angka sama, kedua peserta tetap diberi rank yang sama sampai
 * Keputusan Wasit Utama tersedia — tidak diurutkan palsu secara alfabet.
 */
function ipV50ApplyTieBreakDisplay(array &$rows): void {
    if (!$rows) return;
    $eps=0.0001;

    // Ranking kompetisi: full numeric tie mendapat rank sama.
    $lastRank=0;
    foreach($rows as $i=>&$row){
        if($i===0){
            $row['rank']=1;
            $lastRank=1;
        } else {
            $prev=$rows[$i-1];
            $fullSame=
                abs((float)$row['score']-(float)$prev['score'])<=$eps &&
                abs((float)$row['active_t']-(float)$prev['active_t'])<=$eps &&
                abs((float)$row['chief_k']-(float)$prev['chief_k'])<=$eps &&
                abs((float)$row['chief_t']-(float)$prev['chief_t'])<=$eps;
            if($fullSame){
                $row['rank']=$lastRank;
            } else {
                $lastRank=$i+1;
                $row['rank']=$lastRank;
            }
        }
        $row['tiebreak_type']='';
        $row['tiebreak_label']='';
        $row['tiebreak_value']=null;
        $row['tiebreak_text']='';
        $row['tiebreak_unresolved']=false;
    }
    unset($row);

    // Kelompokkan hanya berdasarkan Total Akhir utama.
    $start=0;
    $n=count($rows);
    while($start<$n){
        $end=$start;
        $score=(float)($rows[$start]['score']??0);
        while($end+1<$n && abs((float)($rows[$end+1]['score']??0)-$score)<=$eps){
            $end++;
        }

        if($end>$start){
            for($i=$start;$i<=$end;$i++){
                // Bandingkan dengan pesaing terdekat dalam kelompok score sama.
                $other = ($i<$end) ? $rows[$i+1] : $rows[$i-1];
                $diff=ipV50FirstDifference($rows[$i],$other);

                $rows[$i]['tiebreak_type']=$diff['type'];
                $rows[$i]['tiebreak_label']=$diff['label'];
                $rows[$i]['tiebreak_unresolved']=!empty($diff['unresolved']);

                if($diff['type']==='active_t'){
                    $rows[$i]['tiebreak_value']=(float)$rows[$i]['active_t'];
                } elseif($diff['type']==='chief_k'){
                    $rows[$i]['tiebreak_value']=(float)$rows[$i]['chief_k'];
                } elseif($diff['type']==='chief_t'){
                    $rows[$i]['tiebreak_value']=(float)$rows[$i]['chief_t'];
                } else {
                    $rows[$i]['tiebreak_text']='KEPUTUSAN WASIT UTAMA';
                }
            }
        }
        $start=$end+1;
    }
}

function ipV49OfficialScoreMap(PDO $pdo,array $ids): array {
    $ids=array_values(array_unique(array_filter(array_map('intval',$ids))));
    if(!$ids) return [];
    $ph=implode(',',array_fill(0,count($ids),'?'));
    $st=$pdo->prepare("SELECT peserta_id,sudut,nilai_murni,denda,total_nilai,detail_juri
                       FROM penilaian_embu_disahkan WHERE peserta_id IN ($ph)
                       ORDER BY peserta_id");
    $st->execute($ids);
    $map=[];
    foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r){
        $pid=(int)($r['peserta_id']??0);
        $sd=strtolower(trim((string)($r['sudut']??'merah')));
        if($pid<=0) continue;
        if(!isset($map[$pid])||$sd==='merah'){
            $tie=ipV50TieMetricsFromDetail($r['detail_juri']??'');
            $map[$pid]=[
                'score'=>(float)($r['total_nilai']??0),
                'nilai_murni'=>(float)($r['nilai_murni']??0),
                'denda'=>(float)($r['denda']??0),
                'active_t'=>(float)$tie['active_t'],
                'chief_k'=>(float)$tie['chief_k'],
                'chief_t'=>(float)$tie['chief_t'],
                'active_count'=>(int)$tie['active_count'],
            ];
        }
    }
    return $map;
}

function ipV49ResolveStageContext(PDO $pdo,int $kelasId,int $currentId): array {
    $rows=ipV49LoadClassRows($pdo,$kelasId);
    if(!$rows) return ['eligible'=>false];
    $meta=ipV49BuildClassMeta($pdo,$rows);
    $current=null;
    foreach($rows as $r) if((int)($r['id']??0)===$currentId){$current=$r;break;}
    if(!$current) return ['eligible'=>false];

    $system=(string)($current['sistem_pertandingan']??'');
    $stage=ipV49StageInfo($current,$meta[$currentId]??[],$system);
    $stageRows=[];
    foreach($rows as $r){
        $rid=(int)($r['id']??0);
        $si=ipV49StageInfo($r,$meta[$rid]??[],$system);
        if(($si['key']??'')===($stage['key']??'')) $stageRows[]=$r;
    }
    if(!$stageRows) return ['eligible'=>false];
    usort($stageRows,static function($a,$b){
        $ha=(int)($a['hari']??1);$hb=(int)($b['hari']??1);
        if($ha!==$hb) return $ha<=>$hb;
        $ua=(int)($a['urutan']??0);$ub=(int)($b['urutan']??0);
        if($ua!==$ub) return $ua<=>$ub;
        return (int)($a['id']??0)<=>(int)($b['id']??0);
    });
    $last=end($stageRows);
    $lastId=(int)($last['id']??0);
    return [
        'eligible'=>$currentId>0 && $currentId===$lastId,
        'last_id'=>$lastId,'stage'=>$stage,'stage_rows'=>$stageRows,
        'rows'=>$rows,'meta'=>$meta,'system'=>$system,
        'kategori'=>trim((string)($current['nama_kategori']??'EMBU'))
    ];
}

function ipV49BuildPublishPayload(PDO $pdo,int $kelasId,int $currentId): array {
    $ctx=ipV49ResolveStageContext($pdo,$kelasId,$currentId);
    if(empty($ctx['eligible'])) throw new RuntimeException('Publish hanya tersedia pada peserta terakhir di Game/Pool ini.');
    $rows=$ctx['rows'];$meta=$ctx['meta'];$stage=$ctx['stage'];$system=(string)$ctx['system'];
    foreach($ctx['stage_rows'] as $rFinalV5044){if(ip5044Slot($rFinalV5044)&&!empty($meta[(int)$rFinalV5044['id']]['drawing_issue']))throw new RuntimeException('Identitas FINAL belum terverifikasi; periksa partai #'.(int)$rFinalV5044['urutan']);}
    $scores=ipV49OfficialScoreMap($pdo,array_map(static fn($r)=>(int)($r['id']??0),$rows));

    $single=function(array $stageRows) use($meta,$scores){
        $out=[];
        foreach($stageRows as $r){
            $rid=(int)$r['id']; $p=ipV49ParticipantFromRow($r,$meta[$rid]??[]);
            if(!isset($scores[$rid])) throw new RuntimeException('Nilai belum disahkan: '.$p['name']);
            $sc=$scores[$rid];
            $out[]=['key'=>$p['key'],'name'=>$p['name'],'kontingen'=>$p['kontingen'],
                    'urutan_tampil'=>$p['urutan'],'score'=>(float)$sc['score'],
                    'nilai_murni'=>(float)$sc['nilai_murni'],'denda'=>(float)$sc['denda'],
                    'active_t'=>(float)($sc['active_t']??0),
                    'chief_k'=>(float)($sc['chief_k']??0),
                    'chief_t'=>(float)($sc['chief_t']??0)];
        }
        usort($out,'ipV50CompareRanking');
        ipV50ApplyTieBreakDisplay($out);
        return $out;
    };

    $kind=(string)($stage['kind']??'single'); $ranking=[]; $title=''; $subtitle=''; $columns='score';
    if($kind==='game2'){
        $g1=[];$g2=[];
        foreach($rows as $r){
            $rid=(int)$r['id'];$si=ipV49StageInfo($r,$meta[$rid]??[],$system);
            if(($si['key']??'')==='GAME_1')$g1[]=$r;
            if(($si['key']??'')==='GAME_2')$g2[]=$r;
        }
        $m1=[];
        foreach($g1 as $r){
            $rid=(int)$r['id'];$p=ipV49ParticipantFromRow($r,$meta[$rid]??[]);
            if(!isset($scores[$rid]))throw new RuntimeException('Nilai Game 1 belum lengkap: '.$p['name']);
            $m1[$p['key']]=[
                'p'=>$p,
                'score'=>(float)$scores[$rid]['score'],
                'active_t'=>(float)($scores[$rid]['active_t']??0),
                'chief_k'=>(float)($scores[$rid]['chief_k']??0),
                'chief_t'=>(float)($scores[$rid]['chief_t']??0),
            ];
        }
        foreach($g2 as $r){
            $rid=(int)$r['id'];$p=ipV49ParticipantFromRow($r,$meta[$rid]??[]);
            if(!isset($scores[$rid]))throw new RuntimeException('Nilai Game 2 belum lengkap: '.$p['name']);
            if(!isset($m1[$p['key']]))throw new RuntimeException('Data Game 1 tidak ditemukan untuk: '.$p['name']);
            $a=(float)$m1[$p['key']]['score'];$b=(float)$scores[$rid]['score'];
            $ranking[]=[
                'key'=>$p['key'],'name'=>$p['name'],'kontingen'=>$p['kontingen'],
                'urutan_tampil'=>$p['urutan'],'game1'=>$a,'game2'=>$b,'score'=>$a+$b,
                // Ranking akhir G1+G2 memakai akumulasi metrik tie-break yang sama.
                'active_t'=>(float)$m1[$p['key']]['active_t']+(float)($scores[$rid]['active_t']??0),
                'chief_k'=>(float)$m1[$p['key']]['chief_k']+(float)($scores[$rid]['chief_k']??0),
                'chief_t'=>(float)$m1[$p['key']]['chief_t']+(float)($scores[$rid]['chief_t']??0),
            ];
        }
        usort($ranking,'ipV50CompareRanking');
        ipV50ApplyTieBreakDisplay($ranking);
        $title='PERINGKAT AKHIR';$subtitle='REKAP GAME 1 + GAME 2';$columns='game12';
    }else{
        $ranking=$single($ctx['stage_rows']);
        if($kind==='pool'){ $title='PERINGKAT '.strtoupper((string)$stage['label']);$subtitle='HASIL RESMI PENYISIHAN';}
        elseif($kind==='game1'){ $title='PERINGKAT GAME 1';$subtitle='HASIL RESMI GAME 1';}
        elseif($kind==='final'){ $title='PEMENANG';$subtitle='HASIL AKHIR FINAL';}
        else{ $title='PEMENANG';$subtitle='HASIL AKHIR';}
    }
    return [
        'kelas_id'=>$kelasId,'kategori'=>(string)$ctx['kategori'],
        'stage_key'=>(string)$stage['key'],'stage_label'=>(string)$stage['label'],
        'publish_type'=>(string)$stage['publish_type'],'title'=>$title,'subtitle'=>$subtitle,
        'columns'=>$columns,'ranking'=>$ranking,'participant_count'=>count($ranking),
        'published_at'=>date('Y-m-d H:i:s')
    ];
}

// ============================================================================
// V18 - AUTHORITATIVE IDENTITAS PESERTA
// ----------------------------------------------------------------------------
// Resolver ini mengikuti sumber yang sudah terbukti pada layar_tv.php:
// hasil_drawing / pemetaan_by_name -> atlet -> kontingen.
// Mendukung placeholder PASANGAN #ID yang dapat menunjuk pbn.id ATAU hasil_drawing.id.
// Read-only: tidak mengubah drawing/rundown/nilai.
// ============================================================================
function ipV18ResolvePairIdentity(PDO $pdo, int $kelasId, string $rawValue, string $kategori = ''): array {
    $ph = ipV17Placeholder($rawValue);
    $id = (int)($ph['id'] ?? 0);
    if ($id <= 0 || strtoupper((string)($ph['type'] ?? '')) !== 'PASANGAN') return [];

    // V19: sumber peserta authoritative V58 adalah pendaftaran_atlet.
    // Placeholder PASANGAN #ID pada rundown lama dapat menunjuk pendaftaran_atlet.id,
    // bukan hanya pemetaan_by_name.id / hasil_drawing.id. Coba sumber utama ini lebih dulu.
    try {
        $stPaSeed = $pdo->prepare("SELECT pa.id AS pa_id, COALESCE(pa.kelas_id,0) AS kelas_id, COALESCE(pa.nama_kategori,'') AS nama_kategori,
                                         a.id AS atlet_id,a.nama_lengkap,a.foto_atlet,a.kontingen_id,
                                         k.nama_kontingen,k.logo_kontingen
                                  FROM pendaftaran_atlet pa
                                  JOIN atlet a ON a.id=pa.atlet_id
                                  LEFT JOIN kontingen k ON k.id=a.kontingen_id
                                  WHERE pa.id=? LIMIT 1");
        $stPaSeed->execute([$id]);
        $paSeed = $stPaSeed->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($paSeed) {
            $cid = (int)($paSeed['kontingen_id'] ?? 0);
            $paClass = (int)($paSeed['kelas_id'] ?? 0);
            $paKat = trim((string)($paSeed['nama_kategori'] ?? ''));
            $members = [];
            if ($cid > 0) {
                try {
                    if ($paClass > 0) {
                        $stPaPair = $pdo->prepare("SELECT pa.id AS pa_id,a.id AS atlet_id,a.nama_lengkap,a.foto_atlet
                                                   FROM pendaftaran_atlet pa
                                                   JOIN atlet a ON a.id=pa.atlet_id
                                                   WHERE pa.kelas_id=? AND a.kontingen_id=?
                                                   ORDER BY pa.id ASC");
                        $stPaPair->execute([$paClass,$cid]);
                    } elseif ($paKat !== '') {
                        $stPaPair = $pdo->prepare("SELECT pa.id AS pa_id,a.id AS atlet_id,a.nama_lengkap,a.foto_atlet
                                                   FROM pendaftaran_atlet pa
                                                   JOIN atlet a ON a.id=pa.atlet_id
                                                   WHERE LOWER(TRIM(COALESCE(pa.nama_kategori,'')))=LOWER(TRIM(?))
                                                     AND a.kontingen_id=?
                                                   ORDER BY pa.id ASC");
                        $stPaPair->execute([$paKat,$cid]);
                    } else {
                        $stPaPair = null;
                    }
                    if ($stPaPair) $members = $stPaPair->fetchAll(PDO::FETCH_ASSOC) ?: [];
                } catch (Throwable $e) {}
            }

            $ix = -1;
            foreach ($members as $i=>$m) {
                if ((int)($m['pa_id'] ?? 0) === $id) { $ix=$i; break; }
            }
            if ($ix >= 0) {
                $start = intdiv($ix,2)*2;
                $a1 = $members[$start] ?? null;
                $a2 = $members[$start+1] ?? null;
                if ($a1) {
                    $n1 = trim((string)($a1['nama_lengkap'] ?? ''));
                    $n2 = $a2 ? trim((string)($a2['nama_lengkap'] ?? '')) : '';
                    $label = $n1 . ($n2 !== '' ? ' & ' . $n2 : '');
                    if ($label !== '') {
                        return [
                            'name'=>$label,
                            'kontingen'=>trim((string)($paSeed['nama_kontingen'] ?? '')),
                            'foto_1'=>trim((string)($a1['foto_atlet'] ?? '')),
                            'foto_2'=>$a2 ? trim((string)($a2['foto_atlet'] ?? '')) : '',
                            'logo'=>trim((string)($paSeed['logo_kontingen'] ?? ''))
                        ];
                    }
                }
            }
        }
    } catch (Throwable $e) {}

    $seedPbnId = 0;
    $atlet2Id = 0;

    // Kemungkinan 1: placeholder langsung menunjuk pemetaan_by_name.id.
    try {
        $st = $pdo->prepare("SELECT id FROM pemetaan_by_name WHERE id=? LIMIT 1");
        $st->execute([$id]);
        $seedPbnId = (int)($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {}

    // Kemungkinan 2: placeholder menunjuk hasil_drawing.id.
    if ($seedPbnId <= 0) {
        try {
            $st = $pdo->prepare("SELECT peserta_id, atlet_2_id FROM hasil_drawing WHERE id=? AND kelas_id=? LIMIT 1");
            $st->execute([$id, $kelasId]);
            if ($hd = $st->fetch(PDO::FETCH_ASSOC)) {
                $seedPbnId = (int)($hd['peserta_id'] ?? 0);
                $atlet2Id = (int)($hd['atlet_2_id'] ?? 0);
            }
        } catch (Throwable $e) {}
    }

    if ($seedPbnId <= 0) return [];

    $seed = null;
    try {
        $st = $pdo->prepare("SELECT pbn.id AS pbn_id,pbn.kategori_tanding,a.id AS atlet_id,a.nama_lengkap,a.foto_atlet,
                                    a.kontingen_id,k.nama_kontingen,k.logo_kontingen
                             FROM pemetaan_by_name pbn
                             JOIN atlet a ON a.id=pbn.atlet_id
                             LEFT JOIN kontingen k ON k.id=a.kontingen_id
                             WHERE pbn.id=? LIMIT 1");
        $st->execute([$seedPbnId]);
        $seed = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {}
    if (!$seed) return [];

    $n1 = trim((string)($seed['nama_lengkap'] ?? ''));
    $f1 = trim((string)($seed['foto_atlet'] ?? ''));
    $kont = trim((string)($seed['nama_kontingen'] ?? ''));
    $logo = trim((string)($seed['logo_kontingen'] ?? ''));
    $cid = (int)($seed['kontingen_id'] ?? 0);
    $kat = trim((string)($seed['kategori_tanding'] ?? $kategori));
    $n2 = '';
    $f2 = '';

    // Bila hasil_drawing sudah menyimpan atlet_2_id, ini sumber paling presisi.
    if ($atlet2Id > 0) {
        try {
            $st = $pdo->prepare("SELECT nama_lengkap,foto_atlet FROM atlet WHERE id=? LIMIT 1");
            $st->execute([$atlet2Id]);
            if ($a2 = $st->fetch(PDO::FETCH_ASSOC)) {
                $n2 = trim((string)($a2['nama_lengkap'] ?? ''));
                $f2 = trim((string)($a2['foto_atlet'] ?? ''));
            }
        } catch (Throwable $e) {}
    }

    // Fallback pairing Drawing: dua mapping berurutan pada kategori + kontingen yang sama.
    if ($n2 === '' && $cid > 0 && $kat !== '') {
        try {
            $st = $pdo->prepare("SELECT pbn.id AS pbn_id,a.id AS atlet_id,a.nama_lengkap,a.foto_atlet
                                 FROM pemetaan_by_name pbn
                                 JOIN atlet a ON a.id=pbn.atlet_id
                                 WHERE a.kontingen_id=?
                                   AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?))
                                 ORDER BY pbn.id ASC");
            $st->execute([$cid,$kat]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $ix = -1;
            foreach ($rows as $i=>$r) if ((int)($r['pbn_id']??0)===$seedPbnId) { $ix=$i; break; }
            if ($ix >= 0) {
                $start = intdiv($ix,2)*2;
                $a = $rows[$start] ?? null;
                $b = $rows[$start+1] ?? null;
                if ($a) { $n1=trim((string)($a['nama_lengkap']??$n1)); $f1=trim((string)($a['foto_atlet']??$f1)); }
                if ($b) { $n2=trim((string)($b['nama_lengkap']??'')); $f2=trim((string)($b['foto_atlet']??'')); }
            }
        } catch (Throwable $e) {}
    }

    $label = $n1;
    if ($n2 !== '') $label .= ' & ' . $n2;
    if ($label === '') return [];
    return ['name'=>$label,'kontingen'=>$kont,'foto_1'=>$f1,'foto_2'=>$f2,'logo'=>$logo];
}


// V20 — authoritative pair resolver untuk rundown yang sudah menyimpan NAMA ATLET PERTAMA.
// Prioritas hasil_drawing karena di sanalah pasangan final drawing disimpan sebagai peserta_id + atlet_2_id.
function ipV20ResolvePairFromRow(PDO $pdo, array $row, string $rawValue): array {
    $kelasId=(int)($row['master_kelas_id']??0);
    $kategori=trim((string)($row['nama_kategori']??''));
    $katLower=function_exists('mb_strtolower')?mb_strtolower($kategori,'UTF-8'):strtolower($kategori);
    if($kelasId<=0 || strpos($katLower,'berpasangan')===false) return [];
    $raw=trim($rawValue);
    $rawClean=preg_replace('/\s*\([^)]*\)\s*$/u','',$raw)??$raw;
    $rawClean=preg_replace('/\s+/u',' ',trim($rawClean))??trim($rawClean);
    $placeholderId=0;
    if(preg_match('/\b(?:PASANGAN|PESERTA|ATLET)\s*#\s*(\d+)\b/i',$raw,$m)) $placeholderId=(int)$m[1];
    try {
        $st=$pdo->prepare("SELECT hd.id,hd.peserta_id,hd.atlet_2_id,
                                  apa.id AS pa_atlet_id,apa.nama_lengkap AS pa_nama,apa.foto_atlet AS pa_foto,apa.kontingen_id AS pa_kont_id,
                                  apb.id AS pbn_atlet_id,apb.nama_lengkap AS pbn_nama,apb.foto_atlet AS pbn_foto,apb.kontingen_id AS pbn_kont_id,
                                  aid.id AS direct_atlet_id,aid.nama_lengkap AS direct_nama,aid.foto_atlet AS direct_foto,aid.kontingen_id AS direct_kont_id,
                                  a2.nama_lengkap AS nama_2,a2.foto_atlet AS foto_2,
                                  k1.nama_kontingen,k1.logo_kontingen
                           FROM hasil_drawing hd
                           LEFT JOIN pendaftaran_atlet pa ON pa.id=hd.peserta_id
                           LEFT JOIN atlet apa ON apa.id=pa.atlet_id
                           LEFT JOIN pemetaan_by_name pbn ON pbn.id=hd.peserta_id
                           LEFT JOIN atlet apb ON apb.id=pbn.atlet_id
                           LEFT JOIN atlet aid ON aid.id=hd.peserta_id
                           LEFT JOIN atlet a2 ON a2.id=hd.atlet_2_id
                           LEFT JOIN kontingen k1 ON k1.id=COALESCE(apa.kontingen_id,apb.kontingen_id,aid.kontingen_id)
                           WHERE hd.kelas_id=?
                           ORDER BY hd.nomor_undian ASC,hd.id ASC");
        $st->execute([$kelasId]);
        foreach($st->fetchAll(PDO::FETCH_ASSOC)?:[] as $hd) {
            $n1='';$f1='';
            foreach([['pa_nama','pa_foto'],['pbn_nama','pbn_foto'],['direct_nama','direct_foto']] as $ff){
                $vv=trim((string)($hd[$ff[0]]??'')); if($vv!==''){$n1=$vv;$f1=trim((string)($hd[$ff[1]]??''));break;}
            }
            $match=false;
            if($placeholderId>0 && ($placeholderId===(int)($hd['id']??0) || $placeholderId===(int)($hd['peserta_id']??0))) $match=true;
            if(!$match && $rawClean!=='' && !preg_match('/^(?:Pemenang|Kalah|Loser)\s+G-/i',$rawClean)) {
                $cmp=preg_replace('/\s+/u',' ',trim((string)$n1))??trim((string)$n1);
                if($cmp!=='' && strcasecmp($cmp,$rawClean)===0) $match=true;
            }
            if(!$match) continue;
            $n2=trim((string)($hd['nama_2']??''));
            $f2=trim((string)($hd['foto_2']??''));
            if($n1!=='' && $n2!=='') return [
                'name'=>$n1.' & '.$n2,
                'kontingen'=>trim((string)($hd['nama_kontingen']??'')),
                'foto_1'=>$f1,'foto_2'=>$f2,
                'logo'=>trim((string)($hd['logo_kontingen']??''))
            ];
        }
    } catch(Throwable $e) {}
    // Fallback lama untuk placeholder / data yang belum punya atlet_2_id.
    return ipV18ResolvePairIdentity($pdo,$kelasId,$raw,$kategori);
}


// V11 EXACT DRAWING PAIR RESOLVER
// Meniru algoritma drawing_bagan V58: sumber utama pendaftaran_atlet, fallback pemetaan_by_name,
// group per kontingen lalu pasangan dua-dua sesuai urutan sumber Drawing.
function ipV11PairData(PDO $pdo, array $row, string $raw): array {
    $kategori = trim((string)($row['nama_kategori'] ?? ''));
    $kelasId = (int)($row['master_kelas_id'] ?? 0);
    $k = function_exists('mb_strtolower') ? mb_strtolower($kategori,'UTF-8') : strtolower($kategori);
    if ($kelasId <= 0 || (strpos($k,'berpasangan')===false && strpos($k,'pasangan')===false) || strpos($k,'beregu')!==false) return [];

    $raw0 = trim($raw);
    $rawClean = preg_replace('/\\s*\\([^)]*\\)\\s*$/u','',$raw0) ?? $raw0;
    $rawClean = preg_replace('/\\s+/u',' ',trim($rawClean)) ?? trim($rawClean);
    $placeholderId = 0;
    if (preg_match('/\\b(?:PASANGAN|PESERTA|ATLET)\\s*#\\s*(\\d+)\\b/i',$raw0,$m)) $placeholderId=(int)$m[1];

    // peserta_id resmi dari hasil drawing bila raw/placeholder dapat dipetakan.
    $drawingPid = 0;
    try {
        $st=$pdo->prepare("SELECT id,peserta_id FROM hasil_drawing WHERE kelas_id=? ORDER BY nomor_undian ASC,id ASC");
        $st->execute([$kelasId]);
        foreach($st->fetchAll(PDO::FETCH_ASSOC)?:[] as $hd){
            $pid=(int)($hd['peserta_id']??0);
            if($placeholderId>0 && ($placeholderId===(int)($hd['id']??0) || $placeholderId===$pid)){ $drawingPid=$pid; break; }
            if($rawClean!=='' && $drawingPid===0){
                foreach ([
                    "SELECT a.nama_lengkap FROM pendaftaran_atlet x JOIN atlet a ON a.id=x.atlet_id WHERE x.id=? LIMIT 1",
                    "SELECT a.nama_lengkap FROM pemetaan_by_name x JOIN atlet a ON a.id=x.atlet_id WHERE x.id=? LIMIT 1",
                    "SELECT nama_lengkap FROM atlet WHERE id=? LIMIT 1"
                ] as $sql){
                    try { $q=$pdo->prepare($sql);$q->execute([$pid]);$n=trim((string)($q->fetchColumn()?:'')); if($n!=='' && strcasecmp($n,$rawClean)===0){$drawingPid=$pid;break 2;} } catch(Throwable $e) {}
                }
            }
        }
    } catch(Throwable $e) {}

    $sources = ['pa','pbn'];
    foreach ($sources as $src) {
        try {
            if ($src==='pa') {
                $sql="SELECT pa.id AS mapping_id,COALESCE(pa.kelas_id,0) AS kelas_id,COALESCE(pa.nama_kategori,'') AS kategori_tanding,
                             pa.atlet_id,a.kontingen_id,a.nama_lengkap,a.foto_atlet,k.nama_kontingen,k.logo_kontingen
                      FROM pendaftaran_atlet pa
                      JOIN atlet a ON a.id=pa.atlet_id
                      LEFT JOIN kontingen k ON k.id=a.kontingen_id
                      WHERE pa.atlet_id IS NOT NULL AND pa.atlet_id>0
                        AND (pa.kelas_id=? OR LOWER(TRIM(COALESCE(pa.nama_kategori,'')))=LOWER(TRIM(?)))
                      ORDER BY k.nama_kontingen ASC,a.nama_lengkap ASC,pa.id ASC";
                $q=$pdo->prepare($sql); $q->execute([$kelasId,$kategori]);
            } else {
                $sql="SELECT pbn.id AS mapping_id,COALESCE(pbn.kelas_id,0) AS kelas_id,COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,
                             pbn.atlet_id,COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id) AS kontingen_id,
                             a.nama_lengkap,a.foto_atlet,k.nama_kontingen,k.logo_kontingen
                      FROM pemetaan_by_name pbn
                      JOIN atlet a ON a.id=pbn.atlet_id
                      LEFT JOIN kontingen k ON k.id=COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id)
                      WHERE pbn.atlet_id IS NOT NULL AND pbn.atlet_id>0
                        AND (COALESCE(pbn.kelas_id,0)=? OR LOWER(TRIM(COALESCE(pbn.kategori_tanding,'')))=LOWER(TRIM(?)))
                      ORDER BY k.nama_kontingen ASC,pbn.id ASC";
                $q=$pdo->prepare($sql); $q->execute([$kelasId,$kategori]);
            }
            $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            if(!$rows) continue;

            // de-duplicate atlet seperti drawingLoadMappingRowsV58.
            $seen=[];$uniq=[];
            foreach($rows as $r){$aid=(int)($r['atlet_id']??0);if($aid<=0||isset($seen[$aid]))continue;$seen[$aid]=1;$uniq[]=$r;}
            if(!$uniq) continue;

            $groups=[];
            foreach($uniq as $r){$cid=(int)($r['kontingen_id']??0);$cn=trim((string)($r['nama_kontingen']??''));$gk=$cid>0?'ID'.$cid:'N'.strtoupper($cn);$groups[$gk][]=$r;}

            foreach($groups as $gr){
                for($i=0;$i<count($gr);$i+=2){
                    $a=$gr[$i]??null; $b=$gr[$i+1]??null; if(!$a) continue;
                    $mapId=(int)($a['mapping_id']??0);
                    $n1=trim((string)($a['nama_lengkap']??'')); $n2=trim((string)($b['nama_lengkap']??''));
                    $match=false;
                    if($drawingPid>0 && $mapId===$drawingPid) $match=true;
                    if(!$match && $placeholderId>0 && $mapId===$placeholderId) $match=true;
                    if(!$match && $rawClean!=='' && ($n1!=='' && strcasecmp($n1,$rawClean)===0 || $n2!=='' && strcasecmp($n2,$rawClean)===0)) $match=true;
                    if(!$match) continue;

                    // pertahankan atlet yang sedang disebut rundown sebagai nama pertama bila diketahui.
                    if($rawClean!=='' && $n2!=='' && strcasecmp($n2,$rawClean)===0){$tmp=$a;$a=$b;$b=$tmp;$n1=trim((string)$a['nama_lengkap']);$n2=trim((string)$b['nama_lengkap']);}
                    $name=$n1; if($n2!=='') $name .= ' & '.$n2;
                    return [
                        'name'=>$name,
                        'name_1'=>$n1,
                        'name_2'=>$n2,
                        'kontingen'=>trim((string)($a['nama_kontingen']??$b['nama_kontingen']??'')),
                        'foto_1'=>trim((string)($a['foto_atlet']??'')),
                        'foto_2'=>trim((string)($b['foto_atlet']??'')),
                        'logo'=>trim((string)($a['logo_kontingen']??$b['logo_kontingen']??'')),
                        'source'=>$src
                    ];
                }
            }
            // Sama seperti Drawing: bila sumber utama pendaftaran menemukan data kelas, jangan campur dengan fallback.
            if($src==='pa' && $uniq) break;
        } catch(Throwable $e) {}
    }
    return [];
}


// INPUT V23 — placeholder PASANGAN #ID authoritative dari pendaftaran_atlet; pairing via nama_komposisi.
function ipV22TvPairData(PDO $pdo, array $row, string $raw, string $kontingen=''): array {
    $kategori = trim((string)($row['nama_kategori'] ?? ''));
    $kLower = function_exists('mb_strtolower') ? mb_strtolower($kategori,'UTF-8') : strtolower($kategori);
    if ((strpos($kLower,'berpasangan')===false && strpos($kLower,'pasangan')===false) || strpos($kLower,'beregu')!==false) return [];

    $norm = static function(string $v): string {
        $v = function_exists('mb_strtolower') ? mb_strtolower(trim($v),'UTF-8') : strtolower(trim($v));
        $v = preg_replace('/\\s+/u',' ',$v) ?? $v;
        return preg_replace('/[^\\p{L}\\p{N}]+/u','',$v) ?? $v;
    };
    $clean = static function(string $v): string {
        $v = preg_replace('/\\s*\\([^)]*\\)\\s*$/u','',trim($v)) ?? trim($v);
        $parts = preg_split('/\\s*(?:\\/|,|&|\\bdan\\b)\\s*/iu',$v,-1,PREG_SPLIT_NO_EMPTY);
        return trim((string)($parts[0] ?? $v));
    };

    $raw0 = trim($raw);
    $firstName = $clean($raw0);
    $firstAthleteId = 0;
    $kontId = 0; $kontName = ''; $logo='';
    $placeholderId = 0;

    // V23 AUTHORITATIVE PLACEHOLDER:
    // PASANGAN #xxx pada rundown berasal dari pendaftaran_atlet.id.
    // Karena ID antar tabel dapat bentrok, JANGAN pernah menafsirkannya sebagai
    // pemetaan_by_name.id sebelum pendaftaran_atlet diperiksa. Identitas placeholder
    // juga HARUS mengalahkan kontingen legacy/stale yang sudah tertulis di rundown.
    if (preg_match('/\\b(?:PASANGAN|PESERTA|ATLET)\\s*#\\s*(\\d+)\\b/i',$raw0,$m)) {
        $placeholderId=(int)$m[1];
        try {
            $q=$pdo->prepare("SELECT pa.id,pa.atlet_id,pa.kelas_id,COALESCE(pa.nama_kategori,'') AS nama_kategori,
                                     a.nama_lengkap,a.kontingen_id,k.nama_kontingen,k.logo_kontingen
                              FROM pendaftaran_atlet pa
                              JOIN atlet a ON a.id=pa.atlet_id
                              LEFT JOIN kontingen k ON k.id=a.kontingen_id
                              WHERE pa.id=? LIMIT 1");
            $q->execute([$placeholderId]);
            if($r=$q->fetch(PDO::FETCH_ASSOC)){
                $firstAthleteId=(int)($r['atlet_id']??0);
                $firstName=trim((string)($r['nama_lengkap']??''));
                $kontId=(int)($r['kontingen_id']??0);
                $kontName=trim((string)($r['nama_kontingen']??''));
                $logo=trim((string)($r['logo_kontingen']??''));
            }
        } catch(Throwable $e) {}
    }

    // Bila bukan placeholder / placeholder tidak ditemukan, baru percaya kontingen rundown.
    if ($kontId<=0) {
        $kontName = trim($kontingen);
        if ($kontName!=='' && $kontName!=='-') {
            try {
                $q=$pdo->prepare("SELECT id,nama_kontingen,logo_kontingen FROM kontingen WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?)) LIMIT 1");
                $q->execute([$kontName]);
                if($r=$q->fetch(PDO::FETCH_ASSOC)){ $kontId=(int)$r['id'];$kontName=trim((string)$r['nama_kontingen']);$logo=trim((string)($r['logo_kontingen']??'')); }
            } catch(Throwable $e) {}
        }
    }

    // Jika nama adalah atlet biasa, temukan master atlet/kontingen.
    if ($kontId<=0 && $firstName!=='' && $firstName!=='-') {
        try {
            $q=$pdo->prepare("SELECT a.id AS atlet_id,a.kontingen_id,k.nama_kontingen,k.logo_kontingen FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?)) LIMIT 1");
            $q->execute([$firstName]);
            if($r=$q->fetch(PDO::FETCH_ASSOC)){ $firstAthleteId=(int)($r['atlet_id']??0);$kontId=(int)$r['kontingen_id'];$kontName=trim((string)$r['nama_kontingen']);$logo=trim((string)($r['logo_kontingen']??'')); }
        } catch(Throwable $e) {}
    }
    if ($kontId<=0) return [];

    $kategoriKey=$norm($kategori);

    // V23: bila atlet pertama diketahui, cari komposisi By Name miliknya pada kategori ini.
    // Ini sumber paling kuat untuk pasangan karena dua anggota berbagi nama_komposisi yang sama.
    if ($firstAthleteId>0) {
        try {
            $q=$pdo->prepare("SELECT pbn.id,pbn.kontingen_id,pbn.kategori_tanding,pbn.atlet_id,
                                     COALESCE(pbn.nama_komposisi,'') AS nama_komposisi
                              FROM pemetaan_by_name pbn
                              WHERE pbn.atlet_id=?
                              ORDER BY pbn.id ASC");
            $q->execute([$firstAthleteId]);
            $anchor=null;
            foreach($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $r){
                if($kategoriKey!=='' && $norm((string)($r['kategori_tanding']??''))!==$kategoriKey) continue;
                if((int)($r['kontingen_id']??0)>0 && (int)$r['kontingen_id']!==$kontId) continue;
                if(trim((string)($r['nama_komposisi']??''))==='') continue;
                $anchor=$r; break;
            }
            if($anchor){
                $q2=$pdo->prepare("SELECT pbn.id,pbn.atlet_id,a.nama_lengkap,a.foto_atlet
                                   FROM pemetaan_by_name pbn
                                   JOIN atlet a ON a.id=pbn.atlet_id
                                   WHERE pbn.kontingen_id=?
                                     AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?))
                                     AND COALESCE(pbn.nama_komposisi,'')=?
                                   ORDER BY pbn.id ASC");
                $q2->execute([$kontId,(string)$anchor['kategori_tanding'],(string)$anchor['nama_komposisi']]);
                $members=$q2->fetchAll(PDO::FETCH_ASSOC)?:[];
                $uniq=[];$rows=[];
                foreach($members as $r){$aid=(int)($r['atlet_id']??0);if($aid<=0||isset($uniq[$aid]))continue;$uniq[$aid]=1;$rows[]=$r;}
                if(count($rows)>=2){
                    // Pastikan atlet placeholder menjadi nama pertama.
                    usort($rows,function($a,$b) use($firstAthleteId){
                        $aa=((int)($a['atlet_id']??0)===$firstAthleteId)?0:1;
                        $bb=((int)($b['atlet_id']??0)===$firstAthleteId)?0:1;
                        if($aa!==$bb)return $aa<=>$bb;
                        return ((int)($a['id']??0))<=>((int)($b['id']??0));
                    });
                    $a=$rows[0];$b=$rows[1];
                    $n1=trim((string)($a['nama_lengkap']??''));$n2=trim((string)($b['nama_lengkap']??''));
                    if($n1!==''&&$n2!==''){
                        return [
                            'name'=>$n1.' & '.$n2,'name_1'=>$n1,'name_2'=>$n2,
                            'kontingen'=>$kontName,'foto_1'=>trim((string)($a['foto_atlet']??'')),
                            'foto_2'=>trim((string)($b['foto_atlet']??'')),'logo'=>$logo,
                            'atlet_id_1'=>(int)($a['atlet_id']??0),'atlet_id_2'=>(int)($b['atlet_id']??0),
                            'source'=>'pbn_nama_komposisi_authoritative','placeholder_id'=>$placeholderId
                        ];
                    }
                }
            }
        } catch(Throwable $e) {}
    }

    // Fallback kompatibilitas untuk data legacy yang belum memiliki nama_komposisi.
    // Kontingen tetap berasal dari placeholder/master, bukan dari rundown stale.
    $sources=[
        ['pbn', "SELECT x.id AS mapping_id,x.atlet_id,x.kategori_tanding AS kategori,a.nama_lengkap,a.foto_atlet FROM pemetaan_by_name x JOIN atlet a ON a.id=x.atlet_id WHERE a.kontingen_id=? ORDER BY x.id ASC"],
        ['pa',  "SELECT x.id AS mapping_id,x.atlet_id,COALESCE(x.nama_kategori,'') AS kategori,a.nama_lengkap,a.foto_atlet FROM pendaftaran_atlet x JOIN atlet a ON a.id=x.atlet_id WHERE a.kontingen_id=? ORDER BY x.id ASC"]
    ];
    foreach($sources as [$src,$sql]) {
        try {
            $q=$pdo->prepare($sql);$q->execute([$kontId]);$all=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            $rows=[];$seen=[];
            foreach($all as $r){
                if($kategoriKey!=='' && $norm((string)($r['kategori']??''))!==$kategoriKey) continue;
                $aid=(int)($r['atlet_id']??0); if($aid<=0||isset($seen[$aid]))continue; $seen[$aid]=1;$rows[]=$r;
            }
            if(count($rows)<2) continue;
            $idx=-1;
            if($firstAthleteId>0){foreach($rows as $i=>$r){if((int)($r['atlet_id']??0)===$firstAthleteId){$idx=$i;break;}}}
            if($idx<0 && $firstName!=='' && $firstName!=='-'){
                $fk=$norm($firstName);foreach($rows as $i=>$r){if($norm((string)($r['nama_lengkap']??''))===$fk){$idx=$i;break;}}
            }
            $start=$idx>=0 ? intdiv($idx,2)*2 : 0;
            $a=$rows[$start]??null; $b=$rows[$start+1]??null;
            if(!$a||!$b)continue;
            if($idx>=0 && $idx===$start+1){$tmp=$a;$a=$b;$b=$tmp;}
            $n1=trim((string)($a['nama_lengkap']??''));$n2=trim((string)($b['nama_lengkap']??''));
            if($n1===''||$n2==='')continue;
            return [
                'name'=>$n1.' & '.$n2,'name_1'=>$n1,'name_2'=>$n2,
                'kontingen'=>$kontName,'foto_1'=>trim((string)($a['foto_atlet']??'')),
                'foto_2'=>trim((string)($b['foto_atlet']??'')),'logo'=>$logo,
                'source'=>$src.'_legacy_fallback','placeholder_id'=>$placeholderId
            ];
        } catch(Throwable $e) {}
    }
    return [];
}


// INPUT V24 — ambil foto terbaik berdasarkan ID atlet, tidak bergantung hanya pada kolom foto_atlet.
function ipV24BestPhotoByAthleteId(PDO $pdo, int $athleteId): string {
    if ($athleteId <= 0) return '';
    static $photoCol = null;
    static $checked = false;
    if (!$checked) {
        $checked = true;
        foreach (['foto_atlet','foto','pas_foto','pasfoto','foto_profil','image','photo','file_foto','ktp_foto'] as $col) {
            try {
                $st=$pdo->query("SHOW COLUMNS FROM atlet LIKE " . $pdo->quote($col));
                if ($st && $st->fetch(PDO::FETCH_ASSOC)) { $photoCol=$col; break; }
            } catch (Throwable $e) {}
        }
    }
    if (!$photoCol) return '';
    try {
        $q=$pdo->prepare("SELECT `$photoCol` FROM atlet WHERE id=? LIMIT 1");
        $q->execute([$athleteId]);
        return trim((string)($q->fetchColumn() ?: ''));
    } catch (Throwable $e) {
        return '';
    }
}


function ipV18EnrichDisplayMeta(PDO $pdo, array $rows, array $meta): array {
    foreach ($rows as $row) {
        $rid=(int)($row['id']??0); $kid=(int)($row['master_kelas_id']??0);
        if ($rid<=0 || $kid<=0) continue;
        $kat=(string)($row['nama_kategori']??'');
        $katLower=function_exists('mb_strtolower')?mb_strtolower($kat,'UTF-8'):strtolower($kat);
        $isPair=(strpos($katLower,'berpasangan')!==false || strpos($katLower,'pasangan')!==false) && strpos($katLower,'beregu')===false;
        foreach ([['side'=>'merah','field'=>'atlet_merah'],['side'=>'putih','field'=>'atlet_putih']] as $cfg) {
            $side=$cfg['side']; $raw=trim((string)($row[$cfg['field']]??''));
            if($raw===''||$raw==='-') continue;
            $current=trim((string)($meta[$rid]['nama_'.$side]??$raw));
            $hasPlaceholder=(int)(ipV17Placeholder($current)['id']??0)>0 || (int)(ipV17Placeholder($raw)['id']??0)>0;

            // V50.32 FAST OPEN:
            // ipV17BuildDisplayMeta() biasanya sudah menghasilkan "Atlet A & Atlet B".
            // Jangan jalankan resolver pasangan + foto yang mahal untuk SETIAP row bila
            // identitas pasangan sudah lengkap. Resolver fallback tetap aktif untuk
            // placeholder atau row legacy yang masih hanya membawa satu nama.
            $pairAlreadyCompleteV5032 = $isPair
                && !$hasPlaceholder
                && (strpos($current,' & ') !== false || stripos($current,' dan ') !== false);
            if ($pairAlreadyCompleteV5032) continue;

            if(!$isPair && !$hasPlaceholder) continue;
            $resolved=$isPair ? ipV22TvPairData($pdo,$row,$raw,(string)($row['kontingen_'.$side]??'')) : ipV18ResolvePairIdentity($pdo,$kid,$raw,$kat);
            if($isPair && !$resolved) $resolved=ipV11PairData($pdo,$row,$raw);
            if($isPair && !$resolved) $resolved=ipV20ResolvePairFromRow($pdo,$row,$raw);
            if (!$resolved) continue;
            $meta[$rid]['nama_'.$side]=$resolved['name'];

            // V24: untuk PASANGAN #xxx, identitas pendaftaran_atlet authoritative
            // harus mengalahkan kontingen stale yang tersimpan di rundown_detail.
            if ($hasPlaceholder && trim((string)($resolved['kontingen']??''))!=='') {
                $meta[$rid]['kontingen_'.$side]=$resolved['kontingen'];
            } elseif (trim((string)($meta[$rid]['kontingen_'.$side]??''))==='' || trim((string)($meta[$rid]['kontingen_'.$side]??''))==='-') {
                $meta[$rid]['kontingen_'.$side]=$resolved['kontingen'];
            }

            $rf1=trim((string)($resolved['foto_1']??''));
            $rf2=trim((string)($resolved['foto_2']??''));
            if($rf1==='' && !empty($resolved['atlet_id_1'])) $rf1=ipV24BestPhotoByAthleteId($pdo,(int)$resolved['atlet_id_1']);
            if($rf2==='' && !empty($resolved['atlet_id_2'])) $rf2=ipV24BestPhotoByAthleteId($pdo,(int)$resolved['atlet_id_2']);
            if($rf1!=='') $meta[$rid]['foto_'.$side.'_1']=$rf1;
            if($rf2!=='') $meta[$rid]['foto_'.$side.'_2']=$rf2;
            if(trim((string)($resolved['logo']??''))!=='') $meta[$rid]['logo_'.$side]=$resolved['logo'];
        }
    }
    return $meta;
}


// INPUT V25 — normalisasi path media agar foto dari metadata resolver konsisten dengan getAthletePhoto()/Layar TV.
function ipV25NormalizeMediaPath($path): string {
    $path = trim((string)$path);
    if ($path === '' || $path === '-') return '';
    $path = str_replace('\\', '/', $path);
    if (preg_match('~^(?:https?://|data:image/|blob:|/|\./|\.\./|uploads/|assets/)~i', $path)) {
        return $path;
    }
    return 'uploads/' . ltrim($path, '/');
}


function getAthletePhoto($pdo, $rawName, $rawKontingen = '') {
    if (empty($rawName) || trim($rawName) === '-' || trim($rawName) === '') return '';
    $cleanName = trim(preg_replace('/\s*\(.*?\)\s*/', '', $rawName));
    if (empty($cleanName)) return '';

    // PRIORITAS 1: Cari di tabel `atlet`.
    // V50.32: schema kolom foto cukup dideteksi sekali per request.
    static $validCol = null;
    static $validColCheckedV5032 = false;
    if (!$validColCheckedV5032) {
        $validColCheckedV5032 = true;
        foreach (['foto_atlet', 'foto', 'pas_foto', 'pasfoto', 'foto_profil', 'image', 'photo', 'file_foto', 'ktp_foto'] as $col) {
            if (ipV5032TableHasColumn($pdo, 'atlet', $col)) {
                $validCol = $col;
                break;
            }
        }
    }

    if ($validCol) {
        $photoPath = '';
        $cleanKontingen = trim($rawKontingen ?? '');

        if (!empty($cleanKontingen) && $cleanKontingen !== '-') {
            try {
                $st = $pdo->prepare("SELECT a.`$validCol` 
                                     FROM atlet a 
                                     LEFT JOIN kontingen k ON a.kontingen_id = k.id 
                                     WHERE TRIM(a.nama_lengkap) = ? 
                                       AND (TRIM(k.nama_kontingen) LIKE ? OR TRIM(a.asal_dojo) LIKE ?) 
                                     LIMIT 1");
                $st->execute([$cleanName, '%' . $cleanKontingen . '%', '%' . $cleanKontingen . '%']);
                $photoPath = $st->fetchColumn();
            } catch (\Throwable $e) {}
        }

        if (empty($photoPath)) {
            try {
                $st = $pdo->prepare("SELECT `$validCol` FROM atlet WHERE TRIM(nama_lengkap) = ? LIMIT 1");
                $st->execute([$cleanName]);
                $photoPath = $st->fetchColumn();
            } catch (\Throwable $e) {}
        }

        if (empty($photoPath)) {
            try {
                $st = $pdo->prepare("SELECT `$validCol` FROM atlet WHERE nama_lengkap LIKE ? LIMIT 1");
                $st->execute(['%' . $cleanName . '%']);
                $photoPath = $st->fetchColumn();
            } catch (\Throwable $e) {}
        }

        if (!empty($photoPath) && trim($photoPath) !== '-') {
            $photoPath = trim($photoPath);
            if (strpos($photoPath, 'http://') === 0 || strpos($photoPath, 'https://') === 0 || strpos($photoPath, 'data:image') === 0 || strpos($photoPath, 'uploads/') === 0) {
                return $photoPath;
            }
            return 'uploads/' . ltrim($photoPath, '/\\');
        }
    }

    // PRIORITAS 2: Fallback ke tabel `kontingen`
    $cleanKontingen = trim($rawKontingen ?? '');
    if (!empty($cleanKontingen) && $cleanKontingen !== '-') {
        static $kontingenCol = null;
        static $kontingenColCheckedV5032 = false;
        if (!$kontingenColCheckedV5032) {
            $kontingenColCheckedV5032 = true;
            foreach (['logo_kontingen', 'foto_kontingen', 'logo', 'foto', 'image', 'photo'] as $col) {
                if (ipV5032TableHasColumn($pdo, 'kontingen', $col)) {
                    $kontingenCol = $col;
                    break;
                }
            }
        }

        if ($kontingenCol) {
            try {
                $st = $pdo->prepare("SELECT `$kontingenCol` FROM kontingen WHERE TRIM(nama_kontingen) = ? OR TRIM(nama_kontingen) LIKE ? LIMIT 1");
                $st->execute([$cleanKontingen, '%' . $cleanKontingen . '%']);
                $kontingenPhoto = $st->fetchColumn();
                if (!empty($kontingenPhoto) && trim($kontingenPhoto) !== '-') {
                    $kontingenPhoto = trim($kontingenPhoto);
                    if (strpos($kontingenPhoto, 'http://') === 0 || strpos($kontingenPhoto, 'https://') === 0 || strpos($kontingenPhoto, 'data:image') === 0 || strpos($kontingenPhoto, 'uploads/') === 0) {
                        return $kontingenPhoto;
                    }
                    return 'uploads/' . ltrim($kontingenPhoto, '/\\');
                }
            } catch (\Throwable $e) {}
        }
    }

    // PRIORITAS 3
    try {
        $st = $pdo->prepare("SELECT logo_kontingen FROM kontingen WHERE TRIM(nama_kontingen) LIKE ? LIMIT 1");
        $st->execute(['%' . $cleanName . '%']);
        $photo = $st->fetchColumn();
        if (!empty($photo) && trim($photo) !== '-') {
            $photo = trim($photo);
            if (strpos($photo, 'http://') === 0 || strpos($photo, 'https://') === 0 || strpos($photo, 'data:image') === 0 || strpos($photo, 'uploads/') === 0) {
                return $photo;
            }
            return 'uploads/' . ltrim($photo, '/\\');
        }
    } catch (\Throwable $e) {}

    return '';
}

function getLogoKontingen($pdo, $nama_kontingen) {
    if (empty($nama_kontingen) || $nama_kontingen === '-') return '';

    static $cacheV5032 = [];
    $cacheKeyV5032 = function_exists('mb_strtolower')
        ? mb_strtolower(trim((string)$nama_kontingen), 'UTF-8')
        : strtolower(trim((string)$nama_kontingen));
    if (array_key_exists($cacheKeyV5032, $cacheV5032)) return (string)$cacheV5032[$cacheKeyV5032];

    try {
        $cleanKontingen = trim($nama_kontingen);
        $st = $pdo->prepare("SELECT logo_kontingen FROM kontingen WHERE TRIM(nama_kontingen) = ? OR TRIM(nama_kontingen) LIKE ? LIMIT 1");
        $st->execute([$cleanKontingen, '%' . $cleanKontingen . '%']);
        $logo = $st->fetchColumn();

        if (!empty($logo) && trim($logo) !== '-') {
            $logo = trim($logo);
            if (strpos($logo, 'http') === 0 || strpos($logo, 'uploads/') === 0 || strpos($logo, 'data:image') === 0) {
                $cacheV5032[$cacheKeyV5032] = $logo;
                return $logo;
            }
            $resolvedLogoV5032 = 'uploads/' . ltrim($logo, '/\\');
            $cacheV5032[$cacheKeyV5032] = $resolvedLogoV5032;
            return $resolvedLogoV5032;
        }
    } catch (\Throwable $e) {}

    $cacheV5032[$cacheKeyV5032] = '';
    return '';
}

// ============================================================================
// EMBU K/T FIX V1
// K = total 10 komponen (6 Waza + 4 Ekspresi/Kerapian)
// T = total 6 Waza, hanya untuk tie-break.
//
// Kompatibilitas histori:
// - Format lama : komposisi=6 Waza, teknik=4 Ekspresi, subtotal=total 10 komponen.
// - Format V2   : komposisi=K total 10, teknik=T 6 Waza, subtotal=K, kt_version=2.
// Dengan helper ini histori lama tetap dapat dihitung dengan K/T yang benar.
// ============================================================================
function embuDetailIsKtV2(array $dj): bool {
    return (int)($dj['kt_version'] ?? 0) >= 2
        || array_key_exists('k_total', $dj)
        || array_key_exists('t_teknik', $dj);
}

function embuJudgeKFromDetail(array $dj): float {
    if (embuDetailIsKtV2($dj)) {
        if (array_key_exists('k_total', $dj)) return (float)$dj['k_total'];
        if (array_key_exists('komposisi', $dj)) return (float)$dj['komposisi'];
        return (float)($dj['subtotal'] ?? 0);
    }

    // Histori format lama: subtotal sudah berisi total 10 komponen.
    if (array_key_exists('subtotal', $dj)) return (float)$dj['subtotal'];
    return (float)($dj['komposisi'] ?? 0) + (float)($dj['teknik'] ?? 0);
}

function embuJudgeTFromDetail(array $dj): float {
    if (embuDetailIsKtV2($dj)) {
        if (array_key_exists('t_teknik', $dj)) return (float)$dj['t_teknik'];
        return (float)($dj['teknik'] ?? 0);
    }

    // Histori format lama: kolom "komposisi" sebenarnya berisi jumlah 6 Waza.
    return (float)($dj['komposisi'] ?? 0);
}

function embuBuildKtDetailRow(int $posisi, float $k, float $t, bool $dianulir = false): array {
    return [
        'juri' => $posisi,
        'posisi' => $posisi,
        // Nama key lama dipertahankan untuk kompatibilitas database/API.
        'komposisi' => $k,
        'teknik' => $t,
        'subtotal' => $k,
        // Key eksplisit baru agar histori tidak ambigu.
        'k_total' => $k,
        't_teknik' => $t,
        'kt_version' => 2,
        'dianulir' => $dianulir,
    ];
}

function embuDendaStateRead(PDO $pdo, int $courtId, int $pesertaId, string $sudut): array {
    $fallback = ['manual'=>0.0, 'waktu'=>0.0, 'total'=>0.0, 'waktu_terpakai_detik'=>null];
    if ($courtId <= 0 || $pesertaId <= 0 || !in_array($sudut, ['merah','putih'], true)) return $fallback;
    try {
        $st = $pdo->prepare("SELECT denda_manual,denda_waktu,waktu_terpakai_detik
                             FROM embu_denda_state
                             WHERE court_id=? AND peserta_id=? AND sudut=? LIMIT 1");
        $st->execute([$courtId,$pesertaId,$sudut]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return $fallback;
        $manual = max(0.0, (float)($r['denda_manual'] ?? 0));
        $waktu = max(0.0, (float)($r['denda_waktu'] ?? 0));
        return [
            'manual'=>$manual,
            'waktu'=>$waktu,
            'total'=>$manual + $waktu,
            'waktu_terpakai_detik'=>($r['waktu_terpakai_detik'] === null ? null : (int)$r['waktu_terpakai_detik']),
        ];
    } catch (Throwable $e) {
        return $fallback;
    }
}

function embuDendaStateSave(PDO $pdo, int $courtId, int $pesertaId, string $sudut, float $manual, float $waktu, ?int $waktuDetik): void {
    if ($courtId <= 0 || $pesertaId <= 0 || !in_array($sudut, ['merah','putih'], true)) return;
    $manual = max(0.0, $manual);
    $waktu = max(0.0, $waktu);
    try {
        $st = $pdo->prepare("INSERT INTO embu_denda_state
                             (court_id,peserta_id,sudut,denda_manual,denda_waktu,waktu_terpakai_detik)
                             VALUES (?,?,?,?,?,?)
                             ON DUPLICATE KEY UPDATE
                               denda_manual=VALUES(denda_manual),
                               denda_waktu=VALUES(denda_waktu),
                               waktu_terpakai_detik=VALUES(waktu_terpakai_detik)");
        $st->execute([$courtId,$pesertaId,$sudut,$manual,$waktu,$waktuDetik]);
    } catch (Throwable $e) {
        // Kompatibilitas instalasi: jika migrasi belum dijalankan scoring tetap berjalan.
    }
}

function calculateActiveTechniqueScore($detailJson) {
    if (empty($detailJson)) return 0.0;
    $decoded = json_decode($detailJson, true);
    if (!is_array($decoded) || count($decoded) === 0) return 0.0;

    $nilaiJuri = [];
    foreach ($decoded as $idx => $dj) {
        if (!is_array($dj)) continue;
        $k = embuJudgeKFromDetail($dj);
        $t = embuJudgeTFromDetail($dj);
        $nilaiJuri[] = ['index' => $idx, 'k' => $k, 'teknik' => $t];
    }

    $totalTeknik = 0.0;
    if (count($nilaiJuri) === 5) {
        // Juri aktif ditentukan dari K: buang K terendah dan K tertinggi.
        usort($nilaiJuri, function($a, $b) {
            if ($a['k'] == $b['k']) return $a['index'] <=> $b['index'];
            return $a['k'] <=> $b['k'];
        });
        for ($x = 1; $x <= 3; $x++) {
            $totalTeknik += (float)$nilaiJuri[$x]['teknik'];
        }
    } else {
        foreach ($nilaiJuri as $sv) {
            $totalTeknik += (float)$sv['teknik'];
        }
    }
    return $totalTeknik;
}

function getJudgeOneTechniqueScore($detailJson) {
    if (empty($detailJson)) return 0.0;
    $decoded = json_decode($detailJson, true);
    if (!is_array($decoded)) return 0.0;
    foreach ($decoded as $dj) {
        if (!is_array($dj)) continue;
        $juriNum = (int)($dj['juri'] ?? $dj['posisi'] ?? 0);
        if ($juriNum === 1) {
            return embuJudgeTFromDetail($dj);
        }
    }
    return 0.0;
}

function isByeMatch($atlet_merah, $atlet_putih, $jenis_lomba = '', $nama_kategori = '') {
    $m = strtoupper(trim((string)$atlet_merah));
    $p = strtoupper(trim((string)$atlet_putih));
    $jenis = strtolower(trim((string)$jenis_lomba));
    $kategori = strtolower(trim((string)$nama_kategori));

    // Tulisan BYE yang eksplisit selalu dianggap bye.
    if (strpos($m, 'BYE') !== false || strpos($p, 'BYE') !== false) return true;

    // EMBU tandoku/single memang hanya memiliki satu sudut. Jangan dianggap BYE
    // hanya karena atlet putih kosong atau '-'.
    $is_embu = (strpos($jenis, 'embu') !== false || strpos($kategori, 'embu') !== false);
    if ($is_embu) {
        return ($m === '' || $m === '-');
    }

    // RANDORI / pertandingan head-to-head membutuhkan dua sisi.
    if ($m === '' || $m === '-' || $p === '' || $p === '-') return true;
    return false;
}

$default_avatar = "data:image/svg+xml;utf8,<svg width='100' height='120' viewBox='0 0 100 120' fill='%231e293b' xmlns='http://www.w3.org/2000/svg'><rect width='100' height='120' fill='%231e293b'/><circle cx='50' cy='45' r='20' fill='%23334155'/><path d='M15 105C15 80 30 70 50 70C70 70 85 80 85 105H15Z' fill='%23334155'/></svg>";
$default_avatar_js_attr = htmlspecialchars(json_encode($default_avatar, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');


// ============================================================================
// RANDORI WARNING v1 - CATATAN PERINGATAN WASIT (TIDAK MENGUBAH SKOR)
// ============================================================================
function randoriWarningAllowedTypes(): array {
    // Kompatibilitas database: key legacy tetap dikenali, tetapi secara operasional
    // semuanya ditampilkan sebagai satu jenis: PERINGATAN.
    return [
        'MUNDUR' => 'PERINGATAN',
        'MUTER' => 'PERINGATAN',
        'MENYERANG_DI_LUAR_DO' => 'PERINGATAN',
    ];
}

function randoriWarningEmptySummary(): array {
    return [
        'merah' => ['MUNDUR'=>0, 'MUTER'=>0, 'MENYERANG_DI_LUAR_DO'=>0],
        'putih' => ['MUNDUR'=>0, 'MUTER'=>0, 'MENYERANG_DI_LUAR_DO'=>0],
    ];
}

function randoriWarningBuildSummary(PDO $pdo, int $courtId, int $pesertaId): array {
    $summary = randoriWarningEmptySummary();
    if ($courtId <= 0 || $pesertaId <= 0) return $summary;

    $st = $pdo->prepare("SELECT sudut, jenis_pelanggaran, COUNT(*) AS jumlah
                         FROM randori_warning_log
                         WHERE court_id = ? AND peserta_id = ? AND cancelled_at IS NULL
                         GROUP BY sudut, jenis_pelanggaran");
    $st->execute([$courtId, $pesertaId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $sudut = strtolower(trim((string)($row['sudut'] ?? '')));
        $jenis = strtoupper(trim((string)($row['jenis_pelanggaran'] ?? '')));
        if (isset($summary[$sudut][$jenis])) {
            $summary[$sudut][$jenis] = max(0, (int)($row['jumlah'] ?? 0));
        }
    }
    return $summary;
}

function randoriWarningLatestActive(PDO $pdo, int $courtId, int $pesertaId): ?array {
    if ($courtId <= 0 || $pesertaId <= 0) return null;
    $st = $pdo->prepare("SELECT id, sudut, jenis_pelanggaran, created_at
                         FROM randori_warning_log
                         WHERE court_id = ? AND peserta_id = ? AND cancelled_at IS NULL
                         ORDER BY id DESC LIMIT 1");
    $st->execute([$courtId, $pesertaId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;

    $labels = randoriWarningAllowedTypes();
    $jenis = strtoupper(trim((string)($row['jenis_pelanggaran'] ?? '')));
    return [
        'id' => (int)($row['id'] ?? 0),
        'sudut' => strtolower(trim((string)($row['sudut'] ?? 'merah'))) === 'putih' ? 'putih' : 'merah',
        'jenis' => $jenis,
        'label' => $labels[$jenis] ?? $jenis,
        'created_at' => $row['created_at'] ?? null,
    ];
}

function randoriWarningSyncSession(PDO $pdo, int $courtId, int $pesertaId, array $summary, ?array $last): void {
    // Key summary legacy tetap dipertahankan untuk kompatibilitas histori/database.
    $merah = json_encode($summary['merah'] ?? [], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $putih = json_encode($summary['putih'] ?? [], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

    // PRESENTATION FIX:
    // jenis_pelanggaran di log lama tetap MUNDUR/MUTER/dll.,
    // tetapi Layar TV harus menampilkan semuanya sebagai satu istilah: PERINGATAN.
    $lastForTv = $last;
    if (is_array($lastForTv)) {
        $legacyJenis = strtoupper(trim((string)($lastForTv['jenis'] ?? '')));
        if ($legacyJenis !== '') {
            $lastForTv['legacy_jenis'] = $legacyJenis;
            $lastForTv['jenis'] = 'PERINGATAN';
            $lastForTv['label'] = 'PERINGATAN';
        }
    }
    $lastJson = $lastForTv ? json_encode($lastForTv, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : null;

    $st = $pdo->prepare("UPDATE session_matras
                         SET randori_warning_merah = ?, randori_warning_putih = ?, randori_warning_last = ?
                         WHERE court_id = ? AND peserta_id = ?");
    $st->execute([$merah, $putih, $lastJson, $courtId, $pesertaId]);
}

// --------------------------------------------------------------------------
// 4. AJAX HANDLERS
// --------------------------------------------------------------------------

// --------------------------------------------------------------------------
// PANEL WASIT UNTUK PANITERA (READ ONLY)
// Panitera hanya melihat panel AKTIF W1-W5 pada Court.
// pending_wasit_id sengaja tidak dipakai karena baru berlaku partai berikutnya.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_panel_wasit_aktif') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    try {
        $court_id = max(1, (int)($_GET['court_id'] ?? 1));

        // V42: kalau Koordinator menjadwalkan pergantian untuk partai berikutnya
        // dan partai acuan sudah selesai, aktifkan dulu sebelum nama dibaca.
        $promotedV42 = ipV42PromoteFinishedPendingJudges($pdo,$court_id);

        $expectedPanelCount = 5;
        $isRandoriPanel = false;
        $ctxJ = [];

        try {
            $stCtxJ = $pdo->prepare("SELECT peserta_id,is_randori FROM session_matras WHERE court_id=? LIMIT 1");
            $stCtxJ->execute([$court_id]);
            $ctxJ = $stCtxJ->fetch(PDO::FETCH_ASSOC) ?: [];
            $isRandoriPanel = ((int)($ctxJ['is_randori'] ?? 0) === 1);

            if (!$isRandoriPanel) {
                // EMBU: jumlah slot HARUS mengikuti setting 3/5 Juri aktif.
                $kelasCtxJ = 0;
                $pidCtxJ = (int)($ctxJ['peserta_id'] ?? 0);
                if ($pidCtxJ > 0) {
                    $stKidJ = $pdo->prepare("SELECT master_kelas_id FROM rundown_detail WHERE id=? LIMIT 1");
                    $stKidJ->execute([$pidCtxJ]);
                    $kelasCtxJ = (int)($stKidJ->fetchColumn() ?: 0);
                }
                $expectedPanelCount = ipV38EmbuJudgeCount($pdo, $kelasCtxJ);
            }
        } catch (Throwable $e) {}

        if ($isRandoriPanel) {
            // V50.1 RANDORI:
            // Jangan memaksa lima slot. Panitera hanya perlu membacakan Wasit yang
            // benar-benar AKTIF pada Court saat PANGGIL KE MATRAS.
            $panel = [];
            try {
                $stPanelRandori = $pdo->prepare("
                    SELECT a.posisi_juri,a.wasit_id,w.nama AS nama_wasit
                    FROM wasit_panel_assignment a
                    INNER JOIN daftar_wasit w ON w.id=a.wasit_id
                    WHERE a.court_id=?
                      AND a.wasit_id IS NOT NULL
                      AND a.wasit_id>0
                      AND TRIM(COALESCE(w.nama,''))<>''
                    ORDER BY a.posisi_juri ASC
                ");
                $stPanelRandori->execute([$court_id]);
                foreach ($stPanelRandori->fetchAll(PDO::FETCH_ASSOC) ?: [] as $rJ) {
                    $posJ = (int)($rJ['posisi_juri'] ?? 0);
                    if ($posJ < 1 || $posJ > 5) continue;
                    $panel[] = [
                        'posisi'=>$posJ,
                        'wasit_id'=>(int)($rJ['wasit_id'] ?? 0),
                        'nama'=>trim((string)($rJ['nama_wasit'] ?? '')),
                        'pending_wasit_id'=>0,
                        'pending_nama'=>'',
                        'source'=>'active',
                    ];
                }
            } catch (Throwable $e) {
                $panel = [];
            }

            $expectedPanelCount = count($panel);
            $lengkap = $expectedPanelCount > 0;
        } else {
            // EMBU: selalu tepat 3 atau 5 slot sesuai pengaturan.
            $snapV42 = ipV42ReadActiveJudgePanel($pdo,$court_id,$expectedPanelCount);
            $panel = $snapV42['panel'] ?? [];
            $lengkap = !empty($snapV42['lengkap']);
        }

        // V50.35: tambahan identitas untuk presensi saja; jangan menambah query pada polling kartu.
        // Pemetaan memakai ID, bukan nama (nama Wasit dapat sama).
        if (($_GET['include_tingkatan'] ?? '') === '1') {
            $rankIdsV5035 = [];
            foreach ($panel as $rankRowV5035) {
                foreach (['wasit_id', 'pending_wasit_id'] as $rankKeyV5035) {
                    $rankIdV5035 = (int)($rankRowV5035[$rankKeyV5035] ?? 0);
                    if ($rankIdV5035 > 0) $rankIdsV5035[$rankIdV5035] = $rankIdV5035;
                }
            }
            $rankMapV5035 = [];
            if ($rankIdsV5035) {
                try {
                    $rankPhV5035 = implode(',', array_fill(0, count($rankIdsV5035), '?'));
                    $rankStmtV5035 = $pdo->prepare("SELECT id, tingkatan FROM daftar_wasit WHERE id IN ($rankPhV5035)");
                    $rankStmtV5035->execute(array_values($rankIdsV5035));
                    foreach ($rankStmtV5035->fetchAll(PDO::FETCH_ASSOC) ?: [] as $rankMasterV5035) {
                        $rankMapV5035[(int)$rankMasterV5035['id']] = trim((string)($rankMasterV5035['tingkatan'] ?? ''));
                    }
                } catch (Throwable $e) {
                    // Metadata opsional: presensi tetap tampil meski tingkatan gagal dibaca.
                }
            }
            foreach ($panel as &$rankRowV5035) {
                $rankRowV5035['tingkatan'] = $rankMapV5035[(int)($rankRowV5035['wasit_id'] ?? 0)] ?? '';
                $rankRowV5035['pending_tingkatan'] = $rankMapV5035[(int)($rankRowV5035['pending_wasit_id'] ?? 0)] ?? '';
            }
            unset($rankRowV5035);
        }

        echo json_encode([
            'status' => 'success',
            'court_id' => $court_id,
            'matras' => chr(64 + min(26, $court_id)),
            'jumlah_juri' => $expectedPanelCount,
            'is_randori' => $isRandoriPanel,
            'lengkap' => $lengkap,
            'promoted_pending' => $promotedV42,
            'panel' => $panel,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Gagal membaca Panel Wasit: ' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// --------------------------------------------------------------------------
// STATE PRESENTASI PRESENSI UNTUK LAYAR TV (KHUSUS EMBU BEREGU)
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_presensi_tv') {
    header('Content-Type: application/json; charset=UTF-8');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $nama_atlet = trim((string)($_POST['nama_atlet'] ?? ''));
        $foto_atlet = trim((string)($_POST['foto_atlet'] ?? ''));
        $urutan_atlet = max(1, (int)($_POST['urutan_atlet'] ?? 1));
        $total_atlet = max(1, (int)($_POST['total_atlet'] ?? 1));

        $st = $pdo->prepare("INSERT INTO tv_presensi_state
            (court_id, peserta_id, mode, nama_atlet, foto_atlet, urutan_atlet, total_atlet)
            VALUES (?, ?, 'presensi', ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                peserta_id=VALUES(peserta_id), mode='presensi', nama_atlet=VALUES(nama_atlet),
                foto_atlet=VALUES(foto_atlet), urutan_atlet=VALUES(urutan_atlet), total_atlet=VALUES(total_atlet)");
        $st->execute([$court_id, $peserta_id, $nama_atlet, $foto_atlet, $urutan_atlet, $total_atlet]);
        echo json_encode(['status'=>'success']);
    } catch (Throwable $e) {
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'finish_presensi_tv') {
    header('Content-Type: application/json; charset=UTF-8');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $st = $pdo->prepare("INSERT INTO tv_presensi_state (court_id,peserta_id,mode,nama_atlet,foto_atlet,urutan_atlet,total_atlet)
                            VALUES (?,?,'team',NULL,NULL,0,0)
                            ON DUPLICATE KEY UPDATE peserta_id=VALUES(peserta_id), mode='team', nama_atlet=NULL, foto_atlet=NULL, urutan_atlet=0, total_atlet=0");
        $st->execute([$court_id,$peserta_id]);
        echo json_encode(['status'=>'success']);
    } catch (Throwable $e) {
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

// V50.43 — direct POST for one-sided Embu only. Never write to a score table.
function mk5043FinishApprovedEmbu(PDO $pdo, int $court, int $rid, int $kid): void {
    if (min($court,$rid,$kid) <= 0) throw new RuntimeException('Konteks partai tidak lengkap.');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT rd.id,rd.court,rd.master_kelas_id,rd.atlet_merah,rd.atlet_putih,mk.nama_kategori,mk.jenis_lomba,mk.sistem_pertandingan FROM rundown_detail rd JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.id=? FOR UPDATE");
        $st->execute([$rid]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r || (int)$r['court'] !== $court || (int)$r['master_kelas_id'] !== $kid) throw new RuntimeException('ID partai, kelas atau Court tidak sesuai.');
        $kind = strtolower((string)$r['jenis_lomba'].' '.(string)$r['nama_kategori']);
        $sys = strtolower((string)$r['sistem_pertandingan']);
        if (strpos($kind,'embu') === false || strpos($kind,'randori') !== false || strpos($sys,'double') !== false || strpos($sys,'ganda') !== false || !in_array(trim((string)$r['atlet_putih']),['','-'],true) || isByeMatch($r['atlet_merah'],$r['atlet_putih'],$r['jenis_lomba'],$r['nama_kategori'])) {
            throw new RuntimeException('Jalur ini hanya untuk Embu satu sisi yang valid.');
        }
        $st = $pdo->prepare("SELECT 1 FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(COALESCE(babak,'')))='DOUBLE_ELIM' LIMIT 1");
        $st->execute([$kid]);
        if ($st->fetchColumn()) throw new RuntimeException('Kelas Double Elimination harus memakai proses lama.');
        // Nilai 0.00 yang resmi tetap sah; jangan membaca nilai sementara atau skor dari partai lain.
        $st = $pdo->prepare("SELECT total_nilai FROM penilaian_embu_disahkan WHERE court_id=? AND peserta_id=? AND kelas_id=? AND sudut='merah' FOR UPDATE");
        $st->execute([$court,$rid,$kid]);
        $scores = $st->fetchAll(PDO::FETCH_COLUMN);
        if (count($scores)!==1 || !is_numeric($scores[0])) throw new RuntimeException('Nilai sah belum ditemukan atau tidak unik. Jangan sahkan ulang; periksa data resmi.');
        $st = $pdo->prepare("SELECT status FROM panitera_assignment_state WHERE court_id=? AND rundown_id=? FOR UPDATE");
        $st->execute([$court,$rid]);
        $states = $st->fetchAll(PDO::FETCH_COLUMN);
        if (count($states)!==1 || !in_array(strtolower(trim((string)$states[0])),['active','queued','done'],true)) throw new RuntimeException('Status penugasan tidak valid atau tidak unik.');
        // Idempotent: a repeated click must not change a completed timestamp.
        $st = $pdo->prepare("UPDATE panitera_assignment_state SET status='done', finished_at=COALESCE(finished_at,NOW()) WHERE court_id=? AND rundown_id=? AND status IN ('active','queued','done')");
        $st->execute([$court,$rid]);
        $st = $pdo->prepare("SELECT status,finished_at FROM panitera_assignment_state WHERE court_id=? AND rundown_id=?");
        $st->execute([$court,$rid]);
        $v = $st->fetch(PDO::FETCH_ASSOC);
        if (!$v || strtolower((string)$v['status'])!=='done' || empty($v['finished_at'])) throw new RuntimeException('Status DONE belum terverifikasi.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function mk5043NextApprovedEmbu(PDO $pdo, int $court_id_post, int $rid): string {
        // Re-query seluruh urutan Court setelah DONE sudah COMMIT.
        $stQueueV35 = $pdo->prepare("
            SELECT rd.*,
                   COALESCE(ps.status,'queued') AS assignment_status,
                   mk.nama_kategori,
                   mk.jenis_lomba,
                   mk.sistem_pertandingan
            FROM rundown_detail rd
            LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
            LEFT JOIN panitera_assignment_state ps
                   ON ps.court_id=rd.court AND ps.rundown_id=rd.id
            WHERE rd.court=?
            ORDER BY rd.hari ASC, rd.urutan ASC, rd.id ASC
        ");
        $stQueueV35->execute([$court_id_post]);
        $queueV35 = $stQueueV35->fetchAll(PDO::FETCH_ASSOC);

        // gameGateBuildMap() sudah menjadi sumber aturan dependency halaman ini.
        // Hitung ULANG setelah current DONE karena status ini dapat membuka game berikutnya.
        $gateMapV35 = gameGateBuildMap($pdo, $queueV35);

        $visibleQueueV35 = [];
        foreach ($queueV35 as $rowV35) {
            if (isByeMatch(
                $rowV35['atlet_merah'] ?? '',
                $rowV35['atlet_putih'] ?? '',
                $rowV35['jenis_lomba'] ?? '',
                $rowV35['nama_kategori'] ?? ''
            )) {
                continue;
            }
            $visibleQueueV35[] = $rowV35;
        }

        $currentIndexV35 = -1;
        foreach ($visibleQueueV35 as $iV35=>$rowV35) {
            if ((int)($rowV35['id'] ?? 0) === $rid) {
                $currentIndexV35 = (int)$iV35;
                break;
            }
        }

        $isPlayableV35 = static function(array $rowV35) use ($gateMapV35, $rid): bool {
            $rowIdV35 = (int)($rowV35['id'] ?? 0);
            if ($rowIdV35 <= 0 || $rowIdV35 === $rid) return false;

            $statusV35 = strtolower(trim((string)($rowV35['assignment_status'] ?? 'queued')));
            if (in_array($statusV35, ['done','skipped'], true)) return false;

            return !isset($gateMapV35[$rowIdV35]) || !empty($gateMapV35[$rowIdV35]['ready']);
        };

        $nextV35 = null;

        // 3a) Utamakan baris SESUDAH current pada urutan Court.
        if ($currentIndexV35 >= 0) {
            for ($iV35=$currentIndexV35+1; $iV35<count($visibleQueueV35); $iV35++) {
                if ($isPlayableV35($visibleQueueV35[$iV35])) {
                    $nextV35 = $visibleQueueV35[$iV35];
                    break;
                }
            }
        }

        // 3b) Jika bagian bawah habis, wrap ke game SIAP paling awal.
        if (!$nextV35) {
            foreach ($visibleQueueV35 as $rowV35) {
                if ($isPlayableV35($rowV35)) {
                    $nextV35 = $rowV35;
                    break;
                }
            }
        }

    return $nextV35 ? 'input_penilaian.php?court_id='.$court_id_post.'&kelas_id='.(int)$nextV35['master_kelas_id'].'&peserta_id='.(int)$nextV35['id'] : 'input_penilaian.php?court_id='.$court_id_post;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'finish_approved_embu_v5043') {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $court = (int)($_POST['court_id'] ?? 0);
    $rid = (int)($_POST['rundown_id'] ?? 0);
    $kid = (int)($_POST['kelas_id'] ?? 0);
    $done = false;
    try {
        if (!$is_admin_login && !$is_panitera_login) throw new RuntimeException('Hanya Admin/Panitera yang berhak menyelesaikan partai.');
        if (!$is_admin_login && isset($_SESSION['court']) && (int)$_SESSION['court'] !== $court) throw new RuntimeException('Court tidak sesuai sesi Panitera.');
        $token = (string)($_SESSION['mk5043_finish_csrf'] ?? '');
        if ($token === '' || !hash_equals($token,(string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Token tidak valid. Buka ulang Input Penilaian.');
        mk5043FinishApprovedEmbu($pdo,$court,$rid,$kid);
        $done = true;
        // Navigation failure must not roll back DONE. No automatic call to Matras.
        $next = mk5043NextApprovedEmbu($pdo,$court,$rid);
        header('Location: '.$next,true,303);
        exit;
    } catch (Throwable $e) {
        error_log('V50.43 finish court='.$court.' rid='.$rid.' committed='.(int)$done.' : '.$e->getMessage());
        http_response_code($done ? 200 : 409);
        header('Content-Type: text/html; charset=UTF-8');
        $back = 'input_penilaian.php?court_id='.max(1,$court).($done?'':'&kelas_id='.$kid.'&peserta_id='.$rid);
        $msg = $done ? 'PARTAI SUDAH SELESAI. Pencarian partai berikutnya gagal; kembali ke Court.' : 'STATUS BELUM DIKONFIRMASI. Periksa pesan di bawah dan buka ulang halaman.';
        echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Status partai</title><body style="background:#0f172a;color:#e2e8f0;font:16px system-ui;padding:28px"><h2>'.htmlspecialchars($msg,ENT_QUOTES,'UTF-8').'</h2><p>'.htmlspecialchars($e->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p><p>Jangan panggil ulang atau sahkan ulang nilai.</p><a style="color:#7dd3fc" href="'.htmlspecialchars($back,ENT_QUOTES,'UTF-8').'">Kembali ke Input Penilaian</a></body></html>';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'finish_assignment') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    $rid = (int)($_POST['rundown_id'] ?? 0);
    $court_id_post = max(1, (int)($_POST['court_id'] ?? 1));

    if ($rid <= 0) {
        echo json_encode(['status'=>'error','message'=>'ID penugasan tidak valid.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // 1) Current benar-benar ditutup.
        $stmt = $pdo->prepare(
            "UPDATE panitera_assignment_state
             SET status='done', finished_at=COALESCE(finished_at,NOW())
             WHERE court_id=? AND rundown_id=?"
        );
        $stmt->execute([$court_id_post, $rid]);

        // Pastikan row assignment tersedia juga pada database lama.
        if ($stmt->rowCount() === 0) {
            $stEnsureDoneV35 = $pdo->prepare(
                "INSERT INTO panitera_assignment_state (court_id,rundown_id,status,finished_at)
                 VALUES (?,?,'done',NOW())
                 ON DUPLICATE KEY UPDATE status='done', finished_at=COALESCE(finished_at,NOW())"
            );
            $stEnsureDoneV35->execute([$court_id_post, $rid]);
        }

        // 2) Re-query seluruh urutan Court SETELAH status current menjadi DONE.
        $stQueueV35 = $pdo->prepare("
            SELECT rd.*,
                   COALESCE(ps.status,'queued') AS assignment_status,
                   mk.nama_kategori,
                   mk.jenis_lomba,
                   mk.sistem_pertandingan
            FROM rundown_detail rd
            LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
            LEFT JOIN panitera_assignment_state ps
                   ON ps.court_id=rd.court AND ps.rundown_id=rd.id
            WHERE rd.court=?
            ORDER BY rd.hari ASC, rd.urutan ASC, rd.id ASC
        ");
        $stQueueV35->execute([$court_id_post]);
        $queueV35 = $stQueueV35->fetchAll(PDO::FETCH_ASSOC);

        // gameGateBuildMap() sudah menjadi sumber aturan dependency halaman ini.
        // Hitung ULANG setelah current DONE karena status ini dapat membuka game berikutnya.
        $gateMapV35 = gameGateBuildMap($pdo, $queueV35);

        $visibleQueueV35 = [];
        foreach ($queueV35 as $rowV35) {
            if (isByeMatch(
                $rowV35['atlet_merah'] ?? '',
                $rowV35['atlet_putih'] ?? '',
                $rowV35['jenis_lomba'] ?? '',
                $rowV35['nama_kategori'] ?? ''
            )) {
                continue;
            }
            $visibleQueueV35[] = $rowV35;
        }

        $currentIndexV35 = -1;
        foreach ($visibleQueueV35 as $iV35=>$rowV35) {
            if ((int)($rowV35['id'] ?? 0) === $rid) {
                $currentIndexV35 = (int)$iV35;
                break;
            }
        }

        $isPlayableV35 = static function(array $rowV35) use ($gateMapV35, $rid): bool {
            $rowIdV35 = (int)($rowV35['id'] ?? 0);
            if ($rowIdV35 <= 0 || $rowIdV35 === $rid) return false;

            $statusV35 = strtolower(trim((string)($rowV35['assignment_status'] ?? 'queued')));
            if (in_array($statusV35, ['done','skipped'], true)) return false;

            return !isset($gateMapV35[$rowIdV35]) || !empty($gateMapV35[$rowIdV35]['ready']);
        };

        $nextV35 = null;

        // 3a) Utamakan baris SESUDAH current pada urutan Court.
        if ($currentIndexV35 >= 0) {
            for ($iV35=$currentIndexV35+1; $iV35<count($visibleQueueV35); $iV35++) {
                if ($isPlayableV35($visibleQueueV35[$iV35])) {
                    $nextV35 = $visibleQueueV35[$iV35];
                    break;
                }
            }
        }

        // 3b) Jika bagian bawah habis, wrap ke game SIAP paling awal.
        if (!$nextV35) {
            foreach ($visibleQueueV35 as $rowV35) {
                if ($isPlayableV35($rowV35)) {
                    $nextV35 = $rowV35;
                    break;
                }
            }
        }

        $pdo->commit();

        $nextIdV35 = $nextV35 ? (int)($nextV35['id'] ?? 0) : 0;
        $nextKelasV35 = $nextV35 ? (int)($nextV35['master_kelas_id'] ?? 0) : 0;
        $nextUrlV35 = $nextIdV35 > 0
            ? 'input_penilaian.php?court_id='.$court_id_post.'&kelas_id='.$nextKelasV35.'&peserta_id='.$nextIdV35
            : '';

        echo json_encode([
            'status'=>'success',
            'message'=>$nextIdV35 > 0
                ? 'Partai selesai. Memuat peserta berikutnya.'
                : 'Partai selesai. Tidak ada partai SIAP berikutnya pada Court ini.',
            'finished_id'=>$rid,
            'next_id'=>$nextIdV35,
            'next_kelas_id'=>$nextKelasV35,
            'next_url'=>$nextUrlV35,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (\Throwable $rollbackV35) {}
        }

        echo json_encode([
            'status'=>'error',
            'message'=>'Gagal menyelesaikan penugasan: '.$e->getMessage()
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'publish_pemenang_tv') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $pemenang = strtolower(trim((string)($_POST['pemenang'] ?? '')));
        $is_randori_post = (int)($_POST['is_randori'] ?? 0);

        // V34: PUBLISH PEMENANG adalah fitur Randori.
        // Embu hanya menayangkan NILAI RESMI setelah SAHKAN NILAI.
        if ($is_randori_post !== 1) {
            throw new RuntimeException('Publish Pemenang tidak berlaku untuk Embu. Gunakan SAHKAN NILAI untuk menampilkan nilai resmi.');
        }

        if ($peserta_id <= 0) throw new Exception('Peserta tidak valid.');
        if (!in_array($pemenang, ['merah','putih','imbang'], true)) {
            throw new Exception('Status pemenang belum valid.');
        }

        // Session matras sudah berisi identitas/foto sejak PANGGIL KE MATRAS.
        // Saat publish kita TIDAK perlu mencari ulang foto/logo/kontingen.
        $stSession = $pdo->prepare("SELECT peserta_id, total_nilai_merah, total_nilai_putih, pemenang, is_randori FROM session_matras WHERE court_id = ? LIMIT 1");
        $stSession->execute([$court_id]);
        $smRow = $stSession->fetch(PDO::FETCH_ASSOC);
        if (!$smRow || (int)($smRow['peserta_id'] ?? 0) !== $peserta_id) {
            throw new Exception('Session matras tidak sesuai dengan peserta aktif. Silakan Panggil ke Matras ulang.');
        }

        $sm = (float)($smRow['total_nilai_merah'] ?? 0);
        $sp = (float)($smRow['total_nilai_putih'] ?? 0);

        if ($is_randori_post !== 1) {
            // Untuk Embu, hasil_embu adalah sumber hasil resmi terbaru.
            $stEm = $pdo->prepare("SELECT total_nilai_merah, total_nilai_putih, pemenang FROM hasil_embu WHERE peserta_id = ? ORDER BY id DESC LIMIT 1");
            $stEm->execute([$peserta_id]);
            if ($em = $stEm->fetch(PDO::FETCH_ASSOC)) {
                $sm = (float)($em['total_nilai_merah'] ?? $sm);
                $sp = (float)($em['total_nilai_putih'] ?? $sp);
                $pDb = strtolower(trim((string)($em['pemenang'] ?? '')));
                if (in_array($pDb, ['merah','putih','imbang'], true)) $pemenang = $pDb;
            }
        }

        // Satu UPDATE utama: publish winner + skor. Tidak menyentuh media yang sudah benar.
        $stPub = $pdo->prepare("UPDATE session_matras
                                SET total_nilai_merah = ?, total_nilai_putih = ?, pemenang = ?,
                                    is_published = 1, is_randori = ?
                                WHERE court_id = ? AND peserta_id = ?");
        $stPub->execute([$sm, $sp, $pemenang, $is_randori_post, $court_id, $peserta_id]);

        // Verifikasi server-side: jangan mengirim status success bila state final tidak benar-benar tersimpan.
        $stVerify = $pdo->prepare("SELECT pemenang, is_published, total_nilai_merah, total_nilai_putih
                                   FROM session_matras
                                   WHERE court_id = ? AND peserta_id = ? LIMIT 1");
        $stVerify->execute([$court_id, $peserta_id]);
        $pubVerify = $stVerify->fetch(PDO::FETCH_ASSOC);
        if (!$pubVerify || (int)($pubVerify['is_published'] ?? 0) !== 1) {
            throw new RuntimeException('Status pemenang belum berhasil dikunci untuk Layar TV. Silakan coba Publish kembali.');
        }
        $pemenang = strtolower(trim((string)($pubVerify['pemenang'] ?? $pemenang)));
        $sm = (float)($pubVerify['total_nilai_merah'] ?? $sm);
        $sp = (float)($pubVerify['total_nilai_putih'] ?? $sp);

        // V50.2: snapshot lengkap untuk recovery Winner Screen.
        $tvDataV502 = [];
        try {
            $stTvV502 = $pdo->prepare("SELECT * FROM session_matras WHERE court_id=? AND peserta_id=? LIMIT 1");
            $stTvV502->execute([$court_id,$peserta_id]);
            $tvDataV502 = $stTvV502->fetch(PDO::FETCH_ASSOC) ?: [];

            foreach (['court_id','peserta_id','is_randori','is_beregu','is_berpasangan','is_published'] as $keyV502) {
                if (array_key_exists($keyV502,$tvDataV502)) {
                    $tvDataV502[$keyV502] = (int)$tvDataV502[$keyV502];
                }
            }
            foreach (['total_nilai_merah','total_nilai_putih'] as $keyV502) {
                if (array_key_exists($keyV502,$tvDataV502)) {
                    $tvDataV502[$keyV502] = (float)$tvDataV502[$keyV502];
                }
            }
        } catch (Throwable $e) {
            $tvDataV502 = [];
        }

        try {
            $stAsg = $pdo->prepare("UPDATE panitera_assignment_state SET status='done', finished_at=COALESCE(finished_at,NOW()) WHERE court_id=? AND rundown_id=?");
            $stAsg->execute([$court_id, $peserta_id]);
        } catch (Throwable $e) {}

        echo json_encode([
            'status' => 'success',
            'message' => 'Pemenang berhasil dipublikasikan ke Layar TV.',
            'court_id' => $court_id,
            'peserta_id' => $peserta_id,
            'is_published' => 1,
            'pemenang' => $pemenang,
            'total_nilai_merah' => $sm,
            'total_nilai_putih' => $sp,
            'tv_data' => $tvDataV502,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'publish_embu_ranking_v49') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        if (!$is_admin_login && !$is_panitera_login) throw new RuntimeException('Hanya Admin/Panitera yang boleh publish peringkat.');
        $court=max(1,(int)($_POST['court_id']??0));
        $kelas=max(0,(int)($_POST['kelas_id']??0));
        $peserta=max(0,(int)($_POST['peserta_id']??0));
        if($kelas<=0||$peserta<=0)throw new RuntimeException('Konteks publish tidak valid.');

        $payload=ipV49BuildPublishPayload($pdo,$kelas,$peserta);
        $pdo->exec("CREATE TABLE IF NOT EXISTS tv_embu_ranking_publish (
            court_id INT NOT NULL PRIMARY KEY,
            kelas_id INT NOT NULL,
            peserta_id INT NOT NULL,
            stage_key VARCHAR(64) NOT NULL,
            stage_label VARCHAR(128) NOT NULL,
            publish_type VARCHAR(32) NOT NULL DEFAULT 'ranking',
            payload_json LONGTEXT NOT NULL,
            version BIGINT NOT NULL DEFAULT 1,
            published_by VARCHAR(190) DEFAULT NULL,
            published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_kelas_stage (kelas_id,stage_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if($json===false)throw new RuntimeException('Payload peringkat gagal dibentuk.');
        $actor=(string)($_SESSION['nama_lengkap']??$_SESSION['username']??'Panitera');

        $st=$pdo->prepare("INSERT INTO tv_embu_ranking_publish
            (court_id,kelas_id,peserta_id,stage_key,stage_label,publish_type,payload_json,version,published_by,published_at)
            VALUES (?,?,?,?,?,?,?,1,?,NOW())
            ON DUPLICATE KEY UPDATE kelas_id=VALUES(kelas_id),peserta_id=VALUES(peserta_id),
            stage_key=VALUES(stage_key),stage_label=VALUES(stage_label),publish_type=VALUES(publish_type),
            payload_json=VALUES(payload_json),version=version+1,published_by=VALUES(published_by),published_at=NOW()");
        $st->execute([$court,$kelas,$peserta,$payload['stage_key'],$payload['stage_label'],$payload['publish_type'],$json,$actor]);

        echo json_encode(['status'=>'success','message'=>$payload['title'].' berhasil dipublish ke Layar TV.',
                          'publish_type'=>$payload['publish_type'],'participant_count'=>$payload['participant_count']],
                         JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch(Throwable $e) {
        http_response_code(400);
        echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'panggil_matras') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    $mk139CallLock=false;
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        if ($peserta_id <= 0) throw new RuntimeException('Partai tidak valid.');
        if(!$is_admin_login&&!$is_panitera_login)throw new RuntimeException('Akses pemanggilan tidak diizinkan.');
        if(!$is_admin_login&&(int)($_SESSION['court']??0)!==$court_id)throw new RuntimeException('Court sesi berbeda.');
        $lock=$pdo->query("SELECT GET_LOCK(CONCAT('mk139:',SHA1(DATABASE())),5)");
        if(!$lock||(int)$lock->fetchColumn()!==1)throw new RuntimeException('Jadwal sedang disimpan. Coba setelah selesai.');
        $mk139CallLock=true;
        $stMove=$pdo->prepare('SELECT court FROM rundown_detail WHERE id=?');$stMove->execute([$peserta_id]);
        if((int)$stMove->fetchColumn()!==$court_id)throw new RuntimeException('Partai telah berpindah Court. Muat ulang Urutan Penugasan.');

        assertGameInputAllowed($pdo, $peserta_id);

        mk5041GuardCall($pdo,$peserta_id,$court_id,$_POST);

        // V49: panggilan peserta baru menutup ranking/pemenang yang sedang tampil di TV.
        try {
            $stClearRankV49=$pdo->prepare("DELETE FROM tv_embu_ranking_publish WHERE court_id=?");
            $stClearRankV49->execute([$court_id]);
        } catch (Throwable $e) {}

        $kategori = trim($_POST['kategori'] ?? '');
        $nama = trim($_POST['nama'] ?? '');
        $kontingen = trim($_POST['kontingen'] ?? '');
        $nama_merah = trim($_POST['nama_merah'] ?? '');
        $kontingen_merah = trim($_POST['kontingen_merah'] ?? '');
        $nama_putih = trim($_POST['nama_putih'] ?? '');
        $kontingen_putih = trim($_POST['kontingen_putih'] ?? '');
        
        $total_nilai_merah = (float)($_POST['total_nilai_merah'] ?? 0);
        $total_nilai_putih = (float)($_POST['total_nilai_putih'] ?? 0);
        
        $pemenang = trim($_POST['pemenang'] ?? '');
        $pemenang = ($pemenang === '' || strtolower($pemenang) === 'null') ? null : $pemenang;

        $foto_1 = trim($_POST['foto_1'] ?? '');
        $foto_2 = trim($_POST['foto_2'] ?? '');
        $foto_merah_1 = trim($_POST['foto_merah_1'] ?? '');
        $foto_merah_2 = trim($_POST['foto_merah_2'] ?? '');
        $foto_putih_1 = trim($_POST['foto_putih_1'] ?? '');
        $foto_putih_2 = trim($_POST['foto_putih_2'] ?? '');
        $logo_kontingen = trim($_POST['logo_kontingen'] ?? '');

        $is_randori = (int)($_POST['is_randori'] ?? 0);
        $is_beregu = (int)($_POST['is_beregu'] ?? 0);
        $is_berpasangan = (int)($_POST['is_berpasangan'] ?? 0);

        // V32 TANDOKU ONE PHOTO:
        // Embu perorangan/Tandoku tidak boleh membawa slot foto ke-2 dari
        // session lama, metadata stale, atau fallback logo kontingen.
        $is_single_embu_v32 = ($is_randori !== 1 && $is_beregu !== 1 && $is_berpasangan !== 1);
        if ($is_single_embu_v32) {
            $foto_2 = '';
            $foto_merah_2 = '';
            $foto_putih_2 = '';
        }

        if (empty($foto_merah_1)) $foto_merah_1 = getLogoKontingen($pdo, $kontingen_merah);
        if (empty($foto_putih_1)) $foto_putih_1 = getLogoKontingen($pdo, $kontingen_putih);

        // Slot foto ke-2 hanya relevan untuk Embu berpasangan/beregu.
        if (($is_berpasangan === 1 || $is_beregu === 1) && empty($foto_merah_2)) {
            $foto_merah_2 = getLogoKontingen($pdo, $kontingen_merah);
        }
        if (($is_berpasangan === 1 || $is_beregu === 1) && empty($foto_putih_2)) {
            $foto_putih_2 = getLogoKontingen($pdo, $kontingen_putih);
        }

        if (empty($foto_1)) $foto_1 = $foto_merah_1 ?: $foto_putih_1;
        if (($is_berpasangan === 1 || $is_beregu === 1) && empty($foto_2)) {
            $foto_2 = $foto_merah_2 ?: $foto_putih_2;
        }
        if ($is_single_embu_v32) $foto_2 = '';

        $active_corner = strtolower(trim($_POST['active_corner'] ?? 'merah'));
        if (!in_array($active_corner, ['merah', 'putih'], true)) $active_corner = 'merah';

        try {
            $stResetFinal = $pdo->prepare("DELETE FROM penilaian_embu_disahkan WHERE court_id = ? AND peserta_id = ? AND sudut = ?");
            $stResetFinal->execute([$court_id, $peserta_id, $active_corner]);
        } catch (\Throwable $e) {}
        // OPTIMASI A2: schema session_matras diasumsikan sudah lengkap; tidak ada ALTER/SHOW COLUMNS saat pertandingan.

        // RANDORI WARNING v1: simpan konteks lama agar ringkasan peringatan
        // dapat diganti sesuai partai yang benar ketika PANGGIL KE MATRAS.
        $prev_session_peserta = 0;
        try {
            $stPrevWarn = $pdo->prepare("SELECT peserta_id FROM session_matras WHERE court_id = ? LIMIT 1");
            $stPrevWarn->execute([$court_id]);
            $prev_session_peserta = (int)$stPrevWarn->fetchColumn();
        } catch (Throwable $e) {}

        $stmt = $pdo->prepare("
            INSERT INTO session_matras (
                court_id, peserta_id, kategori, nama, kontingen, 
                nama_merah, kontingen_merah, nama_putih, kontingen_putih, 
                total_nilai_merah, total_nilai_putih, pemenang, 
                foto_1, foto_2, foto_merah_1, foto_merah_2, foto_putih_1, foto_putih_2, logo_kontingen,
                is_randori, is_beregu, is_berpasangan, active_corner
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                peserta_id = VALUES(peserta_id),
                kategori = VALUES(kategori),
                nama = VALUES(nama),
                kontingen = VALUES(kontingen),
                nama_merah = VALUES(nama_merah),
                kontingen_merah = VALUES(kontingen_merah),
                nama_putih = VALUES(nama_putih),
                kontingen_putih = VALUES(kontingen_putih),
                total_nilai_merah = VALUES(total_nilai_merah),
                total_nilai_putih = VALUES(total_nilai_putih),
                pemenang = VALUES(pemenang),
                foto_1 = VALUES(foto_1),
                foto_2 = VALUES(foto_2),
                foto_merah_1 = VALUES(foto_merah_1),
                foto_merah_2 = VALUES(foto_merah_2),
                foto_putih_1 = VALUES(foto_putih_1),
                foto_putih_2 = VALUES(foto_putih_2),
                logo_kontingen = VALUES(logo_kontingen),
                is_randori = VALUES(is_randori),
                is_beregu = VALUES(is_beregu),
                is_berpasangan = VALUES(is_berpasangan),
                active_corner = VALUES(active_corner),
                is_published = 0
        ");
        
        $stmt->execute([
            $court_id, $peserta_id, $kategori, $nama, $kontingen,
            $nama_merah, $kontingen_merah, $nama_putih, $kontingen_putih,
            $total_nilai_merah, $total_nilai_putih, $pemenang,
            $foto_1, $foto_2, $foto_merah_1, $foto_merah_2, $foto_putih_1, $foto_putih_2, $logo_kontingen,
            $is_randori, $is_beregu, $is_berpasangan, $active_corner
        ]);

        // ============================================================
        // V32 PANGGIL KE MATRAS = SATU SUMBER STATUS AKTIF
        // Dashboard Wasit / Official membaca status ACTIVE dari tabel ini.
        // ============================================================
        try {
            $stEnsureAssignmentV32 = $pdo->prepare(
                "INSERT IGNORE INTO panitera_assignment_state (court_id, rundown_id, status)
                 VALUES (?, ?, 'queued')"
            );
            $stEnsureAssignmentV32->execute([$court_id, $peserta_id]);

            // Hanya satu partai ACTIVE per Court.
            $stReleaseOldActiveV32 = $pdo->prepare(
                "UPDATE panitera_assignment_state
                 SET status='queued', finished_at=NULL
                 WHERE court_id=? AND status='active' AND rundown_id<>?"
            );
            $stReleaseOldActiveV32->execute([$court_id, $peserta_id]);

            // Aktifkan partai yang benar-benar dipanggil.
            try {
                $stActivateAssignmentV32 = $pdo->prepare(
                    "UPDATE panitera_assignment_state
                     SET status='active', started_at=COALESCE(started_at,NOW()), finished_at=NULL
                     WHERE court_id=? AND rundown_id=?"
                );
                $stActivateAssignmentV32->execute([$court_id, $peserta_id]);
            } catch (Throwable $eStartedAtV32) {
                // Fallback schema lama.
                $stActivateAssignmentV32 = $pdo->prepare(
                    "UPDATE panitera_assignment_state
                     SET status='active', finished_at=NULL
                     WHERE court_id=? AND rundown_id=?"
                );
                $stActivateAssignmentV32->execute([$court_id, $peserta_id]);
            }

            $stVerifyAssignmentV32 = $pdo->prepare(
                "SELECT status FROM panitera_assignment_state
                 WHERE court_id=? AND rundown_id=? LIMIT 1"
            );
            $stVerifyAssignmentV32->execute([$court_id, $peserta_id]);
            $assignmentStatusV32 = strtolower(trim((string)$stVerifyAssignmentV32->fetchColumn()));
            if ($assignmentStatusV32 !== 'active') {
                throw new RuntimeException('Status penugasan belum ACTIVE.');
            }
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Session matras tersimpan, tetapi penugasan Dashboard Wasit gagal diaktifkan: '.$e->getMessage()
            );
        }

        // Layar TV membaca session_matras lewat api_tv_snapshot.php.
        // Verifikasi server-side agar tidak mengirim response success palsu.
        $stVerifyTvV32 = $pdo->prepare(
            "SELECT peserta_id FROM session_matras WHERE court_id=? LIMIT 1"
        );
        $stVerifyTvV32->execute([$court_id]);
        if ((int)$stVerifyTvV32->fetchColumn() !== $peserta_id) {
            throw new RuntimeException('Session Layar TV belum menunjuk peserta yang dipanggil.');
        }

        // Peringatan Randori melekat pada rundown_id/peserta_id, bukan pada Court saja.
        // Saat partai dipanggil kembali, ringkasan lama partai tersebut dipulihkan dari log audit.
        if ($is_randori === 1) {
            try {
                $warnSummary = randoriWarningBuildSummary($pdo, $court_id, $peserta_id);
                $warnLast = randoriWarningLatestActive($pdo, $court_id, $peserta_id);
                randoriWarningSyncSession($pdo, $court_id, $peserta_id, $warnSummary, $warnLast);
            } catch (Throwable $e) {
                // Jika migrasi warning belum dijalankan, PANGGIL KE MATRAS tetap boleh berjalan.
            }
        }


        // Pada Embu Beregu, panggilan awal TV hanya menampilkan logo + nama kontingen.
        // Setelah PRESENSI selesai, mode akan berubah menjadi 'team' dan TV kembali
        // menampilkan logo + seluruh foto anggota regu.
        try {
            $modeTv = ($is_beregu === 1 && $is_randori === 0) ? 'intro' : 'team';
            $stTvState = $pdo->prepare("INSERT INTO tv_presensi_state (court_id,peserta_id,mode,nama_atlet,foto_atlet,urutan_atlet,total_atlet)
                                       VALUES (?,?,?,NULL,NULL,0,0)
                                       ON DUPLICATE KEY UPDATE peserta_id=VALUES(peserta_id), mode=VALUES(mode), nama_atlet=NULL, foto_atlet=NULL, urutan_atlet=0, total_atlet=0");
            $stTvState->execute([$court_id, $peserta_id, $modeTv]);
        } catch (Throwable $e) {}

        // V42: sebelum Panitera membaca nama Juri, promosikan assignment
        // "berikutnya" yang memang sudah waktunya aktif.
        $promotedPanelV42 = 0;
        if ($is_randori !== 1) {
            $promotedPanelV42 = ipV42PromoteFinishedPendingJudges($pdo,$court_id);
        }

        // Response PANGGIL tetap sederhana/stabil. Daftar nama dibaca sesudahnya
        // melalui endpoint get_panel_wasit_aktif yang sekarang sudah sinkron pending->aktif.
        echo json_encode([
            'status' => 'success',
            'message' => 'Peserta aktif di Dashboard Wasit & Layar TV.',
            'assignment_active' => true,
            'tv_session_active' => true,
            'court_id' => $court_id,
            'peserta_id' => $peserta_id,
            'panel_promoted' => $promotedPanelV42 ?? 0,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (\Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    } finally {if($mk139CallLock)try{$pdo->query("SELECT RELEASE_LOCK(CONCAT('mk139:',SHA1(DATABASE())))");}catch(Throwable $ignored){}}
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sync_randori_tv') {
    header('Content-Type: application/json');
    try {
        $court_id = (int)$_POST['court_id'];
        $skor_merah = (int)($_POST['skor_merah'] ?? 0);
        $skor_putih = (int)($_POST['skor_putih'] ?? 0);

        // Live sync hanya boleh memperbarui skor SELAMA hasil belum dipublish.
        // Request skor yang terlambat tidak boleh menghapus/menimpa pemenang final.
        $stmt = $pdo->prepare("UPDATE session_matras
                               SET total_nilai_merah = ?, total_nilai_putih = ?
                               WHERE court_id = ? AND COALESCE(is_published, 0) = 0");
        $stmt->execute([$skor_merah, $skor_putih, $court_id]);

        echo json_encode(['status' => 'success']);
    } catch (\Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}


// ============================================================================
// V50.7 — HARD REALTIME JUDGE SNAPSHOT (POST / READ ONLY)
// ----------------------------------------------------------------------------
// Jalur khusus Panitera untuk membaca nilai Juri terbaru langsung dari
// penilaian_sementara. POST digunakan agar proxy/browser/shared-host cache
// tidak ikut campur. Endpoint ini TIDAK melakukan UPDATE/INSERT/DELETE.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'live_judge_snapshot_v507') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
    header('Pragma: no-cache');
    header('Expires: 0');

    try {
        if (!$is_admin_login && !$is_panitera_login && !$is_wasit_login) {
            http_response_code(403);
            throw new RuntimeException('Sesi tidak valid.');
        }

        $courtV507 = max(1, (int)($_POST['court_id'] ?? 0));
        $pesertaV507 = max(0, (int)($_POST['peserta_id'] ?? 0));
        $sudutV507 = strtolower(trim((string)($_POST['sudut'] ?? 'merah')));
        if ($sudutV507 === 'aka') $sudutV507 = 'merah';
        if ($sudutV507 === 'shiro') $sudutV507 = 'putih';
        if (!in_array($sudutV507, ['merah','putih'], true)) $sudutV507 = 'merah';

        if ($pesertaV507 <= 0) {
            throw new RuntimeException('Peserta aktif tidak valid.');
        }

        $isTandokuV507 = false;
        try {
            $qV507 = $pdo->prepare("
                SELECT mk.nama_kategori
                FROM rundown_detail rd
                LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                WHERE rd.id=?
                LIMIT 1
            ");
            $qV507->execute([$pesertaV507]);
            $katV507 = strtolower(trim((string)($qV507->fetchColumn() ?: '')));
            $isTandokuV507 = (strpos($katV507, 'tandoku') !== false);
        } catch (Throwable $e) {}

        if ($isTandokuV507) {
            $qV507 = $pdo->prepare("
                SELECT posisi_juri,nilai_komposisi,nilai_teknik,sudut
                FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=?
                ORDER BY posisi_juri ASC,
                         CASE WHEN LOWER(TRIM(COALESCE(sudut,'')))=? THEN 0 ELSE 1 END ASC
            ");
            $qV507->execute([$courtV507,$pesertaV507,$sudutV507]);
        } else {
            $qV507 = $pdo->prepare("
                SELECT posisi_juri,nilai_komposisi,nilai_teknik,sudut
                FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=? AND sudut=?
                ORDER BY posisi_juri ASC
            ");
            $qV507->execute([$courtV507,$pesertaV507,$sudutV507]);
        }

        $rowsV507 = [];
        $seenV507 = [];

        foreach (($qV507->fetchAll(PDO::FETCH_ASSOC) ?: []) as $rV507) {
            $posV507 = (int)($rV507['posisi_juri'] ?? 0);
            $kV507 = (float)($rV507['nilai_komposisi'] ?? 0);
            $tV507 = (float)($rV507['nilai_teknik'] ?? 0);

            if ($posV507 <= 0) continue;
            if ($isTandokuV507 && isset($seenV507[$posV507])) continue;
            if ($kV507 == 0.0 && $tV507 == 0.0) continue;

            $seenV507[$posV507] = true;
            $rowsV507[] = [
                'posisi_juri'=>$posV507,
                'k'=>$kV507,
                't'=>$tV507,
                'sudut'=>strtolower(trim((string)($rV507['sudut'] ?? $sudutV507))),
            ];
        }

        echo json_encode([
            'status'=>'success',
            'court_id'=>$courtV507,
            'peserta_id'=>$pesertaV507,
            'sudut'=>$sudutV507,
            'is_tandoku'=>$isTandokuV507,
            'rows'=>$rowsV507,
            'row_count'=>count($rowsV507),
            'server_ms'=>(int)round(microtime(true)*1000),
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

    } catch (Throwable $e) {
        if (http_response_code() < 400) http_response_code(400);
        echo json_encode([
            'status'=>'error',
            'message'=>$e->getMessage(),
            'rows'=>[],
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// ============================================================================
// V45 — DIRECT LIVE JUDGE ROWS
// ----------------------------------------------------------------------------
// Dashboard Wasit menulis nilai authoritative ke penilaian_sementara.
// Input Penilaian membaca tabel YANG SAMA tanpa melewati hasil_embu/denda/fallback.
// Endpoint ini sengaja minimal agar live score tidak dapat gagal karena modul lain.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_live_judge_rows_v45') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    try {
        $courtIdV45 = max(1, (int)($_GET['court_id'] ?? 1));
        $pesertaIdV45 = max(0, (int)($_GET['peserta_id'] ?? 0));
        $sudutV45 = strtolower(trim((string)($_GET['sudut'] ?? 'merah')));
        if ($sudutV45 === 'aka') $sudutV45 = 'merah';
        if ($sudutV45 === 'shiro') $sudutV45 = 'putih';
        if (!in_array($sudutV45,['merah','putih'],true)) $sudutV45 = 'merah';

        if ($pesertaIdV45 <= 0) {
            throw new RuntimeException('Peserta live score tidak valid.');
        }

        $activePesertaV45 = 0;
        $activeCornerV45 = 'merah';
        try {
            $stCtxV45 = $pdo->prepare("SELECT peserta_id,active_corner,is_randori FROM session_matras WHERE court_id=? LIMIT 1");
            $stCtxV45->execute([$courtIdV45]);
            if ($ctxV45 = $stCtxV45->fetch(PDO::FETCH_ASSOC)) {
                $activePesertaV45 = (int)($ctxV45['peserta_id'] ?? 0);
                $activeCornerV45 = strtolower(trim((string)($ctxV45['active_corner'] ?? 'merah')));
                if ($activeCornerV45 === 'aka') $activeCornerV45 = 'merah';
                if ($activeCornerV45 === 'shiro') $activeCornerV45 = 'putih';
            }
        } catch (Throwable $e) {}

        // V50.6: Tandoku adalah SATU penampilan. Jangan bergantung pada label
        // sudut legacy karena Dashboard/riwayat lama dapat menyimpan merah/putih
        // berbeda walaupun peserta yang dinilai sama.
        $isTandokuV506 = false;
        try {
            $stKindV506 = $pdo->prepare("
                SELECT mk.nama_kategori
                FROM rundown_detail rd
                LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                WHERE rd.id=?
                LIMIT 1
            ");
            $stKindV506->execute([$pesertaIdV45]);
            $katV506 = strtolower(trim((string)$stKindV506->fetchColumn()));
            $isTandokuV506 = (strpos($katV506,'tandoku') !== false);
        } catch (Throwable $e) {}

        if ($isTandokuV506) {
            $stRowsV45 = $pdo->prepare("
                SELECT posisi_juri,nilai_komposisi,nilai_teknik,sudut
                FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=?
                ORDER BY posisi_juri ASC,
                         CASE WHEN LOWER(TRIM(COALESCE(sudut,'')))=? THEN 0 ELSE 1 END ASC
            ");
            $stRowsV45->execute([$courtIdV45,$pesertaIdV45,$sudutV45]);
        } else {
            $stRowsV45 = $pdo->prepare("
                SELECT posisi_juri,nilai_komposisi,nilai_teknik,sudut
                FROM penilaian_sementara
                WHERE court_id=? AND peserta_id=? AND sudut=?
                ORDER BY posisi_juri ASC
            ");
            $stRowsV45->execute([$courtIdV45,$pesertaIdV45,$sudutV45]);
        }

        $rowsV45 = [];
        $seenPosV506 = [];
        foreach ($stRowsV45->fetchAll(PDO::FETCH_ASSOC) as $rV45) {
            $posV45 = (int)($rV45['posisi_juri'] ?? 0);
            $kV45 = (float)($rV45['nilai_komposisi'] ?? 0);
            $tV45 = (float)($rV45['nilai_teknik'] ?? 0);
            if ($posV45 <= 0) continue;

            // Untuk Tandoku cukup satu row valid per posisi Juri.
            if ($isTandokuV506 && isset($seenPosV506[$posV45])) continue;

            // 0/0 adalah placeholder legacy, bukan nilai Juri.
            $validV45 = !($kV45 == 0.0 && $tV45 == 0.0);
            if (!$validV45) continue;

            $seenPosV506[$posV45] = true;
            $rowsV45[] = [
                'posisi_juri'=>$posV45,
                'k'=>$kV45,
                't'=>$tV45,
                'sudut'=>strtolower(trim((string)($rV45['sudut'] ?? $sudutV45))),
            ];
        }

        echo json_encode([
            'status'=>'success',
            'court_id'=>$courtIdV45,
            'peserta_id'=>$pesertaIdV45,
            'sudut'=>$sudutV45,
            'active_peserta_id'=>$activePesertaV45,
            'active_corner'=>$activeCornerV45,
            'context_match'=>($activePesertaV45 <= 0 || $activePesertaV45 === $pesertaIdV45),
            'is_tandoku'=>$isTandokuV506,
            'row_count'=>count($rowsV45),
            'rows'=>$rowsV45,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode([
            'status'=>'error',
            'message'=>$e->getMessage(),
            'rows'=>[],
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_live_scores') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    try {
        $court_id = max(1, (int)($_GET['court_id'] ?? 1));
        $peserta_id = max(0, (int)($_GET['peserta_id'] ?? 0));
        $final_only = (int)($_GET['final_only'] ?? 0) === 1;

        if ($peserta_id <= 0) {
            throw new RuntimeException('Peserta live score tidak valid.');
        }

        $corners = ['merah', 'putih'];
        $result_data = [];

        if ($final_only) {
            $stFinal = $pdo->prepare("SELECT sudut, nilai_murni, denda, total_nilai, detail_juri FROM penilaian_embu_disahkan WHERE court_id = ? AND peserta_id = ?");
            $stFinal->execute([$court_id, $peserta_id]);
            $finalRows = [];
            foreach ($stFinal->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                $key = strtolower(trim($fr['sudut'] ?? ''));
                if (in_array($key, $corners, true)) $finalRows[$key] = $fr;
            }

            foreach ($corners as $s) {
                $fr = $finalRows[$s] ?? null;
                $detailFinal = [];
                if ($fr && !empty($fr['detail_juri'])) {
                    $decodedFinal = json_decode($fr['detail_juri'], true);
                    if (is_array($decodedFinal)) {
                        foreach ($decodedFinal as $dj) {
                            if (!is_array($dj)) continue;
                            $pos = (int)($dj['juri'] ?? $dj['posisi'] ?? 0);
                            if ($pos <= 0) continue;
                            $detailFinal[] = embuBuildKtDetailRow(
                                $pos,
                                embuJudgeKFromDetail($dj),
                                embuJudgeTFromDetail($dj),
                                !empty($dj['dianulir'])
                            );
                        }
                    }
                }
                $result_data[$s] = [
                    'detail' => $detailFinal,
                    'nilai_murni' => $fr ? (float)$fr['nilai_murni'] : 0.0,
                    'denda' => $fr ? (float)$fr['denda'] : 0.0,
                    'total' => $fr ? (float)$fr['total_nilai'] : 0.0,
                    'disahkan' => $fr !== null
                ];
            }

            echo json_encode(['status' => 'success', 'scores' => $result_data]);
            exit;
        }

        $em_res = null;
        $st_em = $pdo->prepare("SELECT * FROM hasil_embu WHERE peserta_id = ? ORDER BY id DESC LIMIT 1");
        $st_em->execute([$peserta_id]);
        $em_res = $st_em->fetch(PDO::FETCH_ASSOC) ?: null;

        foreach ($corners as $s) {
            // Denda harus melekat ke sudut masing-masing, bukan satu nilai global Merah/Putih.
            $dendaState = embuDendaStateRead($pdo, $court_id, $peserta_id, $s);
            $denda = (float)$dendaState['total'];
            // Histori lama tanpa embu_denda_state: jika sudut sudah disahkan, ambil denda final per sudut.
            if ($denda <= 0) {
                try {
                    $stDf = $pdo->prepare("SELECT denda FROM penilaian_embu_disahkan WHERE court_id=? AND peserta_id=? AND sudut=? LIMIT 1");
                    $stDf->execute([$court_id,$peserta_id,$s]);
                    $vDf = $stDf->fetchColumn();
                    if ($vDf !== false) $denda = max(0.0, (float)$vDf);
                } catch (Throwable $e) {}
            }
            $detail = [];
            $subtotalTerisi = [];

            $stmt = $pdo->prepare("SELECT posisi_juri, nilai_komposisi, nilai_teknik FROM penilaian_sementara WHERE court_id = ? AND peserta_id = ? AND sudut = ? ORDER BY posisi_juri ASC");
            $stmt->execute([$court_id, $peserta_id, $s]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($rows)) {
                foreach ($rows as $r) {
                    $pos = (int)$r['posisi_juri'];
                    $nk = (float)$r['nilai_komposisi'];
                    $nt = (float)$r['nilai_teknik'];
                    $sub = $nk; // K sudah merupakan total 10 komponen; T tidak ditambahkan lagi.
                    if ($nk > 0 || $nt > 0) {
                        $detail[] = embuBuildKtDetailRow($pos, $nk, $nt, false);
                        $subtotalTerisi[] = ['index' => count($detail) - 1, 'subtotal' => $sub];
                    }
                }
            } else {
                $raw_json = ($s === 'putih') ? ($em_res['detail_juri_putih'] ?? '') : ($em_res['detail_juri_merah'] ?? $em_res['detail_juri'] ?? '');
                if (!empty($raw_json) && $raw_json !== '[]') {
                    $decoded = json_decode($raw_json, true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $dj) {
                            if (!is_array($dj)) continue;
                            $nk = embuJudgeKFromDetail($dj);
                            $nt = embuJudgeTFromDetail($dj);
                            $posisi = (int)($dj['juri'] ?? $dj['posisi'] ?? 1);
                            $sub = $nk;
                            if ($nk > 0 || $nt > 0) {
                                $detail[] = embuBuildKtDetailRow($posisi, $nk, $nt, !empty($dj['dianulir']));
                                $subtotalTerisi[] = ['index' => count($detail) - 1, 'subtotal' => $sub];
                            }
                        }
                    }
                }
            }

            $nilaiMurni = 0.0;
            if (count($subtotalTerisi) === 5) {
                usort($subtotalTerisi, function($a, $b) {
                    if ($a['subtotal'] == $b['subtotal']) return $a['index'] <=> $b['index'];
                    return $a['subtotal'] <=> $b['subtotal'];
                });
                if (isset($detail[$subtotalTerisi[0]['index']])) $detail[$subtotalTerisi[0]['index']]['dianulir'] = true;
                if (isset($detail[$subtotalTerisi[4]['index']])) $detail[$subtotalTerisi[4]['index']]['dianulir'] = true;
                for ($x = 1; $x <= 3; $x++) {
                    $nilaiMurni += (float)$subtotalTerisi[$x]['subtotal'];
                }
            } else {
                foreach ($subtotalTerisi as $sv) {
                    $nilaiMurni += (float)$sv['subtotal'];
                }
            }
            $total = max(0, $nilaiMurni - $denda);

            $result_data[$s] = [
                'detail' => $detail,
                'nilai_murni' => $nilaiMurni,
                'denda' => $denda,
                'total' => $total
            ];
        }

        echo json_encode(['status' => 'success', 'scores' => $result_data]);
    } catch (\Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_temp_embu') {
    header('Content-Type: application/json');
    try {
        // V139: reject old browser context before any score write.
        $mk139Rid=(int)($_POST['peserta_id']??0);$mk139Court=(int)($_POST['court_id']??1);
        if($mk139Rid>0){$mk139St=$pdo->prepare('SELECT court FROM rundown_detail WHERE id=?');$mk139St->execute([$mk139Rid]);if((int)$mk139St->fetchColumn()!==$mk139Court)throw new RuntimeException('Partai telah berpindah Court. Muat ulang Input Penilaian sebelum menyimpan.');}

        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $peserta_id = (int)$_POST['peserta_id'];
        $sudut = strtolower(trim($_POST['sudut'] ?? 'merah'));
        if (!in_array($sudut, ['merah', 'putih'])) $sudut = 'merah';

        $dendaManual = max(0, (float)($_POST['denda_manual'] ?? $_POST['denda'] ?? 0));
        $dendaWaktu = max(0, (float)($_POST['denda_waktu'] ?? 0));
        $waktuTerpakai = isset($_POST['waktu_terpakai_detik']) && $_POST['waktu_terpakai_detik'] !== ''
            ? max(0, (int)$_POST['waktu_terpakai_detik'])
            : null;
        $denda = $dendaManual + $dendaWaktu;
        $komposisi = $_POST['komposisi'] ?? [];
        $teknik = $_POST['teknik'] ?? [];
        $kt_version = (int)($_POST['kt_version'] ?? 0);
        if ($kt_version !== 2) throw new RuntimeException('Format K/T lama terdeteksi. Silakan reload halaman Input Penilaian.');

        if ($peserta_id > 0) {
            $pdo->beginTransaction();
            embuDendaStateSave($pdo, $court_id, $peserta_id, $sudut, $dendaManual, $dendaWaktu, $waktuTerpakai);
            $maxJuri = max(count($komposisi), count($teknik));
            $detail = [];
            $subtotalTerisi = [];

            for ($i = 0; $i < $maxJuri; $i++) {
                $posisi = $i + 1;

                // V44 ANTI-RACE:
                // Slot kosong pada form Panitera BUKAN perintah menghapus nilai Wasit.
                // Penghapusan hanya boleh melalui endpoint BONGKAR NILAI.
                // Ini mencegah request save_temp yang terlambat menimpa nilai Juri
                // yang baru saja COMMIT dari dashboard_wasit.php menjadi 0/0.
                $rawK = trim((string)($komposisi[$i] ?? ''));
                $rawT = trim((string)($teknik[$i] ?? ''));

                if ($rawK === '' || $rawT === '') {
                    continue;
                }

                $nk = (float)$rawK;
                $nt = (float)$rawT;

                $stmt = $pdo->prepare("INSERT INTO penilaian_sementara (court_id, posisi_juri,peserta_id,sudut,nilai_komposisi,nilai_teknik)
                                       VALUES (?, ?, ?, ?, ?, ?)
                                       ON DUPLICATE KEY UPDATE
                                           nilai_komposisi=VALUES(nilai_komposisi),
                                           nilai_teknik=VALUES(nilai_teknik)");
                $stmt->execute([$court_id, $posisi, $peserta_id, $sudut, $nk, $nt]);

                $subtotal = $nk; // K = total resmi juri; T khusus tie-break.
                $detail[] = embuBuildKtDetailRow($posisi, $nk, $nt, false);
                $subtotalTerisi[] = ['index' => count($detail) - 1, 'subtotal' => $subtotal];
            }

            $nilaiMurni = 0.0;
            if (count($subtotalTerisi) === 5) {
                usort($subtotalTerisi, function($a, $b) {
                    if ($a['subtotal'] == $b['subtotal']) return $a['index'] <=> $b['index'];
                    return $a['subtotal'] <=> $b['subtotal'];
                });
                if (isset($detail[$subtotalTerisi[0]['index']])) $detail[$subtotalTerisi[0]['index']]['dianulir'] = true;
                if (isset($detail[$subtotalTerisi[4]['index']])) $detail[$subtotalTerisi[4]['index']]['dianulir'] = true;
                for ($x = 1; $x <= 3; $x++) {
                    $nilaiMurni += (float)$subtotalTerisi[$x]['subtotal'];
                }
            } else {
                foreach ($subtotalTerisi as $sv) {
                    $nilaiMurni += (float)$sv['subtotal'];
                }
            }
            $total = max(0, $nilaiMurni - $denda);
            $detailJson = json_encode($detail, JSON_UNESCAPED_UNICODE);

            if ($kelas_id > 0) {
                $stmtCek = $pdo->prepare("SELECT * FROM hasil_embu WHERE peserta_id=? AND kelas_id=? ORDER BY id DESC LIMIT 1");
                $stmtCek->execute([$peserta_id, $kelas_id]);
                $existingRow = $stmtCek->fetch(PDO::FETCH_ASSOC);

                if ($existingRow) {
                    $id_hasil = $existingRow['id'];
                    if ($sudut === 'putih') {
                        $pdo->prepare("UPDATE hasil_embu SET total_nilai_putih = ?, total_nilai = ?, detail_juri_putih = ? WHERE id = ?")->execute([$total, $total, $detailJson, $id_hasil]);
                    } else {
                        $pdo->prepare("UPDATE hasil_embu SET total_nilai_merah = ?, total_nilai = ?, detail_juri_merah = ?, detail_juri = ? WHERE id = ?")->execute([$total, $total, $detailJson, $detailJson, $id_hasil]);
                    }
                } else {
                    if (count($detail) > 0) {
                        $t_merah = ($sudut === 'merah') ? $total : 0.00;
                        $t_putih = ($sudut === 'putih') ? $total : 0.00;
                        $m_detail = ($sudut === 'merah') ? $detailJson : null;
                        $p_detail = ($sudut === 'putih') ? $detailJson : null;
                        $pdo->prepare("INSERT INTO hasil_embu (peserta_id, kelas_id, total_nilai, total_nilai_merah, total_nilai_putih, denda, detail_juri, detail_juri_merah, detail_juri_putih) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                            ->execute([$peserta_id, $kelas_id, $total, $t_merah, $t_putih, $denda, $m_detail, $m_detail, $p_detail]);
                    }
                }
            }

            $pdo->commit();
        }
        echo json_encode(['status' => 'success']);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}


// --------------------------------------------------------------------------
// RANDORI WARNING v1 - TAMBAH / UNDO PERINGATAN
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_randori_warning') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $sudut = strtolower(trim((string)($_POST['sudut'] ?? 'merah')));
        $jenis = strtoupper(trim((string)($_POST['jenis'] ?? '')));
        if (!in_array($sudut, ['merah','putih'], true)) throw new RuntimeException('Sudut Randori tidak valid.');

        $allowed = randoriWarningAllowedTypes();
        if (!isset($allowed[$jenis])) throw new RuntimeException('Jenis peringatan tidak valid.');
        if ($kelas_id <= 0 || $peserta_id <= 0) throw new RuntimeException('Data pertandingan Randori tidak valid.');
        assertGameInputAllowed($pdo, $peserta_id);

        $stSession = $pdo->prepare("SELECT peserta_id, is_randori FROM session_matras WHERE court_id = ? LIMIT 1");
        $stSession->execute([$court_id]);
        $sessionRow = $stSession->fetch(PDO::FETCH_ASSOC);
        if (!$sessionRow || (int)($sessionRow['peserta_id'] ?? 0) !== $peserta_id || (int)($sessionRow['is_randori'] ?? 0) !== 1) {
            throw new RuntimeException('Partai Randori belum aktif di matras. Klik PANGGIL KE MATRAS terlebih dahulu.');
        }

        $pdo->beginTransaction();
        $st = $pdo->prepare("INSERT INTO randori_warning_log
            (court_id, kelas_id, peserta_id, sudut, jenis_pelanggaran, source)
            VALUES (?, ?, ?, ?, ?, 'INPUT_PENILAIAN')");
        $st->execute([$court_id, $kelas_id, $peserta_id, $sudut, $jenis]);
        $warningId = (int)$pdo->lastInsertId();

        $summary = randoriWarningBuildSummary($pdo, $court_id, $peserta_id);
        $last = [
            'id' => $warningId,
            'sudut' => $sudut,
            'jenis' => $jenis,
            'label' => $allowed[$jenis],
            'created_at' => date('Y-m-d H:i:s'),
        ];
        randoriWarningSyncSession($pdo, $court_id, $peserta_id, $summary, $last);
        $pdo->commit();

        echo json_encode([
            'status'=>'success',
            'message'=>'Peringatan dicatat untuk Pita ' . ucfirst($sudut) . '.',
            'warnings'=>$summary,
            'last'=>$last,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'undo_randori_warning') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $sudut = strtolower(trim((string)($_POST['sudut'] ?? 'merah')));
        if (!in_array($sudut, ['merah','putih'], true)) throw new RuntimeException('Sudut Randori tidak valid.');
        if ($peserta_id <= 0) throw new RuntimeException('Data pertandingan Randori tidak valid.');

        $pdo->beginTransaction();
        $stLast = $pdo->prepare("SELECT id, jenis_pelanggaran
                                 FROM randori_warning_log
                                 WHERE court_id = ? AND peserta_id = ? AND sudut = ? AND cancelled_at IS NULL
                                 ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $stLast->execute([$court_id, $peserta_id, $sudut]);
        $rowLast = $stLast->fetch(PDO::FETCH_ASSOC);
        if (!$rowLast) throw new RuntimeException('Belum ada peringatan aktif yang dapat dibatalkan pada Pita ' . ucfirst($sudut) . '.');

        $stCancel = $pdo->prepare("UPDATE randori_warning_log SET cancelled_at = NOW() WHERE id = ? AND cancelled_at IS NULL");
        $stCancel->execute([(int)$rowLast['id']]);

        $summary = randoriWarningBuildSummary($pdo, $court_id, $peserta_id);
        $labels = randoriWarningAllowedTypes();
        $jenisBatal = strtoupper((string)($rowLast['jenis_pelanggaran'] ?? ''));
        // Simpan event UNDO sebagai event terakhir agar TV perangkat lain tidak
        // menganggap warning aktif sebelumnya sebagai warning baru.
        $last = [
            'id' => (int)$rowLast['id'],
            'sudut' => $sudut,
            'jenis' => $jenisBatal,
            'label' => $labels[$jenisBatal] ?? $jenisBatal,
            'action' => 'undo',
            'created_at' => date('Y-m-d H:i:s'),
        ];
        randoriWarningSyncSession($pdo, $court_id, $peserta_id, $summary, $last);
        $pdo->commit();

        echo json_encode([
            'status'=>'success',
            'message'=>'Peringatan terakhir dibatalkan untuk Pita ' . ucfirst($sudut) . '.',
            'warnings'=>$summary,
            'last'=>$last,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_randori_score') {
    header('Content-Type: application/json');
    try {
        // V139: reject old browser context before any score write.
        $mk139Rid=(int)($_POST['peserta_id']??0);$mk139Court=(int)($_POST['court_id']??1);
        if($mk139Rid>0){$mk139St=$pdo->prepare('SELECT court FROM rundown_detail WHERE id=?');$mk139St->execute([$mk139Rid]);if((int)$mk139St->fetchColumn()!==$mk139Court)throw new RuntimeException('Partai telah berpindah Court. Muat ulang Input Penilaian sebelum menyimpan.');}

        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)$_POST['kelas_id'];
        $peserta_id = (int)$_POST['peserta_id']; 
        $skor_merah = max(0, (int)($_POST['skor_merah'] ?? 0));
        $skor_putih = max(0, (int)($_POST['skor_putih'] ?? 0));

        if ($peserta_id <= 0) throw new Exception('Data peserta/partai randori tidak valid.');
        assertGameInputAllowed($pdo, $peserta_id);

        $pemenang_randori = null;
        if ($skor_merah > $skor_putih) $pemenang_randori = 'merah';
        elseif ($skor_putih > $skor_merah) $pemenang_randori = 'putih';
        else $pemenang_randori = 'imbang';

        $pdo->beginTransaction();
        
        $stRd = $pdo->prepare("SELECT * FROM rundown_detail WHERE id = ? LIMIT 1");
        $stRd->execute([$peserta_id]);
        $rd = $stRd->fetch(PDO::FETCH_ASSOC);

        if (!$rd) throw new Exception('Data rundown partai tidak ditemukan.');

        $stmt = $pdo->prepare("UPDATE hasil_drawing SET skor_merah = ?, skor_putih = ?, status = 'Selesai' WHERE kelas_id = ? AND (nomor_undian = ? OR id = ?)");
        $stmt->execute([$skor_merah, $skor_putih, $rd['master_kelas_id'], $rd['urutan'], $peserta_id]);
        
        // Simpan skor ke log bagan. Kegagalan logging tidak boleh menggagalkan penyimpanan skor utama.
        try {
            // Ambil ID game HANYA dari keterangan_partai.
            // Jangan memindai atlet_merah/atlet_putih karena isinya bisa berupa
            // "Pemenang G-x" / "Kalah G-x" dan dapat membuat skor masuk ke game yang salah.
            $m_id = '';
            if (preg_match('/\bG-?\s*(\d+)\b/i', (string)($rd['keterangan_partai'] ?? ''), $matches)) {
                $m_id = 'G-' . (int)$matches[1];
            }

            if ($m_id !== '') {
                $kelas_id_untuk_bagan = (int)($rd['master_kelas_id'] ?? $kelas_id);
                $st_bagan = $pdo->prepare("INSERT INTO log_skor_bagan (kelas_id, match_id, skor_merah, skor_putih) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE skor_merah = VALUES(skor_merah), skor_putih = VALUES(skor_putih)");
                $st_bagan->execute([$kelas_id_untuk_bagan, $m_id, $skor_merah, $skor_putih]);
            }

            // Jangan hapus G-1. Skor seluruh game harus tetap tersimpan agar bagan dapat menampilkan hasil terbaru.
        } catch (\Throwable $e) {
            // Abaikan error log bagan; skor utama tetap diproses.
        }

        // Propagasikan hasil ke seluruh jalur Double Elimination Cross sekarang juga.
        // Dengan begitu G-9/G-10/G-12 dst sudah benar sebelum halaman berpindah,
        // tanpa bergantung pada drawing_bagan.php sedang terbuka atau tidak.
        try {
            ipV5032SyncDoubleEliminationCrossRundownOnce($pdo, (int)($rd['master_kelas_id'] ?? $kelas_id));
        } catch (\Throwable $e) {}

        if ($stmt->rowCount() === 0) {
            $match_id = 1; 
            if (preg_match('/G-(\d+)/i', $rd['keterangan_partai'], $matches)) {
                $match_id = (int)$matches[1];
            }
            
            $offset = max(0, $match_id - 1);
            $kelas_id = (int)$rd['master_kelas_id'];

            $stmtId = $pdo->prepare("SELECT id FROM hasil_drawing WHERE kelas_id = ? ORDER BY id ASC LIMIT 1 OFFSET ?");
            $stmtId->bindValue(1, $kelas_id, PDO::PARAM_INT);
            $stmtId->bindValue(2, $offset, PDO::PARAM_INT);
            $stmtId->execute();
            $targetRow = $stmtId->fetch(PDO::FETCH_ASSOC);

            if ($targetRow) {
                $targetId = $targetRow['id'];
                $stmtFallback = $pdo->prepare("UPDATE hasil_drawing SET skor_merah = ?, skor_putih = ?, status = 'Selesai' WHERE id = ?");
                $stmtFallback->execute([$skor_merah, $skor_putih, $targetId]);
            }
        }

        // PERBAIKAN BUG: Simpan juga pemenangnya ke session, jangan di-NULL-kan
        $stUpdateSession = $pdo->prepare("UPDATE session_matras SET total_nilai_merah = ?, total_nilai_putih = ?, pemenang = ?, is_published = 0, is_randori = 1 WHERE court_id = ?");
        $stUpdateSession->execute([$skor_merah, $skor_putih, $pemenang_randori, $court_id]);

        $stAsg = $pdo->prepare("UPDATE panitera_assignment_state SET status='done', finished_at=NOW() WHERE court_id=? AND rundown_id=?");
        $stAsg->execute([$court_id, $peserta_id]);

        $pdo->commit();

        // Sinkronisasi medali otomatis Randori Double Elimination.
        // Aturan final:
        // - Emas/Perak: G-14 jika juara Winner Bracket menang.
        // - Jika juara Loser Bracket menang G-14, penentuan Emas/Perak di G-15.
        // - Perunggu bersama: Kalah G-13 dan Kalah G-12.
        $hasil_medali_otomatis = null;
        try {
            if (function_exists('sinkronMedaliRandoriDouble')) {
                $hasil_medali_otomatis = sinkronMedaliRandoriDouble(
                    $pdo,
                    (int)($rd['master_kelas_id'] ?? $kelas_id)
                );
            }
        } catch (\Throwable $e) {
            // Kegagalan sinkronisasi medali tidak boleh membatalkan skor pertandingan.
            error_log('Sinkronisasi medali gagal: ' . $e->getMessage());
        }
        
        // Skor berubah, tetapi struktur drawing tidak berubah.
        // Jangan memaksa regenerate rundown dari manajemen_jadwal di sini karena
        // dapat menimpa jalur Double Elimination (mis. G-9/G-10) dengan referensi lama.
        
        echo json_encode([
            'status' => 'success',
            'message' => 'Skor Randori berhasil disimpan & status partai menjadi SELESAI!',
            'pemenang' => $pemenang_randori,
            'medali' => $hasil_medali_otomatis
        ]);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_embu_score') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        // V139: reject old browser context before any score write.
        $mk139Rid=(int)($_POST['peserta_id']??0);$mk139Court=(int)($_POST['court_id']??1);
        if($mk139Rid>0){$mk139St=$pdo->prepare('SELECT court FROM rundown_detail WHERE id=?');$mk139St->execute([$mk139Rid]);if((int)$mk139St->fetchColumn()!==$mk139Court)throw new RuntimeException('Partai telah berpindah Court. Muat ulang Input Penilaian sebelum menyimpan.');}

        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $sudut = strtolower(trim((string)($_POST['sudut'] ?? 'merah')));
        if (!in_array($sudut, ['merah', 'putih'], true)) $sudut = 'merah';

        $dendaManual = max(0, (float)($_POST['denda_manual'] ?? $_POST['denda'] ?? 0));
        $dendaWaktu = max(0, (float)($_POST['denda_waktu'] ?? 0));
        $waktuTerpakai = isset($_POST['waktu_terpakai_detik']) && $_POST['waktu_terpakai_detik'] !== ''
            ? max(0, (int)$_POST['waktu_terpakai_detik'])
            : null;
        $denda = $dendaManual + $dendaWaktu;
        $komposisi = $_POST['komposisi'] ?? [];
        $teknik = $_POST['teknik'] ?? [];
        $kt_version = (int)($_POST['kt_version'] ?? 0);
        if ($kt_version !== 2) throw new RuntimeException('Format K/T lama terdeteksi. Silakan reload halaman Input Penilaian sebelum SAHKAN NILAI.');
        if ($kelas_id <= 0 || $peserta_id <= 0) throw new Exception('Kategori kelas atau data peserta tidak valid.');
        assertGameInputAllowed($pdo, $peserta_id);

        $maxJuri = max(count($komposisi), count($teknik));
        if ($maxJuri <= 0) throw new Exception('Data penilaian juri kosong.');
        for ($i = 0; $i < $maxJuri; $i++) {
            if (($komposisi[$i] ?? '') === '' || ($teknik[$i] ?? '') === '') {
                throw new Exception('Penilaian belum lengkap. Semua juri wajib memiliki nilai K dan T.');
            }
            $kCheck = (float)$komposisi[$i];
            $tCheck = (float)$teknik[$i];
            if ($kCheck < 60 || $kCheck > 100 || $tCheck < 36 || $tCheck > 60 || $tCheck > $kCheck) {
                throw new Exception('Nilai K/T Juri ' . ($i + 1) . ' tidak valid. K=total 10 komponen (60-100), T=total 6 Waza (36-60).');
            }
        }

        // V34: sistem pertandingan master_kelas adalah authoritative.
        // Adanya nilai/nama pada sudut putih dari data legacy TIDAK boleh otomatis
        // membuat Embu biasa menjadi head-to-head.
        $stRd = $pdo->prepare(
            "SELECT rd.atlet_merah, rd.atlet_putih, rd.keterangan_partai, rd.master_kelas_id,
                    COALESCE(mk.sistem_pertandingan,'') AS sistem_pertandingan
             FROM rundown_detail rd
             LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
             WHERE rd.id = ? LIMIT 1"
        );
        $stRd->execute([$peserta_id]);
        $rdData = $stRd->fetch(PDO::FETCH_ASSOC) ?: [];

        $sistemEmbuServerV34 = strtolower(trim((string)($rdData['sistem_pertandingan'] ?? '')));
        $isDoubleEmbuServerV34 = (
            strpos($sistemEmbuServerV34, 'double') !== false
            || strpos($sistemEmbuServerV34, 'eliminasi ganda') !== false
        );
        $has_white_opponent = (
            $isDoubleEmbuServerV34
            && !empty($rdData['atlet_putih'])
            && trim((string)$rdData['atlet_putih']) !== '-'
        );

        $detail = [];
        $subtotalTerisi = [];
        $tempRows = [];
        for ($i = 0; $i < $maxJuri; $i++) {
            $posisi = $i + 1;
            $nk = (float)($komposisi[$i] ?? 0);
            $nt = (float)($teknik[$i] ?? 0);
            $subtotal = $nk; // K sudah total 10 komponen.
            $detail[] = embuBuildKtDetailRow($posisi, $nk, $nt, false);
            $subtotalTerisi[] = ['index'=>$i,'subtotal'=>$subtotal];
            $tempRows[] = [$court_id,$posisi,$peserta_id,$sudut,$nk,$nt];
        }

        $nilaiMurni = 0.0;
        if (count($subtotalTerisi) === 5) {
            usort($subtotalTerisi, function($a,$b) {
                if ($a['subtotal'] == $b['subtotal']) return $a['index'] <=> $b['index'];
                return $a['subtotal'] <=> $b['subtotal'];
            });
            $detail[$subtotalTerisi[0]['index']]['dianulir'] = true;
            $detail[$subtotalTerisi[4]['index']]['dianulir'] = true;
            for ($x=1; $x<=3; $x++) $nilaiMurni += (float)$subtotalTerisi[$x]['subtotal'];
        } else {
            foreach ($subtotalTerisi as $sv) $nilaiMurni += (float)$sv['subtotal'];
        }
        $total = max(0, $nilaiMurni - $denda);
        $detailJson = json_encode($detail, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

        $pdo->beginTransaction();
        embuDendaStateSave($pdo, $court_id, $peserta_id, $sudut, $dendaManual, $dendaWaktu, $waktuTerpakai);

        // Batch UPSERT seluruh juri dalam SATU query (sebelumnya satu query per juri).
        $values = [];
        $params = [];
        foreach ($tempRows as $row) {
            $values[] = '(?,?,?,?,?,?)';
            foreach ($row as $v) $params[] = $v;
        }
        $sqlTemp = "INSERT INTO penilaian_sementara
                    (court_id,posisi_juri,peserta_id,sudut,nilai_komposisi,nilai_teknik)
                    VALUES " . implode(',', $values) . "
                    ON DUPLICATE KEY UPDATE nilai_komposisi=VALUES(nilai_komposisi), nilai_teknik=VALUES(nilai_teknik)";
        $pdo->prepare($sqlTemp)->execute($params);

        $stmtCek = $pdo->prepare("SELECT id,total_nilai_merah,total_nilai_putih,detail_juri_merah,detail_juri,pemenang FROM hasil_embu WHERE peserta_id=? AND kelas_id=? ORDER BY id DESC LIMIT 1");
        $stmtCek->execute([$peserta_id,$kelas_id]);
        $existingRow = $stmtCek->fetch(PDO::FETCH_ASSOC);

        $t_merah = $existingRow ? (float)($existingRow['total_nilai_merah'] ?? 0) : 0.0;
        $t_putih = $existingRow ? (float)($existingRow['total_nilai_putih'] ?? 0) : 0.0;
        $pemenang_str = null;
        if ($sudut === 'putih') $t_putih = $total; else $t_merah = $total;

        if ($has_white_opponent) {
            if ($sudut === 'putih' && $t_merah > 0 && $t_putih > 0) {
                if ($t_putih > $t_merah) $pemenang_str = 'putih';
                elseif ($t_merah > $t_putih) $pemenang_str = 'merah';
                else {
                    $tek_merah = calculateActiveTechniqueScore($existingRow['detail_juri_merah'] ?? $existingRow['detail_juri'] ?? '');
                    $tek_putih = calculateActiveTechniqueScore($detailJson);
                    if ($tek_putih > $tek_merah) $pemenang_str = 'putih';
                    elseif ($tek_merah > $tek_putih) $pemenang_str = 'merah';
                    else {
                        $j1_merah = getJudgeOneTechniqueScore($existingRow['detail_juri_merah'] ?? $existingRow['detail_juri'] ?? '');
                        $j1_putih = getJudgeOneTechniqueScore($detailJson);
                        if ($j1_putih > $j1_merah) $pemenang_str = 'putih';
                        elseif ($j1_merah > $j1_putih) $pemenang_str = 'merah';
                        else $pemenang_str = 'imbang';
                    }
                }
            }
        } else {
            // V34: Embu non-Double bukan duel Merah vs Putih.
            // Sisi merah hanyalah slot penyimpanan peserta, BUKAN status pemenang.
            $pemenang_str = null;
        }

        if ($existingRow) {
            $id_hasil = (int)$existingRow['id'];
            if ($sudut === 'putih') {
                $pdo->prepare("UPDATE hasil_embu SET total_nilai=?,total_nilai_merah=?,total_nilai_putih=?,denda=?,detail_juri_putih=?,pemenang=? WHERE id=?")
                    ->execute([max($t_merah,$t_putih),$t_merah,$t_putih,$denda,$detailJson,$pemenang_str,$id_hasil]);
            } else {
                $pdo->prepare("UPDATE hasil_embu SET total_nilai=?,total_nilai_merah=?,total_nilai_putih=?,denda=?,detail_juri_merah=?,detail_juri=?,pemenang=? WHERE id=?")
                    ->execute([max($t_merah,$t_putih),$t_merah,$t_putih,$denda,$detailJson,$detailJson,$pemenang_str,$id_hasil]);
            }
        } else {
            $m_detail = ($sudut === 'merah') ? $detailJson : null;
            $p_detail = ($sudut === 'putih') ? $detailJson : null;
            $pdo->prepare("INSERT INTO hasil_embu (peserta_id,kelas_id,total_nilai,total_nilai_merah,total_nilai_putih,denda,detail_juri,detail_juri_merah,detail_juri_putih,pemenang)
                           VALUES (?,?,?,?,?,?,?,?,?,?)")
                ->execute([$peserta_id,$kelas_id,max($t_merah,$t_putih),$t_merah,$t_putih,$denda,$m_detail,$m_detail,$p_detail,$pemenang_str]);
        }

        // Session TV: pakai nama rundown yang sudah dibaca; tidak query ulang.
        $pdo->prepare("UPDATE session_matras
                       SET total_nilai_merah=?, total_nilai_putih=?, pemenang=?, is_randori=0,
                           kategori=COALESCE(NULLIF(kategori,''),(SELECT nama_kategori FROM master_kelas WHERE id=?)),
                           nama_merah=COALESCE(NULLIF(nama_merah,''),?),
                           nama_putih=COALESCE(NULLIF(nama_putih,''),?), is_published=0
                       WHERE court_id=?")
            ->execute([$t_merah,$t_putih,$pemenang_str,$kelas_id,(string)($rdData['atlet_merah']??''),(string)($rdData['atlet_putih']??''),$court_id]);

        $pdo->prepare("INSERT INTO penilaian_embu_disahkan
                       (court_id,peserta_id,kelas_id,sudut,nilai_murni,denda,total_nilai,detail_juri)
                       VALUES (?,?,?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE kelas_id=VALUES(kelas_id),nilai_murni=VALUES(nilai_murni),denda=VALUES(denda),total_nilai=VALUES(total_nilai),detail_juri=VALUES(detail_juri),disahkan_at=CURRENT_TIMESTAMP")
            ->execute([$court_id,$peserta_id,$kelas_id,$sudut,$nilaiMurni,$denda,$total,$detailJson]);


        // AUDIT V2: kunci identitas panel Juri pada momen nilai resmi disahkan.
        // Tidak mengubah nilai, hasil, winner, TV, atau alur scoring.
        captureAuditJudgeSnapshot($pdo, $court_id, $peserta_id, $kelas_id, $sudut);

        // V34 SCORE HOLD:
        // SAHKAN NILAI tidak menutup partai. Nilai resmi harus tetap terlihat di TV
        // sampai operator menekan tombol SELESAI PARTAI / LANJUT.
        try {
            $pdo->prepare(
                "UPDATE panitera_assignment_state
                 SET status='active', finished_at=NULL
                 WHERE court_id=? AND rundown_id=?"
            )->execute([$court_id,$peserta_id]);
        } catch (Throwable $e) {}

        // Pastikan presentasi Beregu/Embu kembali ke mode team agar snapshot nilai
        // tidak tertutup mode intro/presensi.
        try {
            $pdo->prepare(
                "UPDATE tv_presensi_state
                 SET mode='team', nama_atlet=NULL, foto_atlet=NULL, urutan_atlet=0, total_atlet=0
                 WHERE court_id=? AND peserta_id=?"
            )->execute([$court_id,$peserta_id]);
        } catch (Throwable $e) {}

        // Log bagan menggunakan rundown yang sama; tidak SELECT kedua kali.
        try {
            $m_id = '';
            if (!empty($rdData['keterangan_partai']) && preg_match('/G-(\d+)/i',(string)$rdData['keterangan_partai'],$matches)) {
                $m_id = 'G-' . (int)$matches[1];
            }
            if ($m_id !== '') {
                $kelas_id_untuk_bagan = (int)($rdData['master_kelas_id'] ?? $kelas_id);
                $pdo->prepare("INSERT INTO log_skor_bagan (kelas_id,match_id,skor_merah,skor_putih) VALUES (?,?,?,?)
                               ON DUPLICATE KEY UPDATE skor_merah=VALUES(skor_merah),skor_putih=VALUES(skor_putih)")
                    ->execute([$kelas_id_untuk_bagan,$m_id,number_format($t_merah,2,'.',''),number_format($t_putih,2,'.','')]);
            }
        } catch (Throwable $e) {}

        $pdo->commit();

        echo json_encode([
            'status'=>'success',
            'message'=>'Nilai sudut ' . ucfirst($sudut) . ' berhasil disahkan.',
            'nilai_murni'=>round($nilaiMurni,2),
            'denda'=>round($denda,2),
            'total'=>round($total,2),
            'total_nilai_merah'=>round($t_merah,2),
            'total_nilai_putih'=>round($t_putih,2),
            'detail'=>$detail,
            'pemenang'=>$pemenang_str,
            'sudut'=>$sudut,
            'is_double_embu'=>$isDoubleEmbuServerV34,
            'keep_assignment_active'=>true,
            'display_mode'=>'score',
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 5. DETERMINASI GELANGGANG & LOAD PENUGASAN/RUNDOWN
// --------------------------------------------------------------------------
$jumlah_court = 2;

try {
    $stCfg = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1 LIMIT 1");
    if ($stCfg) {
        $val = (int)$stCfg->fetchColumn();
        if ($val > 0) $jumlah_court = $val;
    }
} catch (\Throwable $e) {}

if (isset($_SESSION['config_jadwal']['jumlah_court'])) {
    $val = max(1, (int)$_SESSION['config_jadwal']['jumlah_court']);
    if ($val > 0) $jumlah_court = $val;
}

try {
    $stMax = $pdo->query("SELECT MAX(court) FROM rundown_detail");
    $maxC = $stMax ? (int)$stMax->fetchColumn() : 0;
    if ($maxC > $jumlah_court) $jumlah_court = $maxC;
} catch (\Throwable $ex) {}

$jumlah_court = max(1, $jumlah_court);

$court_list = [];
for ($i = 1; $i <= $jumlah_court; $i++) {
    $court_list[] = ['id' => $i, 'nama' => 'COURT ' . $i, 'code' => chr(64 + $i)];
}

$is_panitera_locked = isset($_SESSION['panitera_logged_in']) && !isset($_SESSION['admin_logged_in']) && isset($_SESSION['court']);
$default_court = $is_panitera_locked ? (int)$_SESSION['court'] : ($court_list[0]['id'] ?? 1);
$court_id_terpilih = isset($_GET['court_id']) ? (int)$_GET['court_id'] : $default_court;
if ($is_panitera_locked) $court_id_terpilih = (int)$_SESSION['court'];

$court_code = chr(64 + max(1, $court_id_terpilih));
$peserta_id_terpilih = isset($_GET['peserta_id']) ? (int)$_GET['peserta_id'] : 0;

$penugasan_paniteras = [];
$penugasan_aktif = null;

// V50.32 FAST OPEN:
// Reparasi Double Elimination tetap dipertahankan, tetapi hanya kelas yang memang
// terdeteksi Double pada Court aktif yang disentuh. Kelas Embu/Single/Pool biasa
// tidak lagi masuk fungsi sinkron hanya untuk kemudian ditolak di dalam fungsi.
try {
    $stKelasSync = $pdo->prepare("
        SELECT DISTINCT rd.master_kelas_id
        FROM rundown_detail rd
        LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
        WHERE rd.court=?
          AND rd.master_kelas_id IS NOT NULL
          AND (
                LOWER(COALESCE(mk.sistem_pertandingan,'')) LIKE '%double%'
             OR LOWER(COALESCE(mk.sistem_pertandingan,'')) LIKE '%ganda%'
             OR EXISTS (
                    SELECT 1
                    FROM hasil_drawing hd_de
                    WHERE hd_de.kelas_id=rd.master_kelas_id
                      AND UPPER(COALESCE(hd_de.babak,''))='DOUBLE_ELIM'
                    LIMIT 1
                )
          )
    ");
    $stKelasSync->execute([$court_id_terpilih]);
    foreach ($stKelasSync->fetchAll(PDO::FETCH_COLUMN) as $kidSync) {
        ipV5032SyncDoubleEliminationCrossRundownOnce($pdo, (int)$kidSync);
    }
} catch (Throwable $e) {}

// Load penugasan — V50.32: satu kali SELECT final.
// 1) pastikan state seluruh row Court tersedia dalam SATU query,
// 2) sinkron DONE,
// 3) baca queue satu kali,
// 4) BYE di-skip batch, tanpa UPDATE satu per satu.
try {
    try {
        $stInitStateV5032 = $pdo->prepare("
            INSERT IGNORE INTO panitera_assignment_state (court_id,rundown_id,status)
            SELECT ?, rd.id, 'queued'
            FROM rundown_detail rd
            WHERE rd.court=?
        ");
        $stInitStateV5032->execute([$court_id_terpilih,$court_id_terpilih]);
    } catch (Throwable $e) {}

    try {
        $stDone = $pdo->prepare("
            UPDATE panitera_assignment_state ps
            INNER JOIN rundown_detail rd ON rd.id = ps.rundown_id
            INNER JOIN log_skor_bagan lsb ON lsb.kelas_id = rd.master_kelas_id
                AND lsb.match_id = CONCAT('G-', SUBSTRING_INDEX(SUBSTRING_INDEX(rd.keterangan_partai, 'G-', -1), ' ', 1))
            SET ps.status = 'done', ps.finished_at = COALESCE(ps.finished_at, NOW())
            WHERE ps.court_id = ?
              AND ps.status IN ('queued', 'active')
              AND (lsb.skor_merah > 0 OR lsb.skor_putih > 0)
        ");
        $stDone->execute([$court_id_terpilih]);
    } catch (Throwable $e) {}

    $stmt = $pdo->prepare("
        SELECT rd.*, COALESCE(ps.status,'queued') AS assignment_status,
               mk.nama_kategori, mk.jenis_lomba, mk.sistem_pertandingan
        FROM rundown_detail rd
        LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
        LEFT JOIN panitera_assignment_state ps
               ON ps.court_id = rd.court AND ps.rundown_id = rd.id
        WHERE rd.court = ?
        ORDER BY rd.hari ASC, rd.urutan ASC, rd.id ASC
    ");
    $stmt->execute([$court_id_terpilih]);
    $penugasan_paniteras = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $byeIdsV5032 = [];
    foreach ($penugasan_paniteras as $idxV5032 => $row) {
        $statusV5032 = (string)($row['assignment_status'] ?? 'queued');

        if (
            $statusV5032 !== 'done'
            && $statusV5032 !== 'skipped'
            && isByeMatch(
                $row['atlet_merah'] ?? '',
                $row['atlet_putih'] ?? '',
                $row['jenis_lomba'] ?? '',
                $row['nama_kategori'] ?? ''
            )
        ) {
            $ridV5032 = (int)($row['id'] ?? 0);
            if ($ridV5032 > 0) {
                $byeIdsV5032[] = $ridV5032;
                $penugasan_paniteras[$idxV5032]['assignment_status'] = 'skipped';
            }
            continue;
        }

        if (
            !$penugasan_aktif
            && $statusV5032 !== 'done'
            && $statusV5032 !== 'skipped'
        ) {
            $penugasan_aktif = $row;
        }
    }

    if ($byeIdsV5032) {
        $byeIdsV5032 = array_values(array_unique(array_map('intval',$byeIdsV5032)));
        $phByeV5032 = implode(',',array_fill(0,count($byeIdsV5032),'?'));
        $paramsByeV5032 = array_merge([$court_id_terpilih],$byeIdsV5032);
        try {
            $stSkipV5032 = $pdo->prepare("
                UPDATE panitera_assignment_state
                SET status='skipped', finished_at=COALESCE(finished_at,NOW())
                WHERE court_id=?
                  AND rundown_id IN ($phByeV5032)
                  AND status NOT IN ('done','skipped')
            ");
            $stSkipV5032->execute($paramsByeV5032);
        } catch (Throwable $e) {}
    }
} catch (Throwable $e) {
    $system_errors[] = 'Penugasan error: ' . $e->getMessage();
}

// V17: metadata PRESENTASI untuk label GAME + nama peserta. Read-only.
$input_display_meta = ipV17BuildDisplayMeta($pdo, $penugasan_paniteras);
$input_display_meta = ipV18EnrichDisplayMeta($pdo, $penugasan_paniteras, $input_display_meta);
// V30: GAME X ditetapkan dari urutan asli SEBELUM filter done/skipped/BYE.
ipV30ApplyReadableGameNumbers($penugasan_paniteras, $input_display_meta);

// V31: khusus Randori Pool, Drawing authoritative mengalahkan nomor GAME legacy.
// Contoh: internal G-4 yang menurut Drawing adalah Pool A Game 1 harus tampil
// sebagai "Pool A · Game 1", bukan "Pool A · Game 4".
ipV31ApplyDrawingAuthoritativeRandoriLabels($pdo, $penugasan_paniteras, $input_display_meta);
// V50.41: hanya metadata urutan utama, bukan sumber ranking/scoring.
mk5041ApplyQueue($pdo,$penugasan_paniteras,$input_display_meta);
ip5044ApplyFinal($pdo,$penugasan_paniteras,$input_display_meta);

// FILTER BYE
$penugasan_paniteras_tampil = array_values(array_filter($penugasan_paniteras, function($r) {
    return !isByeMatch($r['atlet_merah'] ?? '', $r['atlet_putih'] ?? '', $r['jenis_lomba'] ?? '', $r['nama_kategori'] ?? '');
}));

if (empty($penugasan_paniteras_tampil)) {
    $penugasan_paniteras_tampil = $penugasan_paniteras;
}

// C1: hitung status kunci seluruh game dalam SATU batch per halaman.
// C1.2: gunakan seluruh rundown, termasuk game BYE yang disembunyikan dari daftar.
// Contoh: G-1 atlet vs BYE tetap harus dihitung sebagai dependency selesai untuk G-7.
$game_gate_map = gameGateBuildMap($pdo, $penugasan_paniteras, $input_display_meta);
$requested_locked_notice = '';
$requested_peserta_id = $peserta_id_terpilih;
if ($requested_peserta_id > 0 && isset($game_gate_map[$requested_peserta_id]) && empty($game_gate_map[$requested_peserta_id]['ready'])) {
    $requested_locked_notice = (string)($game_gate_map[$requested_peserta_id]['reason'] ?? 'Partai ini belum dapat dimainkan.');
    // URL manual tidak boleh membuka form game terkunci. Alihkan seleksi ke game siap berikutnya.
    $peserta_id_terpilih = 0;
}

// Game aktif harus benar-benar playable, bukan sekadar baris queued pertama.
$penugasan_aktif = null;
foreach ($penugasan_paniteras_tampil as $r) {
    $ridGate = (int)($r['id'] ?? 0);
    $stGate = (string)($r['assignment_status'] ?? 'queued');
    $readyGate = !isset($game_gate_map[$ridGate]) || !empty($game_gate_map[$ridGate]['ready']);
    if ($stGate !== 'done' && $stGate !== 'skipped' && $readyGate) {
        $penugasan_aktif = $r;
        break;
    }
}

if ($peserta_id_terpilih <= 0) {
    // Jika user memilih kategori, pilih partai pertama dari kategori tersebut
    // (utamakan yang belum selesai) dan jangan kembali ke kategori pertama Court.
    if ($kelas_id_request > 0) {
        $candidate = null;
        foreach ($penugasan_paniteras_tampil as $r) {
            if ((int)($r['master_kelas_id'] ?? 0) !== (int)$kelas_id_request) continue;
            $ridCandidate = (int)($r['id'] ?? 0);
            $candidateReady = !isset($game_gate_map[$ridCandidate]) || !empty($game_gate_map[$ridCandidate]['ready']);
            if (($r['assignment_status'] ?? 'queued') !== 'done' && ($r['assignment_status'] ?? 'queued') !== 'skipped' && $candidateReady) {
                $candidate = $r;
                break;
            }
            if ($candidate === null) $candidate = $r;
        }
        if ($candidate) $peserta_id_terpilih = (int)$candidate['id'];
    }
    if ($peserta_id_terpilih <= 0 && $penugasan_aktif) {
        $peserta_id_terpilih = (int)$penugasan_aktif['id'];
    }
}

if ($peserta_id_terpilih > 0) {
    try {
        $stCekBye = $pdo->prepare("SELECT rd.atlet_merah, rd.atlet_putih, mk.jenis_lomba, mk.nama_kategori
                                  FROM rundown_detail rd
                                  LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                                  WHERE rd.id = ? LIMIT 1");
        $stCekBye->execute([$peserta_id_terpilih]);
        $rowCekBye = $stCekBye->fetch(PDO::FETCH_ASSOC);
        if ($rowCekBye && isByeMatch(
            $rowCekBye['atlet_merah'] ?? '',
            $rowCekBye['atlet_putih'] ?? '',
            $rowCekBye['jenis_lomba'] ?? '',
            $rowCekBye['nama_kategori'] ?? ''
        )) {
            $peserta_id_terpilih = $penugasan_aktif ? (int)$penugasan_aktif['id'] : 0;
        }
    } catch (\Throwable $e) {}
}

$item_aktif = null;
if (!empty($penugasan_paniteras_tampil)) {
    foreach ($penugasan_paniteras_tampil as $row) {
        if ((int)$row['id'] === $peserta_id_terpilih) {
            $item_aktif = $row;
            break;
        }
    }
    if (!$item_aktif) {
        foreach ($penugasan_paniteras_tampil as $fallbackRow) {
            $ridFallback = (int)($fallbackRow['id'] ?? 0);
            if (!isset($game_gate_map[$ridFallback]) || !empty($game_gate_map[$ridFallback]['ready']) || ($fallbackRow['assignment_status'] ?? '') === 'done') {
                $item_aktif = $fallbackRow;
                $peserta_id_terpilih = $ridFallback;
                break;
            }
        }
        if (!$item_aktif && !empty($penugasan_paniteras_tampil)) {
            $item_aktif = $penugasan_paniteras_tampil[0];
            $peserta_id_terpilih = (int)$item_aktif['id'];
        }
    }
}
$current_game_gate = $game_gate_map[$peserta_id_terpilih] ?? ['ready'=>true,'reason'=>'','label'=>'Partai'];

$kelas_id_terpilih = (int)($item_aktif['master_kelas_id'] ?? 0);
if ($kelas_id_terpilih <= 0) {
    $kelas_id_terpilih = (int)(isset($_GET['kelas_id']) ? $_GET['kelas_id'] : 0);
}

$kategori_aktif = [
    'id'          => $kelas_id_terpilih,
    'nama'        => (string)($item_aktif['nama_kategori'] ?? ''),
    'jenis'       => (string)($item_aktif['jenis_lomba'] ?? ''),
    'jumlah_wasit'=> 5
];

$kategori_list = [];
$jumlah_wasit_map = [];

try {
    // V50.32: baca jumlah_wasit bersama daftar kelas Court dalam query yang sama.
    // Tidak lagi SHOW COLUMNS + SELECT seluruh master_kelas pada setiap refresh.
    $hasJumlahWasitV5032 = ipV5032TableHasColumn($pdo, 'master_kelas', 'jumlah_wasit');
    $jumlahWasitExprV5032 = $hasJumlahWasitV5032
        ? "COALESCE(mk.jumlah_wasit,5)"
        : "5";

    $stmt_kat = $pdo->prepare("
        SELECT DISTINCT
               mk.id,
               mk.nama_kategori AS nama,
               mk.jenis_lomba AS jenis,
               {$jumlahWasitExprV5032} AS jumlah_wasit
        FROM master_kelas mk
        INNER JOIN rundown_detail rd ON rd.master_kelas_id=mk.id
        WHERE rd.court=?
        ORDER BY mk.jenis_lomba DESC, mk.nama_kategori ASC
    ");
    $stmt_kat->execute([$court_id_terpilih]);
    $kategori_list = $stmt_kat->fetchAll(PDO::FETCH_ASSOC);

    if (empty($kategori_list)) {
        $kategori_list = $pdo->query("
            SELECT id,nama_kategori AS nama,jenis_lomba AS jenis,
                   {$jumlahWasitExprV5032} AS jumlah_wasit
            FROM master_kelas mk
            ORDER BY jenis_lomba DESC,nama_kategori ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    foreach ($kategori_list as &$kat) {
        $kat['jumlah_wasit'] = max(1,(int)($kat['jumlah_wasit'] ?? 5));
    }
    unset($kat);
} catch (Throwable $e) {}

if (empty($kategori_list)) {
    $kategori_list = [[
        'id' => $kelas_id_terpilih,
        'nama' => $kategori_aktif['nama'] ?: 'Kategori Lomba',
        'jenis' => $kategori_aktif['jenis'] ?: 'Randori',
        'jumlah_wasit' => 5
    ]];
}

foreach ($kategori_list as $kat) {
    if ((int)$kat['id'] === $kelas_id_terpilih) {
        $kategori_aktif['jumlah_wasit'] = (int)($kat['jumlah_wasit'] ?? 5);
        break;
    }
}

$nama_kat_lower  = strtolower(trim((string)($item_aktif['nama_kategori'] ?? $kategori_aktif['nama'] ?? '')));
$jenis_kat_lower = strtolower(trim((string)($item_aktif['jenis_lomba'] ?? $kategori_aktif['jenis'] ?? '')));

$is_randori      = (strcasecmp($jenis_kat_lower, 'randori') === 0 || stripos($nama_kat_lower, 'randori') !== false);
$is_beregu       = (stripos($nama_kat_lower, 'beregu') !== false || stripos($nama_kat_lower, 'team') !== false);
$is_berpasangan  = (stripos($nama_kat_lower, 'berpasangan') !== false || stripos($nama_kat_lower, 'pasangan') !== false || stripos($nama_kat_lower, 'ganda') !== false);

// V18: MODE UI harus mengikuti master_kelas.sistem_pertandingan (authoritative),
// bukan sekadar ada/tidaknya kolom merah-putih pada rundown lama.
$sistem_kelas_lower = strtolower(trim((string)($item_aktif['sistem_pertandingan'] ?? '')));
$is_double_system = (strpos($sistem_kelas_lower, 'double') !== false || strpos($sistem_kelas_lower, 'eliminasi ganda') !== false);
$is_single_system = (strpos($sistem_kelas_lower, 'single') !== false || strpos($sistem_kelas_lower, 'gugur') !== false);
$is_dua_kali_system = (strpos($sistem_kelas_lower, 'babak 1') !== false || strpos($sistem_kelas_lower, 'non pool') !== false || strpos($sistem_kelas_lower, '2 x') !== false);
$is_pool_system = (strpos($sistem_kelas_lower, 'pool') !== false);
// Embu memakai dua sudut hanya bila sistem authoritative memang head-to-head Double Eliminasi.
// Single/gugur, Game 1+2, Pool dan final langsung tetap memakai satu performer per penilaian.
$is_two_corner_embu = (!$is_randori && $is_double_system);


// V17: Label game aktif mengikuti hasil_drawing.babak bila tersedia.
$activeMetaV17 = $input_display_meta[(int)($item_aktif['id'] ?? 0)] ?? [];

// Bila partai yang sama sudah pernah dipanggil, session_matras adalah fallback identitas
// yang sudah terbukti dipakai Layar TV (nama/foto/logo). Hanya dipakai bila resolver master belum lengkap.
try {
    $stSmV18 = $pdo->prepare("SELECT * FROM session_matras WHERE court_id=? AND peserta_id=? LIMIT 1");
    $stSmV18->execute([$court_id_terpilih,(int)($item_aktif['id']??0)]);
    if ($smV18=$stSmV18->fetch(PDO::FETCH_ASSOC)) {
        foreach (['merah','putih'] as $sd) {
            $nmKey='nama_'.$sd; $ktKey='kontingen_'.$sd;
            if (empty($activeMetaV17[$nmKey]) || ipV17Placeholder((string)$activeMetaV17[$nmKey])['id']>0) {
                if (!empty($smV18[$nmKey])) $activeMetaV17[$nmKey]=(string)$smV18[$nmKey];
            }
            if (empty($activeMetaV17[$ktKey]) || trim((string)$activeMetaV17[$ktKey])==='-') {
                if (!empty($smV18[$ktKey])) $activeMetaV17[$ktKey]=(string)$smV18[$ktKey];
            }
            foreach ([1,2] as $ix) {
                $fk='foto_'.$sd.'_'.$ix;
                if (empty($activeMetaV17[$fk]) && !empty($smV18[$fk])) $activeMetaV17[$fk]=(string)$smV18[$fk];
            }
        }
        if (empty($activeMetaV17['logo_merah']) && !empty($smV18['logo_kontingen'])) $activeMetaV17['logo_merah']=(string)$smV18['logo_kontingen'];
    }
} catch (Throwable $e) {}

$active_game_label = trim((string)($activeMetaV17['game_label'] ?? ''));
if ($active_game_label === '') $active_game_label = ipV17FallbackGameLabel((array)$item_aktif);

// --------------------------------------------------------------------------
// 6. QUERY PROFIL & DATA ATLET DARI ITEM AKTIF
// --------------------------------------------------------------------------
$jadwal_terurut = [];
foreach ($penugasan_paniteras as $row) {
    if ((int)($row['master_kelas_id'] ?? 0) === $kelas_id_terpilih) {
        $metaV17 = $input_display_meta[(int)($row['id'] ?? 0)] ?? [];
        $merah_str = (string)($metaV17['nama_merah'] ?? ($row['atlet_merah'] ?? ''));
        $putih_str = (string)($metaV17['nama_putih'] ?? ($row['atlet_putih'] ?? ''));
        $ket_partai = (string)($metaV17['game_label'] ?? ($row['keterangan_partai'] ?? ''));

        $pair_m = extractPairNames($merah_str);
        $pair_p = extractPairNames($putih_str);

        $f1 = getAthletePhoto($pdo, $pair_m['n1'], $row['kontingen_merah'] ?? '');
        if (empty($f1)) $f1 = $row['foto_1'] ?? '';

        $f2 = getAthletePhoto($pdo, $pair_m['n2'], $row['kontingen_merah'] ?? '');
        if (empty($f2)) $f2 = $row['foto_2'] ?? '';

        $fp1 = getAthletePhoto($pdo, $pair_p['n1'], $row['kontingen_putih'] ?? '');
        if (empty($fp1)) $fp1 = $row['foto_putih_1'] ?? '';

        $fp2 = getAthletePhoto($pdo, $pair_p['n2'], $row['kontingen_putih'] ?? '');
        if (empty($fp2)) $fp2 = $row['foto_putih_2'] ?? '';

        $jadwal_terurut[] = [
            'id' => (int)$row['id'],
            'master_kelas_id' => (int)$row['master_kelas_id'],
            'urutan' => (int)$row['urutan'],
            'rundown_label' => "Partai #" . (int)$row['urutan'] . " - " . $ket_partai . " (" . $merah_str . ($putih_str && $putih_str !== '-' ? " vs {$putih_str}" : "") . ")",
            'keterangan_partai_rundown' => $ket_partai,
            'nama_merah' => $merah_str,
            'kontingen_merah' => $metaV17['kontingen_merah'] ?? ($row['kontingen_merah'] ?? '-'),
            'nama_putih' => $putih_str,
            'kontingen_putih' => $metaV17['kontingen_putih'] ?? ($row['kontingen_putih'] ?? '-'),
            'durasi_menit' => (int)($row['durasi_menit'] ?? 2),
            'status' => $row['assignment_status'] ?? 'Belum',
            'gate_ready' => !isset($game_gate_map[(int)$row['id']]) || !empty($game_gate_map[(int)$row['id']]['ready']),
            'gate_reason' => (string)($game_gate_map[(int)$row['id']]['reason'] ?? ''),
            'foto_1' => $f1,
            'foto_2' => $f2,
            'foto_putih_1' => $fp1,
            'foto_putih_2' => $fp2
        ];
    }
}

$parsed_merah = parseNameAndKontingen(
    $activeMetaV17['nama_merah'] ?? ($item_aktif['atlet_merah'] ?? ''),
    $activeMetaV17['kontingen_merah'] ?? ($item_aktif['kontingen_merah'] ?? '')
);
$parsed_putih = parseNameAndKontingen(
    $activeMetaV17['nama_putih'] ?? ($item_aktif['atlet_putih'] ?? ''),
    $activeMetaV17['kontingen_putih'] ?? ($item_aktif['kontingen_putih'] ?? '')
);

// V50.31: khusus Randori, kontingen '-' tidak boleh berhenti di rundown legacy.
// Resolve READ ONLY dari data registrasi/master berdasarkan atlet + kelas aktif.
if ($is_randori) {
    $kategoriV5031 = trim((string)($item_aktif['nama_kategori'] ?? ($nama_kategori_asli ?? '')));

    $parsed_merah['kontingen'] = ipV5031ResolveKontingenRandori(
        $pdo,
        (int)$kelas_id_terpilih,
        $kategoriV5031,
        (string)($parsed_merah['nama'] ?? ''),
        (string)($parsed_merah['kontingen'] ?? '-')
    );

    $parsed_putih['kontingen'] = ipV5031ResolveKontingenRandori(
        $pdo,
        (int)$kelas_id_terpilih,
        $kategoriV5031,
        (string)($parsed_putih['nama'] ?? ''),
        (string)($parsed_putih['kontingen'] ?? '-')
    );
}

$is_head_to_head = (!$is_randori && !empty($item_aktif['atlet_putih']) && trim($item_aktif['atlet_putih']) !== '-');

$corner_aktif = isset($_GET['corner']) ? strtolower($_GET['corner']) : 'merah';
if (!in_array($corner_aktif, ['merah', 'putih'])) $corner_aktif = 'merah';
if (!$is_randori && !$is_two_corner_embu) $corner_aktif = 'merah';

$pair_merah = extractPairNames($parsed_merah['nama']);
$pair_putih = extractPairNames($parsed_putih['nama']);

$foto_merah_1 = !empty($activeMetaV17['foto_merah_1']) ? $activeMetaV17['foto_merah_1'] : (!empty($item_aktif['foto_1']) ? $item_aktif['foto_1'] : getAthletePhoto($pdo, $pair_merah['n1'], $parsed_merah['kontingen']));
$foto_merah_2 = !empty($activeMetaV17['foto_merah_2']) ? $activeMetaV17['foto_merah_2'] : (!empty($item_aktif['foto_2']) ? $item_aktif['foto_2'] : getAthletePhoto($pdo, $pair_merah['n2'], $parsed_merah['kontingen']));
$foto_putih_1 = !empty($activeMetaV17['foto_putih_1']) ? $activeMetaV17['foto_putih_1'] : (!empty($item_aktif['foto_putih_1']) ? $item_aktif['foto_putih_1'] : getAthletePhoto($pdo, $pair_putih['n1'], $parsed_putih['kontingen']));
$foto_putih_2 = !empty($activeMetaV17['foto_putih_2']) ? $activeMetaV17['foto_putih_2'] : (!empty($item_aktif['foto_putih_2']) ? $item_aktif['foto_putih_2'] : getAthletePhoto($pdo, $pair_putih['n2'], $parsed_putih['kontingen']));

// V25: metadata resolver dapat membawa filename/path mentah. Normalisasi sebelum masuk ke <img src>.
$foto_merah_1 = ipV25NormalizeMediaPath($foto_merah_1);
$foto_merah_2 = ipV25NormalizeMediaPath($foto_merah_2);
$foto_putih_1 = ipV25NormalizeMediaPath($foto_putih_1);
$foto_putih_2 = ipV25NormalizeMediaPath($foto_putih_2);

// V32: Tandoku/Embu perorangan authoritative = satu atlet.
// Bersihkan slot foto ke-2 dari session/rundown lama.
$is_single_embu_display_v32 = (!$is_randori && !$is_beregu && !$is_berpasangan);
if ($is_single_embu_display_v32) {
    $foto_merah_2 = '';
    $foto_putih_2 = '';
}

$active_nama = ($corner_aktif === 'putih') ? $parsed_putih['nama'] : $parsed_merah['nama'];
$active_kontingen = ($corner_aktif === 'putih') ? $parsed_putih['kontingen'] : $parsed_merah['kontingen'];
$active_foto_1 = ($corner_aktif === 'putih') ? $foto_putih_1 : $foto_merah_1;
$active_foto_2 = ($corner_aktif === 'putih') ? $foto_putih_2 : $foto_merah_2;
if ($is_single_embu_display_v32) $active_foto_2 = '';

$active_logo = ($corner_aktif === 'putih' ? ($activeMetaV17['logo_putih'] ?? '') : ($activeMetaV17['logo_merah'] ?? ''));
if (empty($active_logo)) $active_logo = getLogoKontingen($pdo, $active_kontingen);


// --------------------------------------------------------------------------
// V36 — DATA PRESENSI = PESERTA/REGU YANG BENAR-BENAR AKTIF
// --------------------------------------------------------------------------
// Sebelumnya semua Embu non-Randori memakai filter kategori + kontingen.
// Pada Tandoku hal itu salah karena satu kontingen dapat memiliki banyak atlet
// pada kategori yang sama; akibatnya modal presensi menampilkan seluruh roster
// kontingen, bukan peserta pada partai aktif.
//
// Aturan V36:
//   Tandoku / perorangan : 1 atlet aktif.
//   Berpasangan          : 2 atlet pasangan aktif.
//   Beregu               : seluruh anggota regu aktif.
// --------------------------------------------------------------------------
$presensi_atlet = [];
$presensi_kontingen = trim((string)$active_kontingen);
$presensi_kategori = trim((string)($kategori_aktif['nama'] ?? $item_aktif['nama_kategori'] ?? ''));

// Helper lookup profil berdasarkan nama peserta aktif, dengan kontingen sebagai
// pengaman bila nama yang sama terdapat di kontingen berbeda.
$loadPresensiAthleteV36 = static function(
    PDO $pdo,
    string $nama,
    string $kontingen,
    string $fallbackFoto = ''
): ?array {
    $nama = trim($nama);
    $kontingen = trim($kontingen);
    if ($nama === '' || $nama === '-') return null;

    try {
        if ($kontingen !== '' && $kontingen !== '-') {
            $st = $pdo->prepare("
                SELECT a.id, a.nama_lengkap, a.jenis_kelamin, a.tingkatan_sabuk, a.foto_atlet
                FROM atlet a
                LEFT JOIN kontingen k ON k.id=a.kontingen_id
                WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
                  AND LOWER(TRIM(COALESCE(k.nama_kontingen,'')))=LOWER(TRIM(?))
                ORDER BY a.id ASC
                LIMIT 1
            ");
            $st->execute([$nama, $kontingen]);
        } else {
            $st = $pdo->prepare("
                SELECT a.id, a.nama_lengkap, a.jenis_kelamin, a.tingkatan_sabuk, a.foto_atlet
                FROM atlet a
                WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
                ORDER BY a.id ASC
                LIMIT 1
            ");
            $st->execute([$nama]);
        }

        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if (empty($row['foto_atlet']) && $fallbackFoto !== '') {
                $row['foto_atlet'] = $fallbackFoto;
            }
            return $row;
        }
    } catch (\Throwable $e) {}

    // Fallback agar peserta aktif tetap tampil walaupun resolver master tidak ketemu.
    return [
        'id' => 0,
        'nama_lengkap' => $nama,
        'jenis_kelamin' => '',
        'tingkatan_sabuk' => '',
        'foto_atlet' => $fallbackFoto,
    ];
};

if (!$is_randori) {
    if ($is_beregu) {
        // Beregu tetap membutuhkan seluruh roster regu aktif.
        // Bila kolom kontingen kosong dan nama peserta adalah nama kontingen,
        // resolve nama kontingen seperti perilaku lama.
        if ($presensi_kontingen === '' || $presensi_kontingen === '-') {
            $candidateKontingen = trim((string)$active_nama);
            if ($candidateKontingen !== '' && $candidateKontingen !== '-') {
                try {
                    $stCekKontingenPresensi = $pdo->prepare(
                        "SELECT nama_kontingen
                         FROM kontingen
                         WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?))
                         LIMIT 1"
                    );
                    $stCekKontingenPresensi->execute([$candidateKontingen]);
                    $namaKontingenValid = $stCekKontingenPresensi->fetchColumn();
                    if ($namaKontingenValid) {
                        $presensi_kontingen = (string)$namaKontingenValid;
                    }
                } catch (\Throwable $e) {}
            }
        }

        if ($presensi_kategori !== '' && $presensi_kontingen !== '' && $presensi_kontingen !== '-') {
            try {
                $stPresensi = $pdo->prepare("
                    SELECT
                        a.id,
                        a.nama_lengkap,
                        a.jenis_kelamin,
                        a.tingkatan_sabuk,
                        a.foto_atlet,
                        MIN(pbn.id) AS urut_pemetaan
                    FROM pemetaan_by_name pbn
                    JOIN atlet a ON a.id=pbn.atlet_id
                    JOIN kontingen k ON k.id=pbn.kontingen_id
                    WHERE LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?))
                      AND LOWER(TRIM(k.nama_kontingen))=LOWER(TRIM(?))
                    GROUP BY a.id, a.nama_lengkap, a.jenis_kelamin, a.tingkatan_sabuk, a.foto_atlet
                    ORDER BY urut_pemetaan ASC, a.nama_lengkap ASC
                ");
                $stPresensi->execute([$presensi_kategori, $presensi_kontingen]);
                $presensi_atlet = $stPresensi->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $e) {
                $presensi_atlet = [];
            }
        }
    } elseif ($is_berpasangan) {
        // Pasangan aktif: urutan harus persis sesuai nama pasangan pada rundown.
        $pairAktifV36 = ($corner_aktif === 'putih') ? $pair_putih : $pair_merah;
        $fotoPair1V36 = ($corner_aktif === 'putih') ? $foto_putih_1 : $foto_merah_1;
        $fotoPair2V36 = ($corner_aktif === 'putih') ? $foto_putih_2 : $foto_merah_2;

        foreach ([
            [$pairAktifV36['n1'] ?? '', $fotoPair1V36],
            [$pairAktifV36['n2'] ?? '', $fotoPair2V36],
        ] as $memberV36) {
            $rowV36 = $loadPresensiAthleteV36(
                $pdo,
                (string)$memberV36[0],
                $presensi_kontingen,
                (string)$memberV36[1]
            );
            if ($rowV36) $presensi_atlet[] = $rowV36;
        }
    } else {
        // Tandoku / Embu perorangan: hanya atlet yang sedang menjadi peserta aktif.
        $namaSingleV36 = trim((string)($pair_merah['n1'] ?? $active_nama));
        if ($corner_aktif === 'putih') {
            $namaSingleV36 = trim((string)($pair_putih['n1'] ?? $active_nama));
        }

        $fotoSingleV36 = ($corner_aktif === 'putih') ? $foto_putih_1 : $foto_merah_1;
        $rowV36 = $loadPresensiAthleteV36(
            $pdo,
            $namaSingleV36,
            $presensi_kontingen,
            $fotoSingleV36
        );
        if ($rowV36) $presensi_atlet[] = $rowV36;
    }
}

// V50.9 — AUTHORITATIVE CLASS TIME RULE
// Menggunakan rule engine yang sama dengan Pengaturan Pertandingan / Jadwal.
// Prioritas resolver:
// 1. override kelas (jika ada);
// 2. aturan aktif per jenis Embu;
// 3. default rule engine.
$config_aturan_waktu = function_exists('mkLoadAturanAktif')
    ? mkLoadAturanAktif($pdo)
    : [];

$kelasWaktuId = (int)($item_aktif['master_kelas_id'] ?? $kelas_id_terpilih ?? 0);

if (function_exists('mkKetentuanWaktuKelas')) {
    $durasi_info_aktif = mkKetentuanWaktuKelas(
        $pdo,
        $kelasWaktuId,
        is_array($config_aturan_waktu) ? $config_aturan_waktu : null
    );
} else {
    // Fallback keras hanya bila helper belum termuat.
    $durasi_info_aktif = [
        'min_detik' => 90,
        'max_detik' => 120,
        'denda_poin' => 5.0,
        'durasi_detik' => 120,
        'sumber' => 'fallback',
        'tipe' => $is_randori ? 'randori' : 'lainnya',
    ];
}

// Bila ID kelas tidak tersedia, tetap gunakan classifier resmi rule engine.
if ($kelasWaktuId <= 0 && function_exists('mkDurasiPertandinganAktif')) {
    $namaKategoriWaktu = (string)(
        $item_aktif['nama_kategori']
        ?? $kategori_aktif['nama_kategori']
        ?? $presensi_kategori
        ?? ''
    );

    $kelompokWaktu = (string)(
        $item_aktif['kelompok_tanding']
        ?? $kategori_aktif['kelompok_tanding']
        ?? ''
    );

    $durasi_info_aktif = mkDurasiPertandinganAktif(
        is_array($config_aturan_waktu) ? $config_aturan_waktu : [],
        $is_randori ? 'Randori' : 'Embu',
        $namaKategoriWaktu,
        $kelompokWaktu,
        null
    );
}

$batas_bawah_embu_detik = (int)($durasi_info_aktif['min_detik'] ?? 90);
$batas_atas_embu_detik  = (int)($durasi_info_aktif['max_detik'] ?? 120);
$nominal_denda_waktu_embu = (float)($durasi_info_aktif['denda_poin'] ?? 5.0);
$durasi_detik_aktif = (int)($durasi_info_aktif['durasi_detik'] ?? $batas_atas_embu_detik);
$durasi_sumber_aktif = (string)($durasi_info_aktif['sumber'] ?? 'aturan_aktif');
$durasi_tipe_aktif = (string)($durasi_info_aktif['tipe'] ?? ($is_randori ? 'randori' : 'lainnya'));

$timer_m = '00';
$timer_s = '00';

$jumlah_wasit_aktif = $is_randori
    ? max(1, (int)($kategori_aktif['jumlah_wasit'] ?? 5))
    : ipV38EmbuJudgeCount($pdo, $kelas_id_terpilih);
if (!$is_randori && !in_array($jumlah_wasit_aktif,[3,5],true)) $jumlah_wasit_aktif = 5;

// V40: nama Juri dirender langsung dari Panel Wasit aktif.
// Polling JS tetap dipertahankan sebagai sinkron realtime, tetapi halaman tidak lagi
// bergantung pada JS untuk menampilkan nama W1-W3/W5 pertama kali.
$nama_juri_aktif_v40 = [];
try {
    ipV42PromoteFinishedPendingJudges($pdo,$court_id_terpilih);
    $snapNamaV42 = ipV42ReadActiveJudgePanel(
        $pdo,
        $court_id_terpilih,
        $is_randori ? 5 : $jumlah_wasit_aktif
    );
    foreach (($snapNamaV42['panel'] ?? []) as $jrV42) {
        $posV42 = (int)($jrV42['posisi'] ?? 0);
        if ($posV42 < 1 || $posV42 > 5) continue;
        $nama_juri_aktif_v40[$posV42] = trim((string)($jrV42['nama'] ?? ''));
    }
} catch (Throwable $e) {}

$skor_randori_merah = 0;
$skor_randori_putih = 0;
$pemenang_randori_tersimpan = null;
$randori_warning_summary = randoriWarningEmptySummary();
$randori_warning_last = null;

if ($is_randori && $peserta_id_terpilih > 0) {
    try {
        $m_kelas = $item_aktif['master_kelas_id'] ?? $kelas_id_terpilih;
        $ket_partai = $item_aktif['keterangan_partai'] ?? '';
        $match_id_str = '';
        $match_id_num = 1;
        
        if (preg_match('/G-(\d+)/i', $ket_partai, $matches)) {
            $match_id_str = 'G-' . $matches[1];
            $match_id_num = (int)$matches[1];
        } else {
            $match_id_num = (int)($item_aktif['urutan'] ?? 1);
        }
        
        $skor_ditemukan = false;

        // PRIORITAS 1: Cek skor dari log_skor_bagan (sangat akurat berdasarkan nomor G-x)
        if ($match_id_str !== '') {
            $st_log = $pdo->prepare("SELECT skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ? AND match_id = ? LIMIT 1");
            $st_log->execute([$m_kelas, $match_id_str]);
            if ($row_log = $st_log->fetch(PDO::FETCH_ASSOC)) {
                $skor_randori_merah = (int)$row_log['skor_merah'];
                $skor_randori_putih = (int)$row_log['skor_putih'];
                $skor_ditemukan = true;
            }
        }

        // PRIORITAS 2: Jika di log tidak ada, baru fallback ke hasil_drawing pakai offset
        if (!$skor_ditemukan) {
            $offset = max(0, $match_id_num - 1);
            $st_dr = $pdo->prepare("SELECT skor_merah, skor_putih FROM hasil_drawing WHERE kelas_id = ? ORDER BY id ASC LIMIT 1 OFFSET ?");
            $st_dr->bindValue(1, $m_kelas, PDO::PARAM_INT);
            $st_dr->bindValue(2, $offset, PDO::PARAM_INT);
            $st_dr->execute();
            
            if ($dr = $st_dr->fetch(PDO::FETCH_ASSOC)) {
                $skor_randori_merah = (int)$dr['skor_merah'];
                $skor_randori_putih = (int)$dr['skor_putih'];
            }
        }

        // Hitung pemenangnya
        if ($skor_randori_merah > $skor_randori_putih) {
            $pemenang_randori_tersimpan = 'merah';
        } elseif ($skor_randori_putih > $skor_randori_merah) {
            $pemenang_randori_tersimpan = 'putih';
        } elseif ($skor_randori_merah > 0 || $skor_randori_putih > 0) {
            $pemenang_randori_tersimpan = 'imbang';
        }

    } catch (\Throwable $e) {}
}


// RANDORI WARNING v1: muat ulang catatan aktif agar tidak hilang saat halaman direfresh.
if ($is_randori && $peserta_id_terpilih > 0) {
    try {
        $randori_warning_summary = randoriWarningBuildSummary($pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih);
        $randori_warning_last = randoriWarningLatestActive($pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih);
    } catch (Throwable $e) {
        $randori_warning_summary = randoriWarningEmptySummary();
        $randori_warning_last = null;
    }
}

$nilai_juri_tersimpan = [];
$denda_tersimpan = 0.0;
$denda_manual_tersimpan = 0.0;
$denda_waktu_tersimpan = 0.0;
$waktu_terpakai_tersimpan = null;
$total_tersimpan = null;
$data_hasil_embu = null;
$is_sudah_disahkan = false;
$pemenang_embu_tersimpan = null;

if ($peserta_id_terpilih > 0 && !$is_randori) {
    try {
        $st_em = $pdo->prepare("SELECT * FROM hasil_embu WHERE peserta_id=? AND kelas_id=? ORDER BY id DESC LIMIT 1");
        $st_em->execute([$peserta_id_terpilih, $kelas_id_terpilih]);
        $h = $st_em->fetch(PDO::FETCH_ASSOC);

        if (!$h) {
            $st_fallback = $pdo->prepare("SELECT he.* FROM hasil_embu he JOIN rundown_detail rd ON he.peserta_id = rd.id WHERE rd.id = ? AND he.kelas_id = ? LIMIT 1");
            $st_fallback->execute([$peserta_id_terpilih, $kelas_id_terpilih]);
            $h = $st_fallback->fetch(PDO::FETCH_ASSOC);
        }

        if ($h) {
            $data_hasil_embu = $h;
            // hasil_embu.denda adalah legacy/global; jangan dipakai untuk sudut aktif.
            $total_tersimpan = ($corner_aktif === 'putih') ? (float)($h['total_nilai_putih'] ?? 0) : (float)($h['total_nilai_merah'] ?? 0);

            // V34: Embu tidak memakai banner/publish pemenang pada Input Penilaian.
            // Nilai hasil tetap dibaca; pemenang hanya boleh menjadi metadata internal
            // pada sistem Double Eliminasi, bukan trigger presentasi publik.
            if ($is_two_corner_embu && !empty($h['pemenang'])) {
                $pemenang_embu_tersimpan = $h['pemenang'];
            }

            $raw_json = ($corner_aktif === 'putih') ? ($h['detail_juri_putih'] ?? '') : ($h['detail_juri_merah'] ?? $h['detail_juri'] ?? '');
            if (!empty($raw_json) && $raw_json !== '[]') {
                $decoded = json_decode($raw_json, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    foreach ($decoded as $dj) {
                        $j_pos = (int)($dj['juri'] ?? $dj['posisi'] ?? 1);
                        $nilai_juri_tersimpan[$j_pos] = [
                            'nilai_komposisi' => ($dj['komposisi'] ?? 0) > 0 ? $dj['komposisi'] : '',
                            'nilai_teknik' => ($dj['teknik'] ?? 0) > 0 ? $dj['teknik'] : ''
                        ];
                    }
                }
            }
        }

        // Denda per sudut: prioritas state baru, lalu snapshot final sudut untuk histori lama.
        $dendaStateAktif = embuDendaStateRead($pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih, (string)$corner_aktif);
        $denda_manual_tersimpan = (float)($dendaStateAktif['manual'] ?? 0);
        $denda_waktu_tersimpan = (float)($dendaStateAktif['waktu'] ?? 0);
        $waktu_terpakai_tersimpan = $dendaStateAktif['waktu_terpakai_detik'] ?? null;
        $denda_tersimpan = (float)($dendaStateAktif['total'] ?? 0);
        if ($denda_tersimpan <= 0) {
            try {
                $stDendaFinal = $pdo->prepare("SELECT denda FROM penilaian_embu_disahkan WHERE court_id=? AND peserta_id=? AND sudut=? LIMIT 1");
                $stDendaFinal->execute([$court_id_terpilih,$peserta_id_terpilih,$corner_aktif]);
                $df = $stDendaFinal->fetchColumn();
                if ($df !== false) {
                    $denda_tersimpan = max(0.0,(float)$df);
                    $denda_manual_tersimpan = $denda_tersimpan;
                    $denda_waktu_tersimpan = 0.0;
                }
            } catch (Throwable $e) {}
        }

        $stApproved = $pdo->prepare("SELECT 1 FROM penilaian_embu_disahkan WHERE court_id = ? AND peserta_id = ? AND sudut = ? LIMIT 1");
        $stApproved->execute([$court_id_terpilih, $peserta_id_terpilih, $corner_aktif]);
        $is_sudah_disahkan = (bool)$stApproved->fetchColumn();
    } catch (\Throwable $e) {}
}

// ============================================================================
// V45 — INITIAL SCORE AUTHORITATIVE
// ----------------------------------------------------------------------------
// hasil_embu adalah snapshot/histori. Untuk nilai Juri yang baru dikirim perangkat,
// penilaian_sementara adalah sumber utama. Override nilai kartu langsung dari sana.
// Dengan ini refresh halaman tetap menampilkan nilai walaupun JavaScript polling mati.
// ============================================================================
if ($peserta_id_terpilih > 0 && !$is_randori) {
    try {
        // V47:
        // Sebelum nilai final disahkan, penilaian_sementara adalah SATU-SATUNYA
        // sumber live. Jangan mempertahankan nilai lama dari hasil_embu bila row
        // Juri sudah dibongkar.
        if (empty($is_sudah_disahkan)) {
            $nilai_juri_tersimpan = [];
        }

        $stLiveInitV45 = $pdo->prepare("SELECT posisi_juri,nilai_komposisi,nilai_teknik
                                        FROM penilaian_sementara
                                        WHERE court_id=? AND peserta_id=? AND sudut=?
                                        ORDER BY posisi_juri ASC");
        $stLiveInitV45->execute([
            (int)$court_id_terpilih,
            (int)$peserta_id_terpilih,
            (string)$corner_aktif
        ]);

        foreach ($stLiveInitV45->fetchAll(PDO::FETCH_ASSOC) as $liveV45) {
            $posV45 = (int)($liveV45['posisi_juri'] ?? 0);
            $kV45 = (float)($liveV45['nilai_komposisi'] ?? 0);
            $tV45 = (float)($liveV45['nilai_teknik'] ?? 0);
            if ($posV45 <= 0 || ($kV45 == 0.0 && $tV45 == 0.0)) continue;

            $nilai_juri_tersimpan[$posV45] = [
                'nilai_komposisi'=>(string)$kV45,
                // T=0 adalah nilai sah, jangan diubah menjadi string kosong.
                'nilai_teknik'=>(string)$tV45,
            ];
        }
    } catch (Throwable $e) {
        // Fallback hasil_embu di atas tetap mempertahankan kompatibilitas histori.
    }
}

// V49 — konteks publish stage pada halaman aktif.
$embu_publish_ctx_v49=['eligible'=>false];
if(!$is_randori && $kelas_id_terpilih>0 && $peserta_id_terpilih>0){
    try{
        $embu_publish_ctx_v49=ipV49ResolveStageContext($pdo,(int)$kelas_id_terpilih,(int)$peserta_id_terpilih);
    }catch(Throwable $e){$embu_publish_ctx_v49=['eligible'=>false];}
}

$waza_merah = [];
$waza_putih = [];
$target_rundown_id = $_GET['id'] ?? $_GET['peserta_id'] ?? $_POST['peserta_id'] ?? ($peserta_id_terpilih ?? 0);

if ($target_rundown_id <= 0) {
    $court_id_ip = $_GET['court_id'] ?? $_SESSION['court_id'] ?? 1;
    try {
        $st_ses = $pdo->prepare("SELECT peserta_id FROM session_matras WHERE court_id = ? LIMIT 1");
        $st_ses->execute([$court_id_ip]);
        $target_rundown_id = (int)$st_ses->fetchColumn();
    } catch (\Throwable $e) {}
}

if (!function_exists('getWazaByEntity')) {
    function getWazaByEntity($pdo, $rdData, $corner, $rows) {
        if (empty($rdData) || !is_array($rdData)) return [];

        $norm = static function ($v) {
            $v = trim((string)$v);
            $v = preg_replace('/\s+/u', ' ', $v);
            return mb_strtolower($v, 'UTF-8');
        };

        $corner = strtolower($corner);
        $prefix = ($corner === 'putih') ? 'putih' : 'merah';
        $shortPrefix = ($corner === 'putih') ? 'p' : 'm';

        $rawAthleteStr = trim($rdData['atlet_' . $prefix] ?? $rdData['atlet_' . $shortPrefix] ?? '');
        $kontingenName = trim($rdData['kontingen_' . $prefix] ?? $rdData['kontingen_' . $shortPrefix] ?? '');
        $kelasId       = (int)($rdData['master_kelas_id'] ?? $rdData['kelas_id'] ?? 0);

        // Ambil nama kategori aktif agar atlet yang pernah terdaftar di beberapa kelas
        // tidak salah mengambil komposisi Waza dari kategori lain.
        $kategoriAktif = trim((string)($rdData['nama_kategori'] ?? $rdData['kategori'] ?? ''));
        if ($kategoriAktif === '' && $kelasId > 0) {
            try {
                $stK = $pdo->prepare("SELECT nama_kategori FROM master_kelas WHERE id = ? LIMIT 1");
                $stK->execute([$kelasId]);
                $kategoriAktif = trim((string)$stK->fetchColumn());
            } catch (\Throwable $e) {}
        }

        // Hilangkan tambahan kontingen dalam tanda kurung jika ada.
        $cleanAthleteStr = preg_replace('/\s*\(.*?\)\s*/u', '', $rawAthleteStr);
        $splitNames = preg_split('/\s*(?:\/|,|&|\bdan\b)\s*/iu', $cleanAthleteStr, -1, PREG_SPLIT_NO_EMPTY);
        $athleteNames = [];
        foreach ($splitNames as $sn) {
            $trimmed = trim($sn);
            if (mb_strlen($trimmed, 'UTF-8') >= 3) $athleteNames[] = $trimmed;
        }
        if (!$athleteNames && trim($cleanAthleteStr) !== '') $athleteNames[] = trim($cleanAthleteStr);

        // Cari kontingen id supaya pencocokan makin presisi.
        $kontingenId = 0;
        if ($kontingenName !== '' && $kontingenName !== '-') {
            try {
                $stKtg = $pdo->prepare("SELECT id FROM kontingen WHERE LOWER(TRIM(nama_kontingen)) = LOWER(TRIM(?)) LIMIT 1");
                $stKtg->execute([$kontingenName]);
                $kontingenId = (int)$stKtg->fetchColumn();
            } catch (\Throwable $e) {}
        }

        // Cari ID atlet: utamakan exact-name + kontingen, baru LIKE sebagai fallback.
        $athleteIds = [];
        foreach ($athleteNames as $aname) {
            try {
                if ($kontingenId > 0) {
                    $stA = $pdo->prepare("SELECT id FROM atlet WHERE kontingen_id = ? AND LOWER(TRIM(nama_lengkap)) = LOWER(TRIM(?))");
                    $stA->execute([$kontingenId, $aname]);
                } else {
                    $stA = $pdo->prepare("SELECT id FROM atlet WHERE LOWER(TRIM(nama_lengkap)) = LOWER(TRIM(?))");
                    $stA->execute([$aname]);
                }
                foreach ($stA->fetchAll(PDO::FETCH_COLUMN) as $aid) $athleteIds[] = (int)$aid;
            } catch (\Throwable $e) {}

            if (!$athleteIds) {
                try {
                    if ($kontingenId > 0) {
                        $stA2 = $pdo->prepare("SELECT id FROM atlet WHERE kontingen_id = ? AND nama_lengkap LIKE ? LIMIT 5");
                        $stA2->execute([$kontingenId, '%' . $aname . '%']);
                    } else {
                        $stA2 = $pdo->prepare("SELECT id FROM atlet WHERE nama_lengkap LIKE ? LIMIT 5");
                        $stA2->execute(['%' . $aname . '%']);
                    }
                    foreach ($stA2->fetchAll(PDO::FETCH_COLUMN) as $aid) $athleteIds[] = (int)$aid;
                } catch (\Throwable $e) {}
            }
        }

        foreach (['atlet_' . $prefix . '_id', 'atlet_' . $prefix . '_1_id', 'atlet_' . $prefix . '_2_id'] as $col) {
            if (!empty($rdData[$col]) && (int)$rdData[$col] > 0) $athleteIds[] = (int)$rdData[$col];
        }
        $athleteIds = array_values(array_unique(array_filter($athleteIds)));

        $kategoriNorm = $norm($kategoriAktif);
        $kontingenNorm = $norm($kontingenName);
        $bestRow = null;
        $bestScore = -999999;

        foreach ($rows as $r) {
            if (!is_array($r)) continue;
            $score = 0;

            $rowAtletId = (int)($r['atlet_id'] ?? $r['kenshi_id'] ?? $r['peserta_id'] ?? 0);
            if ($rowAtletId > 0 && in_array($rowAtletId, $athleteIds, true)) $score += 200;

            $rowKat = trim((string)($r['kategori_tanding'] ?? $r['nama_kategori'] ?? $r['kategori'] ?? ''));
            $rowKatNorm = $norm($rowKat);
            if ($kategoriNorm !== '' && $rowKatNorm !== '') {
                if ($rowKatNorm === $kategoriNorm) {
                    $score += 160;
                } elseif (str_contains($rowKatNorm, $kategoriNorm) || str_contains($kategoriNorm, $rowKatNorm)) {
                    $score += 80;
                } else {
                    // Kategori lain diberi penalti besar agar tidak merebut hasil kategori aktif.
                    $score -= 120;
                }
            }

            $rowKontingenId = (int)($r['kontingen_id'] ?? 0);
            $rowKontingen = trim((string)($r['nama_kontingen'] ?? $r['kontingen_nama'] ?? $r['kontingen'] ?? ''));
            if ($kontingenId > 0 && $rowKontingenId === $kontingenId) $score += 100;
            if ($kontingenNorm !== '' && $norm($rowKontingen) !== '') {
                if ($norm($rowKontingen) === $kontingenNorm) $score += 80;
                elseif (str_contains($norm($rowKontingen), $kontingenNorm) || str_contains($kontingenNorm, $norm($rowKontingen))) $score += 40;
            }

            $rowStrNorm = $norm(implode(' ', array_map(static fn($v) => is_scalar($v) ? (string)$v : '', array_values($r))));
            foreach ($athleteNames as $aname) {
                $an = $norm($aname);
                if ($an !== '' && str_contains($rowStrNorm, $an)) {
                    $score += 70;
                    break;
                }
            }

            // Lebih prioritaskan baris yang memang berisi komposisi Waza.
            $filled = 0;
            for ($i = 1; $i <= 6; $i++) {
                $w = trim((string)($r["waza_$i"] ?? $r["waza{$i}"] ?? $r["jurusan_$i"] ?? $r["jurus_$i"] ?? ''));
                if ($w !== '' && $w !== '-' && strtolower($w) !== 'null') $filled++;
            }
            $score += ($filled * 25);

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestRow = $r;
            }
        }

        // Jangan memakai baris yang sama sekali tidak punya relevansi identitas/kategori.
        if ($bestScore < 50) $bestRow = null;

        $res = [];
        for ($i = 1; $i <= 6; $i++) {
            $w = $bestRow ? trim((string)($bestRow["waza_$i"] ?? $bestRow["waza{$i}"] ?? $bestRow["jurusan_$i"] ?? $bestRow["jurus_$i"] ?? '')) : '';
            if ($w !== '' && $w !== '-' && strtolower($w) !== 'null') {
                $res[$i] = $w;
            } else {
                $res[$i] = "Susunan Waza Ke-$i (Belum Diisi)";
            }
        }

        return $res;
    }
}

if ($target_rundown_id > 0) {
    try {
        $stRd = $pdo->prepare("SELECT * FROM rundown_detail WHERE id = ? LIMIT 1");
        $stRd->execute([$target_rundown_id]);
        $rdData = $stRd->fetch(PDO::FETCH_ASSOC);
        
        if ($rdData) {
            $mappingRows = [];
            try {
                $stMap = $pdo->query("
                    SELECT p.*, k.nama_kontingen as nama_kontingen 
                    FROM pemetaan_by_name p 
                    LEFT JOIN kontingen k ON p.kontingen_id = k.id
                ");
                $mappingRows = $stMap->fetchAll(PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                $stMap = $pdo->query("SELECT * FROM pemetaan_by_name");
                $mappingRows = $stMap->fetchAll(PDO::FETCH_ASSOC);
            }

            // V17: bila rundown masih memakai placeholder, gunakan identitas display yang telah di-resolve
            // agar lookup Waza tidak gagal hanya karena teks PASANGAN #ID.
            $metaWazaV17 = $input_display_meta[(int)$target_rundown_id] ?? [];
            if (!empty($metaWazaV17)) {
                $rdData['atlet_merah'] = $metaWazaV17['nama_merah'] ?? ($rdData['atlet_merah'] ?? '');
                $rdData['atlet_putih'] = $metaWazaV17['nama_putih'] ?? ($rdData['atlet_putih'] ?? '');
                $rdData['kontingen_merah'] = $metaWazaV17['kontingen_merah'] ?? ($rdData['kontingen_merah'] ?? '');
                $rdData['kontingen_putih'] = $metaWazaV17['kontingen_putih'] ?? ($rdData['kontingen_putih'] ?? '');
            }
            $waza_merah = getWazaByEntity($pdo, $rdData, 'merah', $mappingRows);
            $waza_putih = getWazaByEntity($pdo, $rdData, 'putih', $mappingRows);
        }
    } catch (\Throwable $e) {}
}

$fallback_waza = [];
for ($i = 1; $i <= 6; $i++) {
    $fallback_waza[$i] = "Susunan Waza Ke-$i (Belum Diisi)";
}

if (empty($waza_merah) || count($waza_merah) < 6) {
    for ($i = 1; $i <= 6; $i++) {
        if (!isset($waza_merah[$i]) || $waza_merah[$i] === "") $waza_merah[$i] = $fallback_waza[$i];
    }
}

if (empty($waza_putih) || count($waza_putih) < 6) {
    for ($i = 1; $i <= 6; $i++) {
        if (!isset($waza_putih[$i]) || $waza_putih[$i] === "") $waza_putih[$i] = $fallback_waza[$i];
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master Control Penilaian - Court <?= htmlspecialchars($court_code) ?> - Shorinji Kempo</title>
    <script>
        // C1.1: jangan biarkan browser mengembalikan posisi scroll lama saat pindah partai/reload.
        if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Plus Jakarta Sans', 'sans-serif'] },
                    colors: { bg_dark: '#070b14', bg_panel: '#131d2c', border_dark: '#263448' }
                }
            }
        }
    </script>
        <style>
        /* ==============================================================
           INPUT PENILAIAN V26 — UI FIX 90%
           Menyamakan tampilan halaman dengan browser zoom 90% secara permanen.
           Tidak mengubah scoring, timer, AJAX, pengesahan, TV sync, atau database.
           ============================================================== */
        html { background-color: #070b14; }
        body {
            background-color: #070b14;
            color: #f8fafc;
            font-family: 'Plus Jakarta Sans', sans-serif;
            zoom: 0.90;
        }
        /* Fallback untuk browser yang tidak mendukung CSS zoom. */
        @supports not (zoom: 1) {
            body {
                transform: scale(0.90);
                transform-origin: top left;
                width: 111.111111%;
                min-height: 111.111111vh;
            }
        }
        .glass-panel { background: #131d2c; }
        
        /* Animasi slide-in dari kanan untuk panel pelanggaran */
        @keyframes slideInRightPanel {
            from { transform: translateX(120%); opacity: 0; }
            to   { transform: translateX(0);    opacity: 1; }
        }
        .animate-slide-in-right {
            animation: slideInRightPanel 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        }

        /* BLOK WARNA PENUGASAN COURT
           Maksimal 4 partai berurutan dari kelas yang sama memakai satu warna dasar. */
        #assignment-section tbody tr.assignment-group-row {
            transition: background-color .18s ease, box-shadow .18s ease, filter .18s ease;
        }
        #assignment-section tbody tr.assignment-group-0 { background-color: rgba(30, 64, 175, .24); }
        #assignment-section tbody tr.assignment-group-1 { background-color: rgba(6, 95, 70, .24); }
        #assignment-section tbody tr.assignment-group-2 { background-color: rgba(88, 28, 135, .24); }
        #assignment-section tbody tr.assignment-group-3 { background-color: rgba(146, 64, 14, .24); }

        #assignment-section tbody tr.assignment-group-row:hover {
            filter: brightness(1.14);
        }
        #assignment-section tbody tr.assignment-selected {
            box-shadow: inset 4px 0 0 #3b82f6, inset 0 0 0 1px rgba(96, 165, 250, .55);
        }
        #assignment-section tbody tr.assignment-active {
            box-shadow: inset 0 0 0 1px rgba(59, 130, 246, .40);
        }
        #assignment-section tbody tr.assignment-selected.assignment-active {
            box-shadow: inset 4px 0 0 #3b82f6, inset 0 0 0 1px rgba(96, 165, 250, .70);
        }


        /* ==============================================================
           RANDORI COCKPIT UI V1.1 - SCORE POSITION REFINEMENT
           Tidak mengubah scoring, timer, warning, AJAX, TV sync, atau DB.
           ============================================================= */
        #randori-cockpit .randori-headbar {
            position: relative;
        }
        #randori-cockpit .randori-match-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 190px minmax(0, 1fr);
            gap: 14px;
            align-items: start;
        }
        #randori-cockpit .randori-side-card {
            min-width: 0;
            padding: 14px;
        }
        #randori-cockpit .randori-athlete-photo {
            width: 58px;
            height: 72px;
        }
        #randori-cockpit .randori-athlete-score-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(118px, 29%);
            gap: 12px;
            align-items: center;
            width: 100%;
            min-height: 96px;
        }
        #randori-cockpit .randori-athlete-info {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        #randori-cockpit .randori-score-zone {
            min-width: 0;
            align-self: stretch;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            padding: 2px 6px;
        }
        #randori-cockpit .randori-score-label {
            font-size: 9px;
            font-weight: 900;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: .11em;
            margin-bottom: 3px;
        }
        #randori-cockpit .randori-score-number {
            font-size: clamp(4.5rem, 5.8vw, 6.5rem);
            line-height: .82;
            margin: 0;
            min-width: 1.2em;
            text-align: center;
            font-variant-numeric: tabular-nums;
            letter-spacing: -.055em;
        }
        #randori-cockpit .randori-warning-box {
            padding: 8px;
            margin-top: 6px;
        }
        #randori-cockpit .randori-warning-box .randori-warning-summary {
            min-height: 13px;
            margin-top: 4px;
        }
        #randori-cockpit .randori-control-btn {
            min-height: 38px;
            padding-top: 8px;
            padding-bottom: 8px;
            line-height: 1.08;
        }
        #randori-cockpit .randori-timer-column {
            position: sticky;
            top: 10px;
            z-index: 20;
        }
        #randori-cockpit .randori-timer-card {
            background: #090e18;
            border: 1px solid #263448;
            border-radius: 16px;
            padding: 12px 10px;
            box-shadow: 0 16px 35px rgba(0,0,0,.28);
            text-align: center;
        }
        #randori-cockpit #timer-display {
            font-size: clamp(2.25rem, 4.2vw, 4rem);
            line-height: 1;
        }
        #randori-cockpit .randori-timer-actions {
            display: grid;
            grid-template-columns: 1fr;
            gap: 7px;
            margin-top: 10px;
        }
        #randori-cockpit .randori-live-box {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            border: 1px solid rgba(59,130,246,.30);
            background: rgba(59,130,246,.08);
            border-radius: 12px;
            padding: 7px 10px;
        }
        #randori-cockpit .randori-save-btn {
            margin-top: 12px;
        }
        @media (min-width: 1024px) and (max-height: 850px) {
            #randori-cockpit { padding: 14px !important; }
            #randori-cockpit .randori-headbar { margin-bottom: 10px !important; padding-bottom: 10px !important; }
            #randori-cockpit .randori-side-card { padding: 11px; }
            #randori-cockpit .randori-athlete-photo { width: 52px; height: 62px; }
            #randori-cockpit .randori-athlete-score-row { min-height: 82px; grid-template-columns: minmax(0, 1fr) minmax(108px, 28%); gap: 10px; }
            #randori-cockpit .randori-athlete-info { gap: 10px; }
            #randori-cockpit .randori-score-number { font-size: clamp(4.25rem, 5.7vw, 5.4rem); }
            #randori-cockpit .randori-control-btn { min-height: 35px; padding-top: 7px; padding-bottom: 7px; }
            #randori-cockpit .randori-timer-card { padding: 10px 8px; }
        }
        @media (max-width: 1023px) {
            #randori-cockpit .randori-match-grid {
                grid-template-columns: 1fr;
            }
            #randori-cockpit .randori-athlete-score-row {
                grid-template-columns: minmax(0, 1fr) minmax(120px, 26%);
            }
            #randori-cockpit .randori-score-number {
                font-size: clamp(4.2rem, 11vw, 5.5rem);
            }
            #randori-cockpit .randori-timer-column {
                position: sticky;
                top: 6px;
                order: -1;
            }
            #randori-cockpit .randori-timer-card {
                display: grid;
                grid-template-columns: 1fr auto;
                align-items: center;
                gap: 10px;
                text-align: left;
            }
            #randori-cockpit .randori-timer-actions {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                margin-top: 0;
            }
        }
        @media (max-width: 560px) {
            #randori-cockpit .randori-athlete-score-row {
                grid-template-columns: minmax(0, 1fr) 96px;
                gap: 8px;
                min-height: 82px;
            }
            #randori-cockpit .randori-athlete-info { gap: 8px; }
            #randori-cockpit .randori-athlete-photo { width: 48px; height: 60px; }
            #randori-cockpit .randori-score-number { font-size: clamp(3.8rem, 18vw, 4.8rem); }
            #randori-cockpit .randori-score-label { font-size: 8px; }
        }


        /* ==============================================================
           EMBU COCKPIT UI V1 - PRESENTATION ONLY
           Tidak mengubah timer, K/T, denda, autosave, SAHKAN, TV, audit, DB.
           ============================================================== */
        #embu-cockpit .embu-identity-card {
            padding: 14px;
        }
        #embu-cockpit .embu-media {
            min-height: 132px;
            margin-top: 8px;
            margin-bottom: 8px;
            padding: 10px;
        }
        #embu-cockpit .embu-athlete-photo {
            width: 72px;
            height: 96px;
        }
        #embu-cockpit .embu-primary-action {
            min-height: 38px;
            padding-top: 9px;
            padding-bottom: 9px;
        }
        #embu-cockpit .embu-waza-actions {
            margin-top: 8px;
        }
        #embu-cockpit .embu-waza-actions button {
            min-height: 36px;
            padding-top: 7px;
            padding-bottom: 7px;
            font-size: 10px;
        }
        #embu-cockpit .embu-score-panel {
            padding: 14px;
        }
        #embu-cockpit .embu-timer-strip {
            padding: 10px 12px;
            margin-bottom: 10px;
            display: grid;
            grid-template-columns: auto auto minmax(190px, 1fr);
            align-items: center;
            gap: 12px;
        }
        #embu-cockpit .embu-timer-box {
            min-width: 170px;
            padding: 7px 16px;
        }
        #embu-cockpit #timer-display {
            font-size: clamp(2.35rem, 3.4vw, 3.4rem);
            line-height: .95;
            font-variant-numeric: tabular-nums;
        }
        #embu-cockpit .embu-timer-actions {
            display: grid;
            grid-template-columns: 1fr;
            gap: 6px;
            min-width: 112px;
        }
        #embu-cockpit .embu-timer-action {
            min-height: 36px;
            padding: 7px 15px;
        }
        #embu-cockpit .embu-time-note {
            font-size: 10px;
            line-height: 1.45;
        }
        #embu-cockpit .embu-corner-tabs {
            gap: 8px;
            margin-bottom: 10px;
        }
        #embu-cockpit .embu-corner-tab {
            padding-top: 8px;
            padding-bottom: 8px;
        }
        #embu-cockpit .embu-judges-grid {
            gap: 8px;
            margin-bottom: 10px;
        }
        #embu-cockpit .embu-judges-grid[data-judge-count="3"] {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        #embu-cockpit .embu-judges-grid[data-judge-count="5"] {
            grid-template-columns: repeat(5, minmax(0, 1fr));
        }
        #embu-cockpit .embu-judge-card {
            padding: 10px;
            border-radius: 14px;
            min-width: 0;
        }
        #embu-cockpit .embu-k-input {
            font-size: clamp(1.65rem, 2.1vw, 2.15rem);
            line-height: 1.05;
            font-variant-numeric: tabular-nums;
        }
        #embu-cockpit .embu-t-input {
            font-size: clamp(1.05rem, 1.45vw, 1.4rem);
            line-height: 1.05;
            font-variant-numeric: tabular-nums;
        }
        #embu-cockpit .embu-subtotal {
            margin-top: 7px;
            min-height: 14px;
        }
        #embu-cockpit .embu-summary-bar {
            padding: 12px 14px;
            gap: 10px;
        }
        #embu-cockpit .embu-denda-input {
            font-size: 1.5rem;
            line-height: 1;
        }
        #embu-cockpit .embu-total-preview {
            font-size: clamp(2.5rem, 4vw, 4rem);
            line-height: .95;
            font-variant-numeric: tabular-nums;
        }
        #embu-cockpit .embu-sahkan {
            min-height: 54px;
            padding-top: 10px;
            padding-bottom: 10px;
        }
        #embu-cockpit .embu-result-box,
        #embu-cockpit .embu-approved-box {
            margin-bottom: 10px;
            padding: 10px 12px;
        }

        @media (min-width: 1280px) and (max-height: 850px) {
            #embu-cockpit { gap: 14px !important; }
            #embu-cockpit .embu-identity-card { padding: 11px; }
            #embu-cockpit .embu-media { min-height: 112px; padding: 7px; margin-top: 6px; margin-bottom: 6px; }
            #embu-cockpit .embu-athlete-photo { width: 62px; height: 82px; }
            #embu-cockpit .embu-primary-action { min-height: 34px; padding-top: 7px; padding-bottom: 7px; }
            #embu-cockpit .embu-score-panel { padding: 11px; }
            #embu-cockpit .embu-timer-strip { padding: 8px 10px; gap: 9px; margin-bottom: 8px; }
            #embu-cockpit .embu-timer-box { min-width: 152px; padding: 6px 12px; }
            #embu-cockpit .embu-timer-action { min-height: 32px; padding: 6px 12px; }
            #embu-cockpit .embu-corner-tabs { margin-bottom: 8px; }
            #embu-cockpit .embu-corner-tab { padding-top: 7px; padding-bottom: 7px; }
            #embu-cockpit .embu-judge-card { padding: 8px; }
            #embu-cockpit .embu-summary-bar { padding: 9px 12px; }
            #embu-cockpit .embu-sahkan { min-height: 48px; }
        }

        @media (max-width: 1279px) {
            #embu-cockpit .embu-timer-strip {
                grid-template-columns: minmax(150px, auto) auto 1fr;
            }
        }
        @media (max-width: 820px) {
            #embu-cockpit .embu-timer-strip {
                grid-template-columns: 1fr auto;
            }
            #embu-cockpit .embu-time-note {
                grid-column: 1 / -1;
            }
            #embu-cockpit .embu-judges-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            }
        }
        @media (max-width: 520px) {
            #embu-cockpit .embu-timer-strip { grid-template-columns: 1fr; }
            #embu-cockpit .embu-timer-actions { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            #embu-cockpit .embu-judges-grid { grid-template-columns: 1fr !important; }
            #embu-cockpit .embu-athlete-photo { width: 64px; height: 86px; }
        }


        /* ==============================================================
           INPUT PENILAIAN V27 — RESPONSIVE DESKTOP 90%-LIKE
           Browser zoom 90% mengubah effective viewport sehingga breakpoint
           Tailwind XL ikut aktif. CSS zoom saja tidak melakukan itu.
           Override ini membuat layout desktop kiri/kanan aktif lebih awal,
           sehingga tampilan 100% menyerupai browser zoom 90%.
           ============================================================== */
        @media (min-width: 1050px) {
            /* EMBU: paksa cockpit 12 kolom lebih awal dari breakpoint XL 1280px. */
            #embu-cockpit {
                display: grid !important;
                grid-template-columns: repeat(12, minmax(0, 1fr)) !important;
                gap: 12px !important;
                align-items: start;
            }
            #embu-cockpit > div:first-child {
                grid-column: span 3 / span 3 !important;
                min-width: 0;
            }
            #embu-cockpit > .embu-score-panel {
                grid-column: span 9 / span 9 !important;
                min-width: 0;
            }

            /* Identitas kiri dibuat kompak, tetapi teks utama tetap nyaman dibaca. */
            #embu-cockpit .embu-identity-card {
                padding: 10px !important;
            }
            #embu-cockpit .embu-media {
                min-height: 104px !important;
                padding: 7px !important;
                margin-top: 5px !important;
                margin-bottom: 5px !important;
            }
            #embu-cockpit .embu-athlete-photo {
                width: 60px !important;
                height: 80px !important;
            }
            #embu-cockpit .embu-identity-card .text-lg {
                font-size: 1.08rem !important;
                line-height: 1.32 !important;
            }
            #embu-cockpit .embu-identity-card .text-sm {
                font-size: .82rem !important;
            }
            #embu-cockpit .embu-primary-action {
                min-height: 32px !important;
                padding-top: 6px !important;
                padding-bottom: 6px !important;
            }
            #embu-cockpit .embu-waza-actions button {
                min-height: 32px !important;
                padding-top: 6px !important;
                padding-bottom: 6px !important;
            }

            /* Panel skor kanan diringkas agar timer + 5 juri + total muat satu layar. */
            #embu-cockpit .embu-score-panel {
                padding: 10px !important;
            }
            #embu-cockpit .embu-timer-strip {
                padding: 7px 9px !important;
                margin-bottom: 7px !important;
                gap: 8px !important;
                grid-template-columns: minmax(150px, 180px) minmax(95px, 118px) minmax(0, 1fr) !important;
            }
            #embu-cockpit .embu-timer-box {
                min-width: 0 !important;
                padding: 5px 10px !important;
            }
            #embu-cockpit #timer-display {
                font-size: clamp(2.25rem, 3.1vw, 3.2rem) !important;
            }
            #embu-cockpit .embu-timer-action {
                min-height: 30px !important;
                padding: 5px 10px !important;
            }
            #embu-cockpit .embu-time-note {
                font-size: 10.5px !important;
                line-height: 1.35 !important;
            }

            #embu-cockpit .embu-judges-grid[data-judge-count="3"] {
                grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
                gap: 10px !important;
                margin-bottom: 7px !important;
            }
            #embu-cockpit .embu-judges-grid[data-judge-count="5"] {
                grid-template-columns: repeat(5, minmax(0, 1fr)) !important;
                gap: 7px !important;
                margin-bottom: 7px !important;
            }
            #embu-cockpit .embu-judges-grid[data-judge-count="3"] .embu-judge-card {
                padding: 10px 9px !important;
                border-radius: 12px !important;
            }
            #embu-cockpit .embu-judges-grid[data-judge-count="5"] .embu-judge-card {
                padding: 8px 7px !important;
                border-radius: 12px !important;
            }
            #embu-cockpit .embu-judges-grid[data-judge-count="3"] .embu-judge-card .text-xs {
                font-size: .84rem !important;
            }
            #embu-cockpit .embu-judges-grid[data-judge-count="5"] .embu-judge-card .text-xs {
                font-size: .78rem !important;
            }
            #embu-cockpit .embu-judges-grid[data-judge-count="3"] .embu-k-input {
                font-size: clamp(1.7rem, 2.2vw, 2.2rem) !important;
            }
            #embu-cockpit .embu-judges-grid[data-judge-count="5"] .embu-k-input {
                font-size: clamp(1.55rem, 1.9vw, 2rem) !important;
            }
            #embu-cockpit .embu-judges-grid[data-judge-count="3"] .embu-t-input {
                font-size: clamp(1.08rem, 1.35vw, 1.4rem) !important;
            }
            #embu-cockpit .embu-judges-grid[data-judge-count="5"] .embu-t-input {
                font-size: clamp(1rem, 1.25vw, 1.28rem) !important;
            }
            #embu-cockpit .embu-summary-bar {
                padding: 8px 10px !important;
                gap: 8px !important;
            }
            #embu-cockpit .embu-total-preview {
                font-size: clamp(2.35rem, 3.4vw, 3.6rem) !important;
            }
            #embu-cockpit .embu-sahkan {
                min-height: 44px !important;
            }
        }

        /* Desktop/laptop yang tidak terlalu lebar: kiri sedikit dipersempit,
           tetapi tetap dua kolom seperti tampilan browser 90%. */
        @media (min-width: 1050px) and (max-width: 1199px) {
            #embu-cockpit > div:first-child {
                grid-column: span 3 / span 3 !important;
            }
            #embu-cockpit > .embu-score-panel {
                grid-column: span 9 / span 9 !important;
            }
            #embu-cockpit .embu-athlete-photo {
                width: 54px !important;
                height: 72px !important;
            }
            #embu-cockpit .embu-identity-card .text-lg {
                font-size: 1rem !important;
            }
        }


        /* =========================================================
           PANEL WASIT PANITERA V2 - RESPONSIVE
           ========================================================= */
        #modalPanelWasitPanitera {
            padding: clamp(8px, 2vw, 16px);
        }

        #panelWasitPaniteraDialog {
            width: min(100%, 620px);
            max-height: min(94dvh, 820px);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        #panelWasitPaniteraHeader {
            flex: 0 0 auto;
        }

        #panelWasitPaniteraBody {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: thin;
        }

        .panel-wasit-row {
            display: grid;
            grid-template-columns: 52px minmax(0, 1fr) 28px;
            gap: 12px;
            align-items: center;
        }

        .panel-wasit-name {
            white-space: normal;
            overflow-wrap: anywhere;
            word-break: break-word;
            line-height: 1.15;
        }

        #panelWasitPaniteraActions {
            position: sticky;
            bottom: -1px;
            z-index: 2;
            background: linear-gradient(to top, #0d1522 82%, rgba(13,21,34,.86));
            padding-top: 12px;
            padding-bottom: 2px;
        }

        @media (max-width: 640px) {
            #modalPanelWasitPanitera {
                align-items: flex-end;
                padding: 0;
            }

            #panelWasitPaniteraDialog {
                width: 100%;
                max-width: none;
                max-height: 92dvh;
                border-radius: 22px 22px 0 0;
                border-left-width: 0;
                border-right-width: 0;
                border-bottom-width: 0;
            }

            #panelWasitPaniteraHeader {
                padding: 12px 14px;
            }

            #panelWasitPaniteraHeader h3 {
                font-size: 1rem;
                line-height: 1.1;
            }

            #panelWasitPaniteraBody {
                padding: 12px;
            }

            .panel-wasit-row {
                grid-template-columns: 44px minmax(0, 1fr) 22px;
                gap: 9px;
                padding: 9px 10px !important;
                border-radius: 12px;
            }

            .panel-wasit-slot {
                width: 44px !important;
                height: 40px !important;
                border-radius: 10px !important;
                font-size: 11px !important;
            }

            .panel-wasit-name {
                font-size: 12px !important;
            }

            #panelWasitPaniteraGuide {
                padding: 10px 12px;
            }

            #panelWasitPaniteraGuide .guide-copy {
                font-size: 10px;
                line-height: 1.45;
            }

            #panelWasitPaniteraActions {
                grid-template-columns: 1fr !important;
                gap: 8px;
            }

            #panelWasitPaniteraActions button {
                min-height: 44px;
            }
        }

        @media (max-height: 680px) {
            #panelWasitPaniteraDialog {
                max-height: 96dvh;
            }

            #panelWasitPaniteraHeader {
                padding-top: 9px;
                padding-bottom: 9px;
            }

            #panelWasitPaniteraBody {
                padding-top: 9px;
                padding-bottom: 9px;
            }

            #panelWasitPaniteraList {
                gap: 6px !important;
            }

            .panel-wasit-row {
                padding-top: 7px !important;
                padding-bottom: 7px !important;
            }

            #panelWasitPaniteraGuide {
                margin-top: 8px !important;
            }

            #panelWasitPaniteraActions {
                margin-top: 8px !important;
            }
        }

        @media (max-width: 420px) {
            #panelWasitPaniteraPartai {
                font-size: 9px;
            }

            .panel-wasit-row {
                grid-template-columns: 40px minmax(0, 1fr) 18px;
                gap: 8px;
            }

            .panel-wasit-slot {
                width: 40px !important;
                height: 38px !important;
            }

            .panel-wasit-name {
                font-size: 11px !important;
            }
        }
    </style>
</head>
<body class="p-3 md:p-6 min-h-screen flex flex-col antialiased">
    <div id="toast-container" class="fixed bottom-6 right-6 z-50 flex flex-col gap-2 pointer-events-none"></div>

    <header class="max-w-[1700px] mx-auto w-full glass-panel border border-border_dark rounded-2xl p-4 mb-6 shadow-2xl flex flex-wrap justify-between items-center gap-4">
        <div class="flex items-center gap-4 flex-wrap flex-1">
            <div class="w-36">
                <label class="block text-[9px] font-extrabold text-slate-400 uppercase tracking-widest mb-1">GELANGGANG</label>
                <?php if ($is_panitera_locked): ?>
                    <div class="bg-red-600 text-white border border-red-500 rounded-xl px-3 py-2 text-xs font-black shadow flex items-center justify-center">
                        COURT <?= htmlspecialchars($court_code) ?>
                    </div>
                <?php else: ?>
                    <select name="court_id_select" onchange="gantiCourt(this)" class="w-full bg-[#090e18] text-white border border-border_dark rounded-xl px-3 py-2 text-xs font-bold outline-none cursor-pointer">
                        <?php foreach($court_list as $court): ?>
                            <option value="<?= $court['id'] ?>" <?= ((int)$court['id'] === (int)$court_id_terpilih) ? 'selected' : '' ?>><?= htmlspecialchars($court['nama']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <div class="flex-1 min-w-[240px]">
                <label class="block text-[9px] font-extrabold text-slate-400 uppercase tracking-widest mb-1">KATEGORI LOMBA</label>
                <select name="kelas_id" onchange="gantiKategori(this)" class="w-full bg-[#090e18] text-white border border-border_dark rounded-xl px-3 py-2 text-xs font-bold outline-none cursor-pointer">
                    <?php foreach($kategori_list as $kat): ?>
                        <option value="<?= $kat['id'] ?>" <?= ((int)$kat['id'] === (int)$kelas_id_terpilih) ? 'selected' : '' ?>>
                            [<?= strtoupper($kat['jenis'] ?? '-') ?>] <?= htmlspecialchars($kat['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex-1 min-w-[280px]">
                <label class="block text-[9px] font-extrabold text-slate-400 uppercase tracking-widest mb-1">GILIRAN TAMPIL (RUNDOWN)</label>
                <select name="peserta_id" onchange="gantiPesertaGlobal(this)" class="w-full bg-[#090e18] text-white border border-border_dark rounded-xl px-3 py-2 text-xs font-bold outline-none cursor-pointer">
                    <?php if(empty($jadwal_terurut)): ?>
                        <option value="">(Belum Ada Jadwal untuk Kelas Ini)</option>
                    <?php else: ?>
                        <?php foreach($jadwal_terurut as $p): ?>
                            <option value="<?= $p['id'] ?>" data-kelas="<?= $p['master_kelas_id'] ?>" <?= empty($p['gate_ready']) && ($p['status'] ?? '') !== 'done' ? 'disabled' : '' ?> <?= ((int)$p['id'] === $peserta_id_terpilih) ? 'selected' : '' ?>><?= empty($p['gate_ready']) && ($p['status'] ?? '') !== 'done' ? '🔒 ' : '' ?><?= htmlspecialchars($p['rundown_label']) ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
        </div>

        <div class="flex items-center gap-3 border-l border-border_dark pl-4">
            <button type="button" onclick="openVarModal()" class="bg-red-600 hover:bg-red-700 text-white text-xs font-black p-2.5 rounded-xl shadow-lg cursor-pointer" title="Rekam VAR">📹</button>
        </div>
    </header>


    <!-- V30.1 RESTORE: tombol PEMANGGILAN PESERTA -->
    <div class="max-w-[1700px] mx-auto w-full mb-4 flex justify-center">
        <a href="urutanmain.php?court=<?= (int)$court_id_terpilih ?>"
           target="_blank"
           rel="noopener"
           class="inline-flex items-center justify-center gap-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-sm md:text-base px-8 py-3 rounded-2xl shadow-lg uppercase tracking-wide transition">
            📣 PEMANGGILAN PESERTA
        </a>
    </div>

    <?php if ($requested_locked_notice !== ''): ?>
    <div class="max-w-[1700px] mx-auto w-full mb-4 rounded-2xl border border-amber-500/50 bg-amber-950/50 px-4 py-3 text-amber-200 text-xs font-bold shadow-lg">
        🔒 <?= htmlspecialchars($requested_locked_notice) ?>
    </div>
    <?php endif; ?>

    <?php
    // V50.34: hanya membaca konfigurasi untuk dropdown tampilan, tanpa menulis database.
    $mkDayCountV5034 = 0;
    try {
        $mkDayStmtV5034 = $pdo->query("SELECT jumlah_hari FROM config_jadwal WHERE id = 1 LIMIT 1");
        if ($mkDayStmtV5034) {
            $mkDayCountV5034 = max(0, (int)$mkDayStmtV5034->fetchColumn());
        }
    } catch (Throwable $e) { /* Jika konfigurasi gagal dibaca, daftar lama tetap tampil. */ }

    // V50.18 — Ringkasan progres Court aktif.
    $assignment_total_v5018 = count($penugasan_paniteras_tampil);
    $assignment_belum_main_v5018 = 0;
    foreach ($penugasan_paniteras_tampil as $assignment_row_v5018) {
        $status_v5018 = strtolower(trim((string)($assignment_row_v5018['assignment_status'] ?? 'queued')));
        if (!in_array($status_v5018, ['done','skipped'], true)) {
            $assignment_belum_main_v5018++;
        }
    }
    ?>

    <div id="mk139-assignment-notice" hidden style="margin:12px auto;max-width:1700px;padding:12px;background:#78350f;color:#fff;border-radius:10px" role="status">Jadwal telah berubah. Jangan panggil partai dari daftar lama. Selesaikan partai aktif dan muat ulang daftar. <button type="button" id="mk139-reload" style="padding:8px;background:#fbbf24;color:#111827;border-radius:6px">Muat Ulang Penugasan</button></div>
<script>
(function(){'use strict';const revision=<?= json_encode(mk139AssignmentSignature($penugasan_paniteras??[])) ?>, court=<?= (int)$court_id_terpilih ?>;let busy=false,changed=false;
async function check(){if(busy||changed||document.hidden)return;busy=true;try{const u=new URL(location.href);u.search='';u.searchParams.set('action','mk139_assignment_revision');u.searchParams.set('court_id',court);const r=await fetch(u,{cache:'no-store',credentials:'same-origin'});if(!r.ok)return;const d=await r.json();if(d.status==='success'&&d.revision!==revision){changed=true;document.getElementById('mk139-assignment-notice').hidden=false;}}catch(e){}finally{busy=false;}}
document.getElementById('mk139-reload').addEventListener('click',()=>{if(confirm('Pastikan nilai yang sedang diinput telah tersimpan. Muat ulang daftar?'))location.reload();});setInterval(check,15000);document.addEventListener('visibilitychange',check);check();
})();
</script>
<section id="assignment-section" class="max-w-[1700px] mx-auto w-full glass-panel border border-border_dark rounded-2xl p-4 mb-6 shadow-xl">
        <div class="flex items-center justify-between gap-3 mb-3 flex-nowrap">
            <h2 class="text-[11px] font-black text-white uppercase tracking-wider flex items-center gap-2 min-w-0 shrink">
                <span class="w-2 h-2 rounded-full bg-blue-500 animate-pulse shrink-0"></span>
                <span class="whitespace-nowrap">Urutan Penugasan Court <?= htmlspecialchars($court_code) ?></span>
            </h2>

            <div class="inline-flex items-center gap-2 rounded-xl border border-cyan-800/60 bg-slate-950/60 px-3 py-1.5 shadow-inner whitespace-nowrap shrink-0">
                <span class="text-[8px] font-black uppercase tracking-wide text-slate-500">Belum Main</span>
                <span id="mk-day-remaining-v5034" class="text-sm font-black text-amber-300"><?= (int)$assignment_belum_main_v5018 ?></span>
                <span class="text-slate-600 font-black">/</span>
                <span class="text-[8px] font-black uppercase tracking-wide text-slate-500">Total</span>
                <span id="mk-day-total-v5034" class="text-sm font-black text-cyan-300"><?= (int)$assignment_total_v5018 ?></span>
            </div>

            <?php if ($penugasan_aktif): ?>
            <div class="flex items-center justify-end gap-1.5 flex-nowrap shrink-0">
                <button type="button" onclick="openModalPengesahan()" class="bg-purple-600 hover:bg-purple-500 text-white font-black text-[9px] px-2.5 py-1.5 rounded-lg shadow uppercase tracking-wide cursor-pointer whitespace-nowrap">
                    ✒️ Panel Pengesahan
                </button>
                <button type="button" onclick="goToNextMatch()" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-[9px] px-2.5 py-1.5 rounded-lg shadow uppercase tracking-wide cursor-pointer whitespace-nowrap">
                    ⏭️ Partai Berikutnya
                </button>
                <button type="button" onclick="finishAssignment(<?= (int)$penugasan_aktif['id'] ?>)" class="bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[9px] px-2.5 py-1.5 rounded-lg shadow uppercase tracking-wide cursor-pointer whitespace-nowrap">
                    ✅ Selesai Partai #<?= (int)$penugasan_aktif['urutan'] ?> & Lanjut
                </button>
            </div>
            <?php endif; ?>
        </div>
        <?php if($is_admin_login): ?><div class="mb-2"><a class="inline-block bg-amber-700 hover:bg-amber-600 text-white font-black text-xs px-3 py-2 rounded-lg" href="input_penilaian.php?sync_drawing=1&amp;court_id=<?= (int)$court_id_terpilih ?>&amp;kelas_id=<?= (int)$kelas_id_terpilih ?>&amp;peserta_id=<?= (int)$peserta_id_terpilih ?>" target="_blank">SINKRON DRAWING (DARURAT)</a></div><?php endif; ?>
        <!-- V50.34: filter lokal, bukan pemilihan partai atau perubahan hari pertandingan. -->
        <style>#assignment-scroll tr[data-mk-day-v5034][hidden], #mk-day-empty-v5034[hidden] { display: none !important; }</style>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mb-2">
            <label for="mk-day-filter-v5034" class="text-[10px] font-black text-slate-300 uppercase tracking-wide">Hari Pertandingan</label>
            <select id="mk-day-filter-v5034" class="bg-slate-950 border border-border_dark rounded-lg text-xs text-white font-bold px-2 py-1" <?= $mkDayCountV5034 <= 0 ? 'disabled' : '' ?>>
                <option value="all">Semua Hari</option>
                <?php for ($mkDayIndexV5034 = 1; $mkDayIndexV5034 <= $mkDayCountV5034; $mkDayIndexV5034++): ?>
                    <option value="<?= $mkDayIndexV5034 ?>">Hari <?= $mkDayIndexV5034 ?></option>
                <?php endfor; ?>
            </select>
            <span id="mk-day-note-v5034" class="text-[10px] text-slate-400" aria-live="polite"><?= $mkDayCountV5034 > 0 ? 'Filter daftar saja; tombol utama tetap mengikuti partai aktif.' : 'Konfigurasi hari belum terbaca; semua partai tetap ditampilkan.' ?></span>
        </div>
        <div id="assignment-scroll" class="overflow-x-hidden max-h-36 overflow-y-auto">
            <table class="w-full table-fixed text-left text-xs">
                <thead class="text-[9px] uppercase tracking-widest text-slate-400 bg-[#090e18] sticky top-0">
                    <tr>
                        <th class="px-1.5 py-2 w-[5%] text-center">Urut</th>
                        <th class="px-1.5 py-2 w-[10%] text-center">Game</th>
                        <th class="px-1.5 py-2 w-[22%]">Kategori</th>
                        <th class="px-1.5 py-2 w-[45%]">Partai / Peserta</th>
                        <th class="px-1.5 py-2 w-[9%] text-center">Status</th>
                        <th class="px-1.5 py-2 w-[9%] text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border_dark/60">
<?php
// V50.23 — urutan tabel tetap authoritative/original.
// Hanya viewport yang digeser ke baris MAIN.
$assignment_color_index = -1;
$assignment_color_last_class = null;
$assignment_color_count = 4;
?>
<?php foreach ($penugasan_paniteras_tampil as $row): 
    $row_class_id = (int)($row['master_kelas_id'] ?? 0);
    if ($assignment_color_last_class !== $row_class_id || $assignment_color_count >= 4) {
        $assignment_color_index = ($assignment_color_index + 1) % 4;
        $assignment_color_last_class = $row_class_id;
        $assignment_color_count = 0;
    }
    $assignment_color_count++;
    $assignment_color_class = 'assignment-group-' . $assignment_color_index;

    $st = $row['assignment_status'] ?? 'queued'; 
    $is_active = ($penugasan_aktif && (int)$row['id'] === (int)$penugasan_aktif['id']);
    $is_selected = ((int)$row['id'] === $peserta_id_terpilih);
    $row_gate = $game_gate_map[(int)$row['id']] ?? ['ready'=>true,'reason'=>''];
    $row_locked = empty($row_gate['ready']) && $st !== 'done';

    $metaRowV17 = $input_display_meta[(int)($row['id'] ?? 0)] ?? [];
    $game_label = trim((string)($metaRowV17['game_label'] ?? ''));
    if ($game_label === '') $game_label = ipV17FallbackGameLabel($row);
?>
<tr id="assignment-row-<?= (int)$row['id'] ?>"
    data-mk-day-v5034="<?= (int)($row['hari'] ?? 0) ?>"
    data-mk-pending-v5034="<?= in_array(strtolower(trim((string)$st)), ['done','skipped'], true) ? '0' : '1' ?>"
    data-assignment-selected="<?= $is_selected ? '1' : '0' ?>"
    data-assignment-active="<?= $is_active ? '1' : '0' ?>"
    data-assignment-class="<?= $row_class_id ?>"
    data-assignment-block-color="<?= $assignment_color_index ?>"
    <?= $is_selected ? 'aria-current="true"' : '' ?>
    class="assignment-group-row <?= $assignment_color_class ?><?= $is_selected ? ' assignment-selected' : '' ?><?= $is_active ? ' assignment-active' : '' ?>">
    <td class="px-1.5 py-2 font-black text-center text-white whitespace-nowrap text-[10px]">#<?= (int)$row['urutan'] ?></td>
    <td class="px-1 py-2 text-center overflow-hidden">
        <span class="inline-flex max-w-full items-center justify-center px-1.5 py-1 rounded-md bg-amber-950/60 border border-amber-800 text-amber-300 text-[8px] font-black uppercase tracking-normal whitespace-nowrap leading-none overflow-hidden text-ellipsis">
            <?= htmlspecialchars($game_label) ?>
        </span>
    </td>
    <td class="px-1.5 py-2 font-bold text-slate-300 whitespace-nowrap text-[10px] overflow-hidden">
        <div class="truncate" title="<?= htmlspecialchars((string)$row['nama_kategori'], ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars($row['nama_kategori']) ?>
        </div>
    </td>
    <td class="px-1.5 py-2 text-slate-200 whitespace-nowrap text-[10px] overflow-hidden">
        <?php
            $km = trim((string)($metaRowV17['kontingen_merah'] ?? ($row['kontingen_merah'] ?? '')));
            $kp = trim((string)($metaRowV17['kontingen_putih'] ?? ($row['kontingen_putih'] ?? '')));
            $namaM = trim((string)($metaRowV17['nama_merah'] ?? ($row['atlet_merah'] ?? '-')));
            $namaP = trim((string)($metaRowV17['nama_putih'] ?? ($row['atlet_putih'] ?? '-')));
            $showKm = ($km !== '' && $km !== '-' && !deCrossIsPlaceholder($namaM) && !deCrossIsBye($namaM));
            $showKp = ($kp !== '' && $kp !== '-' && !deCrossIsPlaceholder($namaP) && !deCrossIsBye($namaP));
        ?>
        <?php if (!empty($metaRowV17['drawing_issue'])): ?>
            <div class="text-amber-300 font-bold whitespace-normal" title="<?= htmlspecialchars($metaRowV17['drawing_issue'], ENT_QUOTES, 'UTF-8') ?>">⚠ Drawing: <?= htmlspecialchars($metaRowV17['drawing_expected'] ?? 'belum terverifikasi', ENT_QUOTES, 'UTF-8') ?> · <a class="underline" href="<?= ip5044Slot($row) ? 'sinkron_final_embu.php?kelas_id='.(int)$row['master_kelas_id'] : 'input_penilaian.php?sync_drawing=1&amp;court_id='.(int)$court_id_terpilih.'&amp;kelas_id='.(int)$row['master_kelas_id'].'&amp;peserta_id='.(int)$row['id'] ?>" target="_blank">Sinkron slot</a></div>
        <?php endif; ?>
        <div class="truncate w-full"
             title="<?= htmlspecialchars(trim($namaM . ($namaP !== '' && $namaP !== '-' ? ' vs ' . $namaP : '')), ENT_QUOTES, 'UTF-8') ?>">
        <span class="text-red-400 font-bold">
            <?= htmlspecialchars($namaM) ?><?= $showKm ? ' <span class="text-red-300/80">('.htmlspecialchars($km).')</span>' : '' ?>
        </span>
        <?php if ($namaP !== '' && $namaP !== '-'): ?>
            <span class="text-slate-500 font-bold mx-1">vs</span>
            <span class="text-slate-300 font-bold">
                <?= htmlspecialchars($namaP) ?><?= $showKp ? ' <span class="text-slate-400">('.htmlspecialchars($kp).')</span>' : '' ?>
            </span>
        <?php endif; ?>
        </div>
    </td>
    <td class="px-1 py-2 text-center whitespace-nowrap overflow-hidden">
        <span class="inline-block max-w-full px-1.5 py-0.5 rounded text-[8px] font-black uppercase whitespace-nowrap overflow-hidden text-ellipsis <?= $st==='done'?'bg-emerald-950 text-emerald-400':($row_locked?'bg-amber-950 text-amber-300 border border-amber-700':($is_active?'bg-blue-600 text-white animate-pulse':'bg-slate-800 text-slate-400')) ?>"><?= $st==='done'?'Selesai':($row_locked?'Terkunci':($is_active?'Main':'Siap')) ?></span>
    </td>
    <td class="px-1 py-2 text-center whitespace-nowrap overflow-hidden">
        <?php if ($row_locked): ?>
            <button type="button" onclick='showGameLocked(<?= json_encode((string)($row_gate["reason"] ?? "Partai ini belum dapat dimainkan."), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>)' class="inline-block max-w-full px-1.5 py-1 rounded bg-amber-950/70 hover:bg-amber-900 text-amber-300 border border-amber-800 text-[8px] font-bold cursor-pointer whitespace-nowrap overflow-hidden text-ellipsis">🔒 Terkunci</button>
        <?php else: ?>
            <a href="input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $row['master_kelas_id'] ?>&peserta_id=<?= $row['id'] ?>" class="inline-block max-w-full px-1.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 text-[8px] font-bold whitespace-nowrap overflow-hidden text-ellipsis"><?= $st==='done' ? 'Lihat' : 'Pilih' ?></a>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
<tr id="mk-day-empty-v5034" hidden><td colspan="6" class="px-3 py-4 text-center text-xs text-slate-400">Tidak ada partai pada hari ini di Court tersebut.</td></tr>
</tbody>
            </table>
        </div>
        <script>
        // V50.34: hanya sembunyikan/tampilkan baris. Queue operasional tidak disentuh.
        (function mkAssignmentDayFilterV5034(){
            const box = document.getElementById('assignment-scroll');
            const select = document.getElementById('mk-day-filter-v5034');
            const total = document.getElementById('mk-day-total-v5034');
            const pending = document.getElementById('mk-day-remaining-v5034');
            const empty = document.getElementById('mk-day-empty-v5034');
            const note = document.getElementById('mk-day-note-v5034');
            if (!box || !select || !total || !pending || !empty || !note || select.disabled) return;
            const rows = Array.from(box.querySelectorAll('tbody tr[data-mk-day-v5034]'));
            const dayOf = row => row ? row.getAttribute('data-mk-day-v5034') : '';
            const main = () => rows.find(row => row.getAttribute('data-assignment-active') === '1');
            const selected = () => rows.find(row => row.getAttribute('data-assignment-selected') === '1');
            const allowed = value => Array.from(select.options).some(option => option.value === value);

            function applyDay() {
                const day = select.value;
                let visible = 0, remaining = 0;
                rows.forEach(row => {
                    row.hidden = day !== 'all' && dayOf(row) !== day;
                    if (!row.hidden) {
                        visible++;
                        if (row.getAttribute('data-mk-pending-v5034') === '1') remaining++;
                    }
                });
                total.textContent = String(visible);
                pending.textContent = String(remaining);
                empty.hidden = visible !== 0;
                const otherDays = [];
                if (main() && main().hidden) otherDays.push('MAIN: Hari ' + dayOf(main()));
                if (selected() && selected().hidden) otherDays.push('Form penilaian: Hari ' + dayOf(selected()));
                note.textContent = otherDays.length
                    ? otherDays.join(' | ') + ' — filter hanya mengubah daftar, bukan partai aktif.'
                    : 'Filter daftar saja; tombol utama tetap mengikuti partai aktif.';
            }
            // Saat membuka partai melalui link existing, ikuti hari partai yang dipilih.
            // Bila hari di luar konfigurasi, gunakan Semua Hari agar tidak menyembunyikan data.
            const initialRow = selected() || main();
            const initialDay = initialRow ? dayOf(initialRow) : '1';
            select.value = allowed(initialDay) ? initialDay : 'all';
            applyDay();
            select.addEventListener('change', function(){
                applyDay();
                box.scrollTop = 0;
                const target = [main(), selected()].find(row => row && !row.hidden);
                if (target) {
                    const header = box.querySelector('thead');
                    const delta = target.getBoundingClientRect().top - box.getBoundingClientRect().top - (header ? header.getBoundingClientRect().height : 0);
                    box.scrollTop = Math.max(0, box.scrollTop + delta);
                }
            });
        })();
        </script>
    </section>

    <main class="max-w-[1700px] mx-auto w-full flex-1">
        <?php if ($is_randori): ?>
        <div id="randori-cockpit" class="glass-panel border border-border_dark rounded-2xl p-5 shadow-2xl">
            <div class="randori-headbar flex flex-wrap justify-between items-center mb-4 pb-4 border-b border-border_dark/60 gap-3">
                <div class="min-w-0">
                    <h3 class="text-sm font-black text-white uppercase tracking-wider">KONTROL RANDORI (COURT <?= htmlspecialchars($court_code) ?>)</h3>
                    <div class="flex flex-wrap items-center gap-2 mt-1">
                        <p class="text-xs font-bold text-blue-400 truncate max-w-[560px]"><?= htmlspecialchars($kategori_aktif['nama'] ?? $item_aktif['nama_kategori'] ?? '') ?></p>
                        <?php if ($active_game_label !== ''): ?>
                            <span class="inline-flex items-center gap-1 rounded-lg border border-amber-500/50 bg-amber-500/10 px-2.5 py-1 text-[10px] font-black text-amber-300 uppercase tracking-widest shadow-sm">
                                <span class="text-amber-500">GAME</span><span class="text-slate-500">/</span><span><?= htmlspecialchars($active_game_label) ?></span>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2">
                    <div class="randori-live-box" title="Tampilkan skor Randori secara realtime ke Layar TV">
                        <div class="leading-tight">
                            <div class="text-[9px] font-black text-blue-300 uppercase tracking-widest">LIVE SCORE TV</div>
                            <div class="text-[9px] font-semibold text-slate-500">Layar eksternal</div>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="toggleLiveTv" class="sr-only peer" onchange="toggleLiveTvState(this)">
                            <div class="w-11 h-6 bg-slate-700 rounded-full peer peer-checked:after:translate-x-full peer peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600"></div>
                        </label>
                    </div>
                    <?php if (!$is_randori): ?>
                    <button type="button" onclick="openPanelWasitPanitera(false)" class="bg-indigo-600 hover:bg-indigo-500 text-white font-black text-[11px] py-2.5 px-3.5 rounded-xl shadow uppercase tracking-wider cursor-pointer" title="Lihat Panel Wasit aktif Court ini">
                        👨‍⚖️ PANEL WASIT
                    </button>
                    <?php endif; ?>
                    <button type="button" onclick="panggilKeMatras()" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-[11px] py-2.5 px-3.5 rounded-xl shadow uppercase tracking-wider cursor-pointer">📢 PANGGIL KE MATRAS</button>
                </div>
            </div>

            <?php if (!empty($pemenang_randori_tersimpan)): ?>
                <div class="bg-gradient-to-r from-purple-950/80 via-slate-900 to-purple-950/80 border-2 border-purple-500 rounded-2xl p-4 mb-4 text-center shadow-2xl animate-fade-in">
                    <!-- ⭐ NINJA SYNC: Tereksekusi otomatis saat pengumuman ini muncul di layar ⭐ -->
        <?php 
            // Mencari variabel ID Kelas yang aktif. Menyesuaikan dengan variabel di sistem Anda.
            $sync_kelas_id = $rdData['master_kelas_id'] ?? ($kelas_id ?? 0); 
        ?>
        <?php if($sync_kelas_id > 0): ?>
            <iframe src="drawing_bagan.php?kelas_id=<?= $sync_kelas_id ?>" style="width:0; height:0; border:none; visibility:hidden; position:absolute;"></iframe>
        <?php endif; ?>
        <!-- ⭐ AKHIR NINJA SYNC ⭐ -->
                    <div class="text-[10px] font-black text-purple-300 uppercase tracking-widest mb-1">🎉 HASIL RANDORI TERSIMPAN & SIAP DITAYANGKAN</div>
                    <div class="text-xl font-black text-white uppercase tracking-wide mb-2">
                        PEMENANG: <span class="text-amber-400"><?= strtoupper($pemenang_randori_tersimpan) ?></span>
                        <span class="text-xs font-normal text-slate-300 ml-2">Skor <?= (int)$skor_randori_merah ?> - <?= (int)$skor_randori_putih ?></span>
                    </div>
                    <div class="flex flex-wrap justify-center gap-2">
                        <button type="button" onclick="publishPemenangKeTV('<?= $court_id_terpilih ?>', '<?= $peserta_id_terpilih ?>', '<?= $pemenang_randori_tersimpan ?>', 1)" class="bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-[10px] py-2.5 px-5 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">📢 PUBLISH PEMENANG KE LAYAR TV</button>
                        <button type="button" onclick="goToNextMatch()" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-[10px] py-2.5 px-5 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">⏭️ LANJUT PARTAI BERIKUTNYA</button>
                    </div>
                </div>
            <?php endif; ?>

            <form id="form-penilaian-randori" onsubmit="simpanRandoriScore(event)">
                <input type="hidden" name="action" value="save_randori_score">
                <input type="hidden" name="court_id" value="<?= (int)$court_id_terpilih ?>">
                <input type="hidden" name="kelas_id" value="<?= (int)$kelas_id_terpilih ?>">
                <input type="hidden" name="peserta_id" value="<?= (int)$peserta_id_terpilih ?>">
                <input type="hidden" name="skor_merah" id="input_skor_merah" value="<?= (int)$skor_randori_merah ?>">
                <input type="hidden" name="skor_putih" id="input_skor_putih" value="<?= (int)$skor_randori_putih ?>">

                <div class="randori-match-grid">
                    <!-- PITA MERAH -->
                    <div class="randori-side-card bg-[#0b101b] border border-red-900/60 rounded-2xl flex flex-col items-center shadow-lg">
                        <div class="w-full flex items-center justify-between gap-3 mb-2">
                            <div class="bg-red-600 text-white font-black text-[10px] px-4 py-1.5 rounded-full uppercase tracking-wider">PITA MERAH</div>
                        </div>

                        <div class="randori-athlete-score-row">
                            <div class="randori-athlete-info">
                                <div class="flex shrink-0 justify-center items-center gap-1.5">
                                    <img src="<?= htmlspecialchars(!empty($foto_merah_1) ? $foto_merah_1 : $default_avatar) ?>" class="randori-athlete-photo object-cover rounded-xl border-2 border-red-500 shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                    <?php if (!empty($foto_merah_2) && $is_beregu): ?>
                                        <img src="<?= htmlspecialchars($foto_merah_2) ?>" class="randori-athlete-photo object-cover rounded-xl border-2 border-red-500 shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="text-[11px] font-black text-white uppercase leading-tight truncate" title="<?= htmlspecialchars($parsed_merah['nama']) ?>"><?= htmlspecialchars($parsed_merah['nama']) ?></div>
                                    <div class="text-[10px] font-bold text-red-300/80 uppercase truncate" title="<?= htmlspecialchars($parsed_merah['kontingen']) ?>"><?= htmlspecialchars($parsed_merah['kontingen']) ?></div>
                                </div>
                            </div>
                            <div class="randori-score-zone">
                                <div class="randori-score-label">SKOR</div>
                                <div id="display_skor_merah" class="randori-score-number font-black text-red-500 font-mono"><?= (int)$skor_randori_merah ?></div>
                            </div>
                        </div>

                        <!-- V50.36: ringkasan informatif, bukan input skor -->
                        <div class="w-full mt-1 px-3 py-2 rounded-xl bg-slate-900/60 border border-slate-700 text-left" id="randori-rincian-merah-v5036" data-athlete="<?= htmlspecialchars((string)$parsed_merah['nama'], ENT_QUOTES, 'UTF-8') ?>" data-kontingen="<?= htmlspecialchars((string)$parsed_merah['kontingen'], ENT_QUOTES, 'UTF-8') ?>">
                            <div class="text-[9px] font-black tracking-wider uppercase text-slate-400">Rincian perolehan poin</div>
                            <div id="randori-rincian-text-merah-v5036" class="mt-1 text-[11px] font-bold text-slate-200 break-words">—</div>
                        </div>

                        <div class="randori-warning-box w-full rounded-xl border border-amber-500/30 bg-amber-500/5" id="warning-panel-merah">
                            <div class="grid grid-cols-[1fr_auto] gap-2 items-center">
                                <button type="button" id="btn-warning-merah" onclick="tambahPeringatanRandori('merah','MUNDUR')" class="randori-control-btn bg-amber-700 hover:bg-amber-600 text-white font-black text-[10px] rounded-xl uppercase tracking-wider">
                                    ⚠ PERINGATAN <span id="warning-count-merah-total" class="ml-1"></span>
                                </button>
                                <button type="button" id="btn-undo-warning-merah" onclick="batalkanPeringatanTerakhirRandori('merah')" class="randori-control-btn text-[9px] font-black px-3 rounded-xl border border-slate-600 bg-slate-800 hover:bg-slate-700 text-slate-300 disabled:opacity-30 disabled:cursor-not-allowed">↶ UNDO</button>
                            </div>
                            <div id="warning-summary-merah" class="randori-warning-summary text-[9px] font-bold text-amber-200 text-center"></div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 w-full mt-2">
                            <button type="button" onclick="tambahSkor('merah', 5, false, 'waza')" class="randori-control-btn bg-blue-600 hover:bg-blue-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">WAZA-ARI<br><span class="text-[10px]">+5</span></button>
                            <button type="button" onclick="tambahSkor('merah', 5, false, 'yusei')" class="randori-control-btn bg-purple-600 hover:bg-purple-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">YUSEI KACHI<br><span class="text-[10px]">+5</span></button>
                            <button type="button" onclick="tambahSkor('merah', 10, false, 'ippon')" class="randori-control-btn bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">IPPON<br><span class="text-[10px]">+10</span></button>
                        </div>
                        <div class="grid grid-cols-2 gap-2 w-full mt-2">
                            <button type="button" onclick="tambahSkor('merah', 5, true, 'batsu5')" class="randori-control-btn bg-amber-600 hover:bg-amber-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">BATSU LAWAN (+5)</button>
                            <button type="button" onclick="tambahSkor('merah', 10, true, 'batsu10')" class="randori-control-btn bg-orange-600 hover:bg-orange-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">BATSU LAWAN (+10)</button>
                        </div>
                        <div class="grid grid-cols-2 gap-2 w-full mt-2">
                            <button type="button" id="btn-undo-score-merah" onclick="undoSkorRandori('merah')" disabled class="randori-control-btn bg-slate-700 hover:bg-slate-600 text-white font-black text-[9px] rounded-xl border border-slate-600 uppercase tracking-wider disabled:opacity-30 disabled:cursor-not-allowed">↶ UNDO NILAI</button>
                            <button type="button" onclick="resetSkor('merah')" class="randori-control-btn bg-[#1a2332] hover:bg-slate-700 text-slate-300 font-bold text-[9px] rounded-xl border border-border_dark uppercase tracking-wider">RESET POIN MERAH</button>
                        </div>
                    </div>

                    <!-- TIMER TENGAH: ID & handler existing dipertahankan -->
                    <div class="randori-timer-column">
                        <div class="randori-timer-card">
                            <div>
                                <div class="text-[9px] font-extrabold text-red-400 uppercase tracking-widest mb-1">⏱️ TIMER</div>
                                <div id="timer-display" class="font-black text-red-500 tracking-wider font-mono"><?= $timer_m ?>:<?= $timer_s ?></div>
                                <div class="text-[9px] text-slate-500 font-bold mt-1 uppercase tracking-wider">Pertandingan</div>
                            </div>
                            <div class="randori-timer-actions">
                                <button type="button" id="btn-timer-start" onclick="toggleTimer()" class="bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[10px] px-3 py-2.5 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">▶ START</button>
                                <button type="button" id="btn-timer-reset" onclick="resetTimer()" class="bg-slate-700 hover:bg-slate-600 text-white font-black text-[10px] px-3 py-2.5 rounded-xl uppercase tracking-wider cursor-pointer shadow">↺ RESET</button>
                            </div>
                            <div class="hidden lg:block mt-3 pt-3 border-t border-border_dark text-[9px] leading-relaxed text-slate-500 font-semibold">
                                START saat partai dimulai.<br>PAUSE saat pertandingan berhenti sementara.
                            </div>
                        </div>
                    </div>

                    <!-- PITA PUTIH -->
                    <div class="randori-side-card bg-[#0b101b] border border-slate-700 rounded-2xl flex flex-col items-center shadow-lg">
                        <div class="w-full flex items-center justify-between gap-3 mb-2">
                            <div class="bg-white text-slate-950 font-black text-[10px] px-4 py-1.5 rounded-full uppercase tracking-wider">PITA PUTIH</div>
                        </div>

                        <div class="randori-athlete-score-row">
                            <div class="randori-athlete-info">
                                <div class="flex shrink-0 justify-center items-center gap-1.5">
                                    <img src="<?= htmlspecialchars(!empty($foto_putih_1) ? $foto_putih_1 : $default_avatar) ?>" class="randori-athlete-photo object-cover rounded-xl border-2 border-slate-300 shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                    <?php if (!empty($foto_putih_2) && $is_beregu): ?>
                                        <img src="<?= htmlspecialchars($foto_putih_2) ?>" class="randori-athlete-photo object-cover rounded-xl border-2 border-slate-300 shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="text-[11px] font-black text-white uppercase leading-tight truncate" title="<?= htmlspecialchars($parsed_putih['nama']) ?>"><?= htmlspecialchars($parsed_putih['nama']) ?></div>
                                    <div class="text-[10px] font-bold text-slate-400 uppercase truncate" title="<?= htmlspecialchars($parsed_putih['kontingen']) ?>"><?= htmlspecialchars($parsed_putih['kontingen']) ?></div>
                                </div>
                            </div>
                            <div class="randori-score-zone">
                                <div class="randori-score-label">SKOR</div>
                                <div id="display_skor_putih" class="randori-score-number font-black text-slate-100 font-mono"><?= (int)$skor_randori_putih ?></div>
                            </div>
                        </div>

                        <!-- V50.36: ringkasan informatif, bukan input skor -->
                        <div class="w-full mt-1 px-3 py-2 rounded-xl bg-slate-900/60 border border-slate-700 text-left" id="randori-rincian-putih-v5036" data-athlete="<?= htmlspecialchars((string)$parsed_putih['nama'], ENT_QUOTES, 'UTF-8') ?>" data-kontingen="<?= htmlspecialchars((string)$parsed_putih['kontingen'], ENT_QUOTES, 'UTF-8') ?>">
                            <div class="text-[9px] font-black tracking-wider uppercase text-slate-400">Rincian perolehan poin</div>
                            <div id="randori-rincian-text-putih-v5036" class="mt-1 text-[11px] font-bold text-slate-200 break-words">—</div>
                        </div>

                        <div class="randori-warning-box w-full rounded-xl border border-amber-500/30 bg-amber-500/5" id="warning-panel-putih">
                            <div class="grid grid-cols-[1fr_auto] gap-2 items-center">
                                <button type="button" id="btn-warning-putih" onclick="tambahPeringatanRandori('putih','MUNDUR')" class="randori-control-btn bg-amber-700 hover:bg-amber-600 text-white font-black text-[10px] rounded-xl uppercase tracking-wider">
                                    ⚠ PERINGATAN <span id="warning-count-putih-total" class="ml-1"></span>
                                </button>
                                <button type="button" id="btn-undo-warning-putih" onclick="batalkanPeringatanTerakhirRandori('putih')" class="randori-control-btn text-[9px] font-black px-3 rounded-xl border border-slate-600 bg-slate-800 hover:bg-slate-700 text-slate-300 disabled:opacity-30 disabled:cursor-not-allowed">↶ UNDO</button>
                            </div>
                            <div id="warning-summary-putih" class="randori-warning-summary text-[9px] font-bold text-amber-200 text-center"></div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 w-full mt-2">
                            <button type="button" onclick="tambahSkor('putih', 5, false, 'waza')" class="randori-control-btn bg-blue-600 hover:bg-blue-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">WAZA-ARI<br><span class="text-[10px]">+5</span></button>
                            <button type="button" onclick="tambahSkor('putih', 5, false, 'yusei')" class="randori-control-btn bg-purple-600 hover:bg-purple-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">YUSEI KACHI<br><span class="text-[10px]">+5</span></button>
                            <button type="button" onclick="tambahSkor('putih', 10, false, 'ippon')" class="randori-control-btn bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">IPPON<br><span class="text-[10px]">+10</span></button>
                        </div>
                        <div class="grid grid-cols-2 gap-2 w-full mt-2">
                            <button type="button" onclick="tambahSkor('putih', 5, true, 'batsu5')" class="randori-control-btn bg-amber-600 hover:bg-amber-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">BATSU LAWAN (+5)</button>
                            <button type="button" onclick="tambahSkor('putih', 10, true, 'batsu10')" class="randori-control-btn bg-orange-600 hover:bg-orange-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">BATSU LAWAN (+10)</button>
                        </div>
                        <div class="grid grid-cols-2 gap-2 w-full mt-2">
                            <button type="button" id="btn-undo-score-putih" onclick="undoSkorRandori('putih')" disabled class="randori-control-btn bg-slate-700 hover:bg-slate-600 text-white font-black text-[9px] rounded-xl border border-slate-600 uppercase tracking-wider disabled:opacity-30 disabled:cursor-not-allowed">↶ UNDO NILAI</button>
                            <button type="button" onclick="resetSkor('putih')" class="randori-control-btn bg-[#1a2332] hover:bg-slate-700 text-slate-300 font-bold text-[9px] rounded-xl border border-border_dark uppercase tracking-wider">RESET POIN PUTIH</button>
                        </div>
                    </div>
                </div>

                <button id="btn-simpan-randori" type="submit" class="randori-save-btn w-full bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs py-3 rounded-xl shadow uppercase tracking-wider cursor-pointer">
                    SIMPAN HASIL PERTANDINGAN
                </button>
            </form>
        </div>

        <?php else: ?>
        <div id="embu-cockpit" class="grid grid-cols-1 xl:grid-cols-12 gap-4">
            <div class="xl:col-span-3 flex flex-col gap-3">
                <div id="panelIdentitasEmbu" class="embu-identity-card glass-panel border border-border_dark rounded-2xl shadow-2xl flex flex-col items-center text-center">
                    <div class="w-full mb-2">
                        <div class="w-full overflow-hidden whitespace-nowrap text-[10px] sm:text-[11px] font-black text-blue-400 uppercase tracking-[0.08em] text-left leading-tight"
                             title="<?= htmlspecialchars(strtoupper($kategori_aktif['nama'] ?? 'EMBU')) ?>">
                            <?= htmlspecialchars(strtoupper($kategori_aktif['nama'] ?? 'EMBU')) ?>
                        </div>

                        <div class="mt-2 flex items-center justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <?php if ($active_game_label !== ''): ?>
                                    <div class="inline-flex items-center gap-1 rounded-lg border border-amber-500/50 bg-amber-500/10 px-2.5 py-1 text-[10px] font-black text-amber-300 uppercase tracking-widest shadow-sm">
                                        <span class="text-amber-500">GAME</span><span class="text-slate-500">/</span><span><?= htmlspecialchars($active_game_label) ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="inline-flex shrink-0 items-center gap-2 rounded-lg border border-blue-500/30 bg-blue-500/10 px-2.5 py-1.5 shadow-sm" title="Tampilkan ke Layar Eksternal TV">
                                <span class="text-[9px] font-black text-blue-300 uppercase tracking-wider">LIVE TV</span>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" id="toggleLiveTv" class="sr-only peer" onchange="toggleLiveTvState(this)">
                                    <div class="w-9 h-5 bg-slate-700 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-600"></div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div id="mediaIdentitasAtlet" class="embu-media relative w-full rounded-2xl border border-border_dark bg-[#090e18] overflow-hidden flex items-center justify-center">
                        <?php if (!empty($active_logo)): ?>
                            <img src="<?= htmlspecialchars($active_logo) ?>" class="absolute left-3 top-3 w-14 h-14 object-contain rounded-xl border border-slate-700 bg-slate-950/90 p-1.5 shadow-lg z-10" alt="Logo Kontingen">
                        <?php endif; ?>
                        <div class="flex justify-center items-center gap-3 flex-wrap">
                            <div class="flex flex-col items-center">
                                <img src="<?= htmlspecialchars(!empty($active_foto_1) ? $active_foto_1 : $default_avatar) ?>" class="embu-athlete-photo object-cover object-top rounded-xl border-2 <?= $corner_aktif === 'putih' ? 'border-slate-300' : 'border-red-500' ?> shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                <span class="text-[9px] text-slate-400 font-bold mt-1">ATLET 1</span>
                            </div>
                            <?php if ($is_berpasangan): ?>
                            <div class="flex flex-col items-center">
                                <img src="<?= htmlspecialchars(!empty($active_foto_2) ? $active_foto_2 : $default_avatar) ?>" class="embu-athlete-photo object-cover object-top rounded-xl border-2 <?= $corner_aktif === 'putih' ? 'border-slate-300' : 'border-red-500' ?> shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                <span class="text-[9px] text-slate-400 font-bold mt-1">ATLET 2</span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="text-base font-black uppercase text-center w-full mt-1">
                        <div class="<?= $corner_aktif === 'putih' ? 'text-slate-300' : 'text-red-400' ?> text-[10px] font-extrabold mb-1">
                            <?= $is_two_corner_embu ? ('PITA ' . strtoupper($corner_aktif)) : 'PESERTA' ?>
                        </div>
                        <div class="text-white text-lg"><?= htmlspecialchars($active_nama) ?></div>
                        <div class="text-sm font-bold text-slate-300 mt-1 uppercase"><?= htmlspecialchars($active_kontingen ?: '-') ?></div>
                    </div>

                    <button type="button" onclick="panggilKeMatras()" class="embu-primary-action w-full bg-blue-600 hover:bg-blue-500 text-white font-black text-[11px] px-4 rounded-xl shadow uppercase tracking-wider cursor-pointer mt-3">
                        📢 PANGGIL <?= $is_two_corner_embu ? strtoupper($corner_aktif) : 'PESERTA' ?> KE MATRAS
                    </button>

                    <button type="button" onclick="openModalPresensi()" class="embu-primary-action w-full bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[11px] px-4 rounded-xl shadow uppercase tracking-wider cursor-pointer mt-2 flex items-center justify-center gap-2">
                        <span>✅</span> PRESENSI
                        <span class="bg-emerald-800/70 border border-emerald-400/30 px-2 py-0.5 rounded-full text-[10px]"><?= count($presensi_atlet) ?> ATLET</span>
                    </button>
                </div>
                
                <?php if (!$is_randori): ?>
                <?php if ($is_two_corner_embu): ?>
                <div class="embu-waza-actions grid grid-cols-2 gap-2">
                    <button type="button" onclick="openModalWaza('merah')" class="w-full bg-red-600 hover:bg-red-500 text-white font-bold py-2.5 px-3 rounded-xl text-xs uppercase tracking-wider flex items-center justify-center gap-1.5 shadow-lg cursor-pointer relative z-50"><span>📋</span> Waza Merah</button>
                    <button type="button" onclick="openModalWaza('putih')" class="w-full bg-slate-700 hover:bg-slate-600 text-white font-bold py-2.5 px-3 rounded-xl text-xs uppercase tracking-wider flex items-center justify-center gap-1.5 shadow-lg cursor-pointer relative z-50"><span>📋</span> Waza Putih</button>
                </div>
                <?php else: ?>
                <div class="embu-waza-actions grid grid-cols-1 gap-2">
                    <button type="button" onclick="openModalWaza('merah')" class="w-full bg-indigo-600 hover:bg-indigo-500 text-white font-bold py-2.5 px-3 rounded-xl text-xs uppercase tracking-wider flex items-center justify-center gap-1.5 shadow-lg cursor-pointer relative z-50"><span>📋</span> Waza</button>
                </div>
                <?php endif; ?>
                <?php endif; ?>

            </div>

            <div class="embu-score-panel xl:col-span-9 glass-panel border border-border_dark rounded-2xl shadow-2xl flex flex-col justify-between">
                <div>
                    <div class="embu-timer-strip bg-[#090e18] border border-border_dark rounded-2xl shadow-inner">
                        <div class="embu-timer-box bg-[#131d2c] border-2 border-red-900/60 rounded-xl text-center shadow-lg">
                                <div class="text-[9px] font-extrabold text-red-400 uppercase tracking-widest mb-0.5">⏱️ TIMER TAMPIL EMBU</div>
                                <div id="timer-display" class="text-4xl font-black text-red-500 tracking-wider font-mono"><?= $timer_m ?>:<?= $timer_s ?></div>
                        </div>
                        <div class="embu-timer-actions">
                            <button type="button" id="btn-timer-start" onclick="toggleTimer()" class="embu-timer-action bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[10px] rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">▶ START</button>
                            <button type="button" id="btn-timer-reset" onclick="resetTimer()" class="embu-timer-action bg-slate-700 hover:bg-slate-600 text-white font-black text-[10px] rounded-xl uppercase tracking-wider cursor-pointer shadow">↺ RESET</button>
                        </div>
                        <div class="embu-time-note text-slate-400 font-semibold">
                            Standar waktu: <?= $batas_bawah_embu_detik ?>s - <?= $batas_atas_embu_detik ?>s. Denda waktu: <?= $nominal_denda_waktu_embu ?> poin jika kurang/lebih.
                        </div>
                    </div>

                    <?php if ($is_head_to_head): ?>
                        <div class="embu-corner-tabs grid grid-cols-2">
                            <a href="input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $kelas_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?>&corner=merah" class="embu-corner-tab px-4 rounded-xl text-[11px] font-black uppercase text-center border <?= $corner_aktif === 'merah' ? 'bg-red-600 border-red-500 text-white' : 'bg-[#090e18] border-border_dark text-red-400' ?>">
                                🔴 1. PITA MERAH
                            </a>
                            <a href="input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $kelas_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?>&corner=putih" class="embu-corner-tab px-4 rounded-xl text-[11px] font-black uppercase text-center border <?= $corner_aktif === 'putih' ? 'bg-slate-200 border-white text-slate-900' : 'bg-[#090e18] border-border_dark text-slate-300' ?>">
                                ⚪ 2. PITA PUTIH
                            </a>
                        </div>
                    <?php endif; ?>

                    <div id="hasil-nilai-embu-live"
                         class="<?= $is_sudah_disahkan ? '' : 'hidden ' ?>embu-result-box bg-gradient-to-r from-emerald-950/80 via-slate-900 to-emerald-950/80 border-2 border-emerald-500 rounded-2xl text-center shadow-2xl animate-fade-in p-4">
                        <div class="text-[10px] font-black text-emerald-300 uppercase tracking-widest mb-1">✅ NILAI EMBU RESMI</div>
                        <div class="text-3xl font-black text-white tracking-wide">
                            <span id="hasil-nilai-embu-total"><?= number_format((float)($total_tersimpan ?? 0), 2) ?></span>
                        </div>
                        <div class="mt-1 text-[10px] font-bold text-slate-400 uppercase">
                            Nilai telah disahkan dan ditampilkan ke Layar TV
                        </div>
                        <div class="mt-3 flex flex-wrap justify-center gap-2">
                            <?php if (!empty($embu_publish_ctx_v49['eligible'])): ?>
                            <button type="button"
                                    id="btn-publish-embu-ranking-v49"
                                    onclick="publishEmbuRankingV49()"
                                    class="<?= $is_sudah_disahkan ? '' : 'hidden ' ?>bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs py-3 px-6 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">
                                <?= htmlspecialchars((string)($embu_publish_ctx_v49['stage']['button'] ?? '📊 PUBLISH PERINGKAT')) ?>
                            </button>
                            <?php endif; ?>
                            <?php if (!$is_head_to_head && !$is_two_corner_embu && ($is_admin_login || $is_panitera_login)): ?>
                            <form method="post" action="input_penilaian.php" onsubmit="return confirm('Nilai sudah sah. Tandai partai ini selesai dan lanjut?');" class="m-0">
                                <input type="hidden" name="action" value="finish_approved_embu_v5043">
                                <input type="hidden" name="csrf" value="<?= htmlspecialchars((string)($_SESSION['mk5043_finish_csrf'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="court_id" value="<?= (int)$court_id_terpilih ?>">
                                <input type="hidden" name="rundown_id" value="<?= (int)$peserta_id_terpilih ?>">
                                <input type="hidden" name="kelas_id" value="<?= (int)$kelas_id_terpilih ?>">
                                <button type="submit" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-xs py-3 px-6 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">✅ SELESAI PARTAI & LANJUT</button>
                            </form>
                            <?php else: ?>
                            <button type="button"
                                    onclick="finishAssignment(<?= (int)$peserta_id_terpilih ?>)"
                                    class="bg-blue-600 hover:bg-blue-500 text-white font-black text-xs py-3 px-6 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">
                                ✅ SELESAI PARTAI & LANJUT
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($is_sudah_disahkan): ?>
                        <div class="embu-approved-box bg-emerald-900/60 border border-emerald-500/50 rounded-xl flex items-center justify-center text-emerald-400 text-[10px] font-black uppercase tracking-wider">
                            ✅ NILAI SUDUT INI TELAH DISAHKAN · PARTAI TETAP AKTIF SAMPAI TOMBOL SELESAI/LANJUT DITEKAN
                        </div>
                    <?php endif; ?>

                    <form id="form-penilaian-embu" onsubmit="simpanNilaiEmbu(event)">
                        <input type="hidden" name="action" value="save_embu_score">
                        <input type="hidden" name="court_id" value="<?= (int)$court_id_terpilih ?>">
                        <input type="hidden" name="kelas_id" value="<?= (int)$kelas_id_terpilih ?>">
                        <input type="hidden" name="peserta_id" value="<?= (int)$peserta_id_terpilih ?>">
                        <input type="hidden" name="sudut" id="form_sudut_input" value="<?= htmlspecialchars($corner_aktif) ?>">
                        <input type="hidden" name="kt_version" value="2">
                        <input type="hidden" name="denda_manual" id="denda_manual" value="<?= htmlspecialchars((string)$denda_manual_tersimpan) ?>">
                        <input type="hidden" name="denda_waktu" id="denda_waktu" value="<?= htmlspecialchars((string)$denda_waktu_tersimpan) ?>">
                        <input type="hidden" name="waktu_terpakai_detik" id="waktu_terpakai_detik" value="<?= $waktu_terpakai_tersimpan === null ? '' : (int)$waktu_terpakai_tersimpan ?>">

                        <div class="embu-judges-grid grid grid-cols-1 <?= $jumlah_wasit_aktif===3 ? 'sm:grid-cols-3' : 'sm:grid-cols-5' ?>" data-judge-count="<?= (int)$jumlah_wasit_aktif ?>" style="--judge-count: <?= (int)$jumlah_wasit_aktif ?>;">
                            <?php for($j=1;$j<=$jumlah_wasit_aktif;$j++): 
                                $sv = $nilai_juri_tersimpan[$j] ?? ['nilai_komposisi' => '', 'nilai_teknik' => ''];
                            ?>
                                <div id="card-juri-<?= $j ?>" class="embu-judge-card card-juri-box bg-[#090e18] border border-border_dark flex flex-col items-center transition-colors duration-500">
                                    <div class="text-xs font-black text-blue-400 uppercase">JURI <?= $j ?></div>
                                    <?php
                                        $namaJuriCardV40 = trim((string)($nama_juri_aktif_v40[$j] ?? ''));
                                        $namaJuriAdaV40 = $namaJuriCardV40 !== '';
                                    ?>
                                    <div id="nama-juri-<?= $j ?>"
                                         class="nama-juri-kartu mb-2 mt-0.5 min-h-[16px] max-w-full truncate px-1 text-[9px] font-black uppercase tracking-wide <?= $namaJuriAdaV40 ? 'text-white' : 'text-amber-400' ?>"
                                         title="<?= htmlspecialchars($namaJuriAdaV40 ? $namaJuriCardV40 : 'Belum ada penugasan aktif dari Koordinator Wasit') ?>">
                                        <?= htmlspecialchars($namaJuriAdaV40 ? $namaJuriCardV40 : 'BELUM DITUGASKAN') ?>
                                    </div>
                                    <div class="w-full text-center">
                                        <div class="text-[9px] font-black text-slate-500 uppercase tracking-wider">K · Total 10 Komponen</div>
                                        <input name="komposisi[]" type="number" step="0.01" value="<?= htmlspecialchars($sv['nilai_komposisi']) ?>" placeholder="K" oninput="onManualInput()" class="embu-k-input nilai-komposisi w-full bg-transparent text-center font-bold text-white outline-none border-b border-border_dark/50 transition-colors" />
                                    </div>
                                    <div class="w-full text-center mt-2">
                                        <div class="text-[9px] font-black text-slate-500 uppercase tracking-wider">T · Teknik / 6 Waza</div>
                                        <input name="teknik[]" type="number" step="0.01" value="<?= htmlspecialchars($sv['nilai_teknik']) ?>" placeholder="T" oninput="onManualInput()" class="embu-t-input nilai-teknik w-full bg-transparent text-center font-bold text-slate-300 outline-none pt-1 transition-colors" />
                                    </div>
                                    <div id="subtotal-juri-<?= $j ?>" class="embu-subtotal subtotal-juri text-[9px] font-black text-emerald-400 uppercase tracking-wider">MENUNGGU</div>

                                    <?php if (!$is_sudah_disahkan && ($is_admin_login || $is_panitera_login)): ?>
                                    <?php
                                        $hasSavedJudgeV40 = (
                                            trim((string)($sv['nilai_komposisi'] ?? '')) !== ''
                                            && trim((string)($sv['nilai_teknik'] ?? '')) !== ''
                                        );
                                    ?>
                                    <button id="btn-bongkar-juri-<?= $j ?>"
                                            type="submit"
                                            form="bongkar-direct-juri-<?= $j ?>"
                                            <?= $hasSavedJudgeV40 ? '' : 'disabled' ?>
                                            onclick="return confirm('Bongkar nilai JURI <?= (int)$j ?>? Nilai Juri ini akan dihapus dan perangkat Juri dapat menilai ulang.');"
                                            class="mt-2 w-full rounded-lg border px-2 py-1.5 text-[9px] font-black uppercase tracking-wide transition
                                                   <?= $hasSavedJudgeV40
                                                       ? 'border-amber-700/60 bg-amber-950/35 text-amber-300 hover:bg-amber-600 hover:text-white'
                                                       : 'cursor-not-allowed border-slate-800 bg-slate-950/40 text-slate-600' ?>">
                                        <?= $hasSavedJudgeV40 ? '↻ BONGKAR NILAI' : 'BELUM ADA NILAI' ?>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            <?php endfor; ?>
                        </div>

                        <div class="embu-summary-bar grid grid-cols-1 md:grid-cols-12 items-center bg-[#090e18] border border-border_dark rounded-2xl">
                            <div class="md:col-span-4">
                                <label class="block text-[9px] font-black text-red-400 uppercase">DENDA (-)</label>
                                <input name="denda" id="denda" type="number" step="0.01" min="0" value="<?= htmlspecialchars($denda_tersimpan) ?>" oninput="onDendaTotalInput()" class="embu-denda-input w-full bg-transparent font-black text-red-400 outline-none">
                                <div id="denda-breakdown" class="mt-1 text-[9px] text-slate-500"></div>
                            </div>
                            <div class="md:col-span-4">
                                <div class="text-[9px] font-black text-slate-400 uppercase">TOTAL NILAI</div>
                                <div id="total-preview" class="embu-total-preview font-black text-white">0.00</div>
                            </div>
                            <div class="md:col-span-4 flex justify-end">
                                <button id="btn-simpan-nilai" type="submit" disabled class="embu-sahkan w-full bg-[#1e293b] text-slate-500 font-black text-[11px] px-6 rounded-xl uppercase cursor-not-allowed">
                                    SAHKAN NILAI<?= $is_two_corner_embu ? ' ' . strtoupper($corner_aktif) : '' ?>
                                </button>
                            </div>

                            <div id="embu-warning-gate-banner" class="md:col-span-12 hidden rounded-xl border border-red-500/50 bg-red-950/35 px-4 py-3">
                                <div class="flex items-start gap-3">
                                    <div class="text-xl leading-none">⚠️</div>
                                    <div class="min-w-0">
                                        <div class="text-[10px] font-black uppercase tracking-[0.14em] text-red-300">
                                            SAHKAN NILAI DIKUNCI
                                        </div>
                                        <div id="embu-warning-gate-message" class="mt-1 text-[11px] font-bold leading-relaxed text-red-100">
                                            Ada peringatan Wasit yang belum diselesaikan. Tentukan keputusan POTONG NILAI atau TIDAK DENDA terlebih dahulu.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>

                    <?php if (!$is_sudah_disahkan && ($is_admin_login || $is_panitera_login)): ?>
                        <?php for($jfV48=1;$jfV48<=$jumlah_wasit_aktif;$jfV48++): ?>
                        <form id="bongkar-direct-juri-<?= $jfV48 ?>" method="post" action="input_penilaian.php" class="hidden">
                            <input type="hidden" name="action" value="unlock_embu_judge_score_page">
                            <input type="hidden" name="court_id" value="<?= (int)$court_id_terpilih ?>">
                            <input type="hidden" name="kelas_id" value="<?= (int)$kelas_id_terpilih ?>">
                            <input type="hidden" name="peserta_id" value="<?= (int)$peserta_id_terpilih ?>">
                            <input type="hidden" name="sudut" value="<?= htmlspecialchars($corner_aktif,ENT_QUOTES,'UTF-8') ?>">
                            <input type="hidden" name="posisi_juri" value="<?= (int)$jfV48 ?>">
                        </form>
                        <?php endfor; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </main>

    <!-- MODAL PANEL WASIT UNTUK PANITERA - READ ONLY -->
    <div id="modalPanelWasitPanitera" class="fixed inset-0 z-[10020] hidden items-center justify-center bg-black/85 backdrop-blur-sm">
        <div id="panelWasitPaniteraDialog" class="border border-indigo-500/30 bg-[#0d1522] shadow-2xl rounded-2xl">
            <div id="panelWasitPaniteraHeader" class="flex items-start justify-between gap-3 border-b border-slate-800 bg-[#0a111d] px-5 py-4">
                <div>
                    <div class="text-[10px] font-black uppercase tracking-[0.18em] text-indigo-300">Panel Wasit Aktif</div>
                    <h3 id="panelWasitPaniteraCourt" class="mt-1 text-lg font-black uppercase text-white">COURT - · MATRAS -</h3>
                    <div id="panelWasitPaniteraPartai" class="mt-1 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        Susunan yang berlaku untuk pertandingan aktif
                    </div>
                </div>
                <button type="button" onclick="closePanelWasitPanitera()" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-800 text-lg font-black text-slate-300 hover:bg-slate-700">×</button>
            </div>

            <div id="panelWasitPaniteraBody" class="p-5">
                <div id="panelWasitPaniteraLoading" class="rounded-xl border border-slate-800 bg-slate-950/50 px-4 py-6 text-center text-xs font-bold text-slate-400">
                    Memuat panel wasit aktif...
                </div>

                <div id="panelWasitPaniteraList" class="hidden space-y-2"></div>

                <div id="panelWasitPaniteraWarning" class="mt-3 hidden rounded-xl border border-amber-700/50 bg-amber-950/25 px-3 py-2.5 text-[10px] font-bold leading-relaxed text-amber-300">
                    ⚠ Panel belum lengkap. Panitera tetap dapat menutup jendela ini; penugasan Wasit hanya dapat diubah oleh Koordinator/Arbitrase.
                </div>

                <div id="panelWasitPaniteraGuide" class="mt-4 rounded-xl border border-slate-800 bg-slate-950/40 px-4 py-3">
                    <div class="text-[9px] font-black uppercase tracking-[0.16em] text-slate-500">Panduan Panitera</div>
                    <div id="panelWasitPaniteraGuideCopy" class="guide-copy mt-1 text-xs font-semibold leading-relaxed text-slate-300">
                        Bacakan nama Juri sesuai urutan di atas. Panel ini bersifat baca-saja dan selalu mengambil penugasan aktif, bukan penugasan pending untuk partai berikutnya.
                    </div>
                </div>

                <div id="panelWasitPaniteraActions" class="mt-4 grid grid-cols-2 gap-2">
                    <button type="button" onclick="closePanelWasitPanitera()" class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-3 text-xs font-black uppercase tracking-wider text-slate-300 hover:bg-slate-700">
                        Tutup
                    </button>
                    <button type="button" onclick="panelWasitSudahDibacakan()" class="rounded-xl bg-emerald-600 px-4 py-3 text-xs font-black uppercase tracking-wider text-white hover:bg-emerald-500">
                        ✓ Sudah Dibacakan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL VAR RECORDER -->
    <div id="varModal" class="fixed inset-0 bg-black/85 z-50 hidden flex items-center justify-center p-4 backdrop-blur-md">
        <div class="glass-panel border border-border_dark rounded-2xl max-w-xl w-full p-6 space-y-4 shadow-2xl">
            <div class="flex justify-between items-center border-b border-border_dark pb-3">
                <h3 class="text-sm font-black text-white uppercase tracking-wider flex items-center gap-2">📹 Video Assistant Referee (VAR)</h3>
                <button onclick="closeVarModal()" class="text-gray-400 hover:text-white font-bold text-lg cursor-pointer">✕</button>
            </div>

            <div class="relative bg-black rounded-xl overflow-hidden aspect-video border border-border_dark flex items-center justify-center">
                <video id="varLiveVideo" autoplay playsinline muted class="w-full h-full object-cover"></video>
                <video id="varVideoPlayback" controls class="w-full h-full object-cover hidden"></video>
                <div id="varStatusBadge" class="absolute top-3 left-3 bg-red-600 text-white text-[10px] font-black px-2.5 py-1 rounded-full uppercase tracking-wider hidden animate-pulse">🔴 REC</div>
            </div>

            <div class="bg-[#090e18] border border-border_dark rounded-xl p-3 space-y-2">
                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-wider">💾 PENGATURAN PENYIMPANAN REKAMAN</label>
                <select id="targetPenyimpanan" class="w-full bg-[#131d2c] text-white border border-border_dark rounded-xl px-3 py-2 text-xs font-bold outline-none cursor-pointer">
                    <option value="download">Unduh File Video Langsung ke Perangkat (Lokal)</option>
                </select>
            </div>

            <div class="flex flex-wrap gap-2 pt-2">
                <button type="button" id="btnMulaiRekam" onclick="mulaiRekamanVar()" class="flex-1 bg-red-600 hover:bg-red-500 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-pointer shadow">
                    🔴 Mulai Rekam
                </button>
                <button type="button" id="btnStopRekam" onclick="hentikanRekamanVar()" disabled class="flex-1 bg-slate-700 text-slate-400 font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-not-allowed shadow">
                    ⏹️ Berhenti & Proses
                </button>
            </div>

            <div class="flex justify-between items-center pt-2 border-t border-border_dark">
                <span id="varInfoStatus" class="text-xs font-bold text-slate-400">Status: Kamera Standby</span>
                <button type="button" id="btnSimpanFinal" onclick="simpanAtauUnduhRekaman()" disabled class="bg-gray-700 text-gray-400 text-xs font-bold px-4 py-2.5 rounded-xl cursor-not-allowed uppercase">Simpan / Unduh</button>
            </div>
        </div>
    </div>


    <!-- MODAL PRESENSI ATLET KELAS/KONTINGEN AKTIF -->
    <div id="modalPresensi" class="fixed inset-0 z-[9999] hidden items-center justify-center bg-black/80 backdrop-blur-sm p-4">
        <div class="w-full max-w-lg bg-[#111a2a] border border-emerald-500/30 rounded-2xl shadow-2xl overflow-hidden">
            <div class="flex items-start justify-between gap-4 px-5 py-4 border-b border-border_dark bg-[#0d1522]">
                <div>
                    <div class="text-[10px] font-black text-emerald-400 uppercase tracking-[0.18em] mb-1">Presensi Atlet</div>
                    <h3 class="text-base font-black text-white uppercase leading-snug"><?= htmlspecialchars($presensi_kategori ?: 'Kelas Pertandingan') ?></h3>
                    <div class="text-xs font-bold text-slate-400 uppercase mt-1"><?= htmlspecialchars($presensi_kontingen ?: '-') ?></div>
                </div>
                <button type="button" onclick="closeModalPresensi()" class="w-9 h-9 shrink-0 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-lg font-black">×</button>
            </div>

            <div class="p-5">
                <?php if ($is_beregu): ?>
                    <div id="presensiBereguCard" class="min-h-[220px] flex flex-col items-center justify-center text-center bg-[#0a111d] border border-border_dark rounded-2xl px-5 py-6">
                        <div id="presensiNomor" class="text-[10px] font-black text-emerald-300 uppercase tracking-[0.18em] mb-4">ATLET 1 / <?= max(1,count($presensi_atlet)) ?></div>
                        <div class="w-14 h-14 rounded-full bg-emerald-600/15 border border-emerald-500/30 flex items-center justify-center text-emerald-300 text-xl font-black mb-4" id="presensiUrutBesar">1</div>
                        <div id="presensiNamaBesar" class="text-xl font-black text-white uppercase leading-snug break-words">-</div>
                        <div id="presensiMetaBesar" class="text-[11px] font-bold text-slate-500 uppercase mt-2"></div>
                    </div>
                    <button type="button" id="btnPresensiNext" onclick="nextPresensiAtlet()" class="w-full mt-5 bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs py-3.5 rounded-xl uppercase tracking-wider">NEXT →</button>
                <?php else: ?>
                    <div class="flex items-center justify-between mb-3">
                        <div class="text-xs font-black text-slate-300 uppercase tracking-wider">Daftar Atlet yang Bermain</div>
                        <div class="text-[10px] font-black text-emerald-300 bg-emerald-500/10 border border-emerald-500/20 rounded-full px-3 py-1"><?= count($presensi_atlet) ?> ATLET</div>
                    </div>
                    <div class="max-h-[58vh] overflow-y-auto pr-1 space-y-2">
                        <?php if (!empty($presensi_atlet)): ?>
                            <?php foreach ($presensi_atlet as $idxPresensi => $pa): ?>
                                <div class="flex items-center gap-3 bg-[#0a111d] border border-border_dark rounded-xl p-3">
                                    <div class="w-8 h-8 shrink-0 rounded-full bg-emerald-600/20 border border-emerald-500/30 text-emerald-300 flex items-center justify-center text-xs font-black"><?= $idxPresensi + 1 ?></div>
                                    <div class="min-w-0 flex-1 text-left">
                                        <div class="text-sm font-black text-white uppercase leading-snug break-words"><?= htmlspecialchars((string)($pa['nama_lengkap'] ?? '-')) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="bg-amber-500/10 border border-amber-500/20 rounded-xl p-4 text-sm font-bold text-amber-300 text-center">Data atlet belum ditemukan.</div>
                        <?php endif; ?>
                    </div>
                    <button type="button" onclick="closeModalPresensi()" class="w-full mt-5 bg-slate-700 hover:bg-slate-600 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider">TUTUP</button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div id="modalWaza" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm hidden">
        <div class="bg-slate-900 border border-slate-700 w-full max-w-md rounded-2xl p-5 shadow-2xl relative">
            <div class="flex items-center justify-between pb-3 border-b border-slate-800 mb-3">
                <h3 id="modalWazaTitle" class="text-sm font-black text-amber-400 uppercase tracking-wide flex items-center gap-2">
                    <span>📋</span> Komposisi Waza
                </h3>
                <button type="button" onclick="closeModalWaza()" class="text-slate-400 hover:text-white text-lg font-bold cursor-pointer">&times;</button>
            </div>
            <div id="modalWazaContent" class="space-y-2 max-h-[60vh] overflow-y-auto pr-1"></div>
            <div class="mt-4 pt-3 border-t border-slate-800 flex justify-end">
                <button type="button" onclick="closeModalWaza()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 px-4 py-2 rounded-xl text-xs font-bold uppercase cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

        <!-- PANEL PELANGGARAN — MUNCUL DI POJOK KANAN BAWAH, TIDAK MENGHALANGI TIMER -->
    <div id="modalPelanggaran" class="hidden fixed bottom-4 right-4 z-[9998] w-[360px] max-w-[calc(100vw-2rem)] animate-slide-in-right">
        <div class="bg-[#0b101b] rounded-2xl p-5 w-full border-2 border-red-500 shadow-2xl">
            <div class="flex items-start gap-3 mb-3 text-red-500">
                <svg class="w-8 h-8 flex-shrink-0 mt-0.5 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                <div class="flex-1">
                    <h2 class="font-black text-sm uppercase tracking-wide leading-tight">ADA PERINGATAN</h2>
                    <p class="text-[11px] text-red-300 font-semibold mt-1">KUMPULKAN WASIT</p>
                </div>
                <button type="button" onclick="tutupPanelPelanggaran()" class="text-slate-400 hover:text-white font-bold text-lg cursor-pointer leading-none">&times;</button>
            </div>
            
            <p class="text-xs text-slate-300 mb-3 font-medium leading-relaxed">
                Wasit mendeteksi adanya pelanggaran. Silakan diskusikan dan tentukan denda.
            </p>
            
            <div class="mb-3">
                <label class="block text-[10px] font-black text-slate-400 uppercase mb-2">Nilai Denda (Hanya diisi jika potong nilai):</label>
                <input type="number" id="inputNilaiDenda" value="0" step="0.5" min="0" class="w-full bg-[#131d2c] text-white px-4 py-3 border border-red-900/50 rounded-xl focus:ring-2 focus:ring-red-500 font-black text-2xl text-center outline-none">
            </div>

            <div class="flex gap-2">
                <button type="button" onclick="prosesKeputusan('potong')" class="flex-1 bg-red-600 hover:bg-red-500 text-white font-black text-[11px] py-3 rounded-xl uppercase tracking-wider shadow-lg cursor-pointer">POTONG NILAI</button>
                <button type="button" onclick="prosesKeputusan('tidak')" class="flex-1 bg-slate-700 hover:bg-slate-600 text-white font-black text-[11px] py-3 rounded-xl uppercase tracking-wider shadow-lg cursor-pointer">TIDAK DENDA</button>
            </div>
        </div>
    </div>

    <div id="modalPengesahan" class="fixed inset-0 bg-black/85 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="glass-panel border border-border_dark rounded-2xl w-full max-w-4xl p-5 sm:p-6 shadow-2xl space-y-5 max-h-[95vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b border-border_dark pb-4">
                <div>
                    <h3 class="text-sm sm:text-base font-extrabold text-white uppercase flex items-center gap-2">
                        <span>📱</span> PENGESAHAN VIA HP PANITERA
                    </h3>
                    <p class="text-xs text-slate-400 mt-0.5">Scan QR Court sekali dari HP Panitera. Setelah terhubung, HP otomatis mengikuti partai ACTIVE pada Court ini.</p>
                </div>
                <button onclick="closeModalPengesahan()" class="text-gray-400 hover:text-white font-bold text-xl cursor-pointer">&times;</button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-[#090e18] border border-border_dark rounded-xl p-4 flex flex-col items-center space-y-3">
                    <h4 class="text-xs font-black text-cyan-400 uppercase tracking-wider w-full text-left">📲 HUBUNGKAN HP PANITERA · COURT <?= htmlspecialchars($court_code) ?></h4>
                    <div id="pairQrPengesahan" class="bg-white p-3 rounded-2xl min-h-[246px] min-w-[246px] flex items-center justify-center">
                        <span class="text-slate-500 text-xs">Menyiapkan QR...</span>
                    </div>
                    <div id="pairMatchInfo" class="w-full rounded-lg border border-slate-800 bg-slate-950/60 p-2.5 text-[10px] text-slate-300 text-center">
                        Partai #<?= (int)($item_aktif['urutan'] ?? 0) ?> · <?= htmlspecialchars((string)($kategori_aktif['nama'] ?? '')) ?>
                    </div>
                    <div class="w-full rounded-lg border border-blue-900/60 bg-blue-950/30 p-2.5 text-[10px] text-blue-200 leading-relaxed">
                        1. Buka kamera bawaan HP Panitera dan scan QR di atas.<br>
                        2. HP akan membuka scanner pengesahan Court.<br>
                        3. Dari HP, scan barcode Official/Manager Merah, Putih, dan Wasit.<br>
                        4. Bila HP bermasalah, scan QR yang sama dari HP pengganti lalu pilih <b>AMBIL ALIH COURT</b>.
                    </div>
                    <div id="pairDeviceStatus" class="w-full text-center text-xs font-black text-amber-300">Menunggu HP terhubung...</div>
                </div>

                <div class="bg-[#090e18] border border-border_dark rounded-xl p-4 space-y-4 flex flex-col justify-between">
                    <div class="space-y-3 overflow-y-auto max-h-80 pr-1">
                        <div>
                            <h4 class="text-xs font-black text-red-400 uppercase tracking-wider mb-1.5">🔴 KONTINGEN PITA MERAH</h4>
                            <div id="listPihakMerah" class="space-y-1 text-xs"><div class="text-slate-500 italic text-xs">Belum ada scan dari kubu merah.</div></div>
                        </div>
                        <div class="border-t border-border_dark pt-2">
                            <h4 class="text-xs font-black text-slate-200 uppercase tracking-wider mb-1.5">⚪ KONTINGEN PITA PUTIH</h4>
                            <div id="listPihakPutih" class="space-y-1 text-xs"><div class="text-slate-500 italic text-xs">Belum ada scan dari kubu putih.</div></div>
                        </div>
                        <div class="border-t border-border_dark pt-2">
                            <h4 class="text-xs font-black text-purple-400 uppercase tracking-wider mb-1.5">⚖️ WASIT PEMIMPIN</h4>
                            <div id="listPihakWasit" class="space-y-1 text-xs"><div class="text-slate-500 italic text-xs">Belum ada wasit yang scan.</div></div>
                        </div>
                    </div>
                    <div class="bg-emerald-950/30 border border-emerald-900/50 p-2.5 rounded-lg text-[10px] text-emerald-300">
                        ✅ Data pengesahan tetap disimpan ke pengesahan_pertandingan. Ganti HP tidak menghapus scan yang sudah masuk.
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap justify-between items-center gap-3 pt-4 border-t border-border_dark">
                <span id="statusScanInfo" class="text-xs font-bold text-slate-400">Status: Menyiapkan pairing Court...</span>
                <div class="flex gap-2">
                    <button type="button" onclick="siapkanPairingPengesahan()" class="bg-cyan-700 hover:bg-cyan-600 text-white text-xs font-bold py-2.5 px-4 rounded-xl uppercase cursor-pointer">↻ Tampilkan QR</button>
                    <button onclick="closeModalPengesahan()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold py-2.5 px-5 rounded-xl uppercase cursor-pointer">Selesai & Tutup</button>
                </div>
            </div>
        </div>
    </div>
    <script>
        // V48 — hasil POST langsung BONGKAR
        const bongkarResultV48 = <?= json_encode((string)($_GET['bongkar'] ?? ''), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
        const bongkarJuriV48 = <?= (int)($_GET['juri'] ?? 0) ?>;
        const bongkarMsgV48 = <?= json_encode((string)($_GET['msg'] ?? ''), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;

        // V43 — state kritis Panel Wasit harus tersedia sejak instruksi JS pertama.
        // Gunakan var agar tidak memiliki Temporal Dead Zone (TDZ) bila ada proses
        // lain yang berhenti sebelum blok sinkron nama Juri dieksekusi.
        var namaJuriKartuBusy = false;
        var namaJuriKartuSignature = '';
        var namaJuriKartuTimer = null;
        var panelWasitPaniteraLoading = false;

        const wazaMerahData = <?= json_encode($waza_merah ?? []) ?>;
        const wazaPutihData = <?= json_encode($waza_putih ?? []) ?>;

        const presensiAtletData = <?= json_encode(array_map(static function($a){ return [
            'nama_lengkap'=>(string)($a['nama_lengkap'] ?? ''),
            'jenis_kelamin'=>(string)($a['jenis_kelamin'] ?? ''),
            'tingkatan_sabuk'=>(string)($a['tingkatan_sabuk'] ?? ''),
            'foto_atlet'=>(string)($a['foto_atlet'] ?? '')
        ]; }, $presensi_atlet), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const presensiIsBeregu = <?= $is_beregu ? 'true' : 'false' ?>;
        let presensiIndexAktif = 0;

        // Semua penulisan state PRESENSI ke server WAJIB berurutan.
        // Sebelumnya request ATLET 1/2/3 dan FINISH dapat selesai tidak berurutan saat
        // hosting lambat, sehingga state lama ('presensi') bisa menimpa state 'team'.
        let presensiServerQueue = Promise.resolve();

        function antrePresensiServer(task) {
            const run = () => Promise.resolve().then(task);
            presensiServerQueue = presensiServerQueue.then(run, run);
            return presensiServerQueue;
        }

        function normalisasiFotoPresensi(path) {
            path = String(path || '').trim().replace(/\\/g, '/');
            if (!path || path === '-') return '';
            if (/^(https?:\/\/|data:image\/|blob:|\/|\.\/|\.\.\/|uploads\/|assets\/)/i.test(path)) return path;
            return 'uploads/' + path.replace(/^\/+/, '');
        }

        async function syncPresensiKeTv(index) {
            if (!presensiIsBeregu || !presensiAtletData.length) return;
            const a = presensiAtletData[index];
            if (!a) return;
            const foto = normalisasiFotoPresensi(a.foto_atlet || '');

            // Tampilkan dulu secara instan pada Layar TV browser yang sama.
            notifyLiveTvPresentation({
                mode: 'presensi',
                nama_atlet: a.nama_lengkap || '',
                foto_atlet: foto,
                urutan_atlet: index + 1,
                total_atlet: presensiAtletData.length
            });

            const fd = new FormData();
            fd.append('action','set_presensi_tv');
            fd.append('court_id','<?= (int)$court_id_terpilih ?>');
            fd.append('peserta_id','<?= (int)$peserta_id_terpilih ?>');
            fd.append('nama_atlet', a.nama_lengkap || '');
            fd.append('foto_atlet', foto);
            fd.append('urutan_atlet', String(index + 1));
            fd.append('total_atlet', String(presensiAtletData.length));

            // Jangan kirim paralel. Queue ini juga menurunkan lonjakan EP/NPROC.
            return antrePresensiServer(async () => {
                try {
                    const res = await fetch('input_penilaian.php', {method:'POST', body:fd, cache:'no-store', credentials:'same-origin'});
                    const data = await res.json();
                    if (!data || data.status !== 'success') throw new Error((data && data.message) || 'Gagal menyimpan state presensi');
                    return true;
                } catch(e) {
                    console.warn('Sinkronisasi presensi TV gagal:', e);
                    return false;
                }
            });
        }

        function renderPresensiBeregu(index) {
            if (!presensiAtletData.length) return;
            presensiIndexAktif = Math.max(0, Math.min(index, presensiAtletData.length - 1));
            const a = presensiAtletData[presensiIndexAktif];
            const nomor = presensiIndexAktif + 1;
            const total = presensiAtletData.length;
            const meta = [a.jenis_kelamin || '', a.tingkatan_sabuk || ''].filter(Boolean).join(' • ');
            const noEl = document.getElementById('presensiNomor');
            const urutEl = document.getElementById('presensiUrutBesar');
            const namaEl = document.getElementById('presensiNamaBesar');
            const metaEl = document.getElementById('presensiMetaBesar');
            const btn = document.getElementById('btnPresensiNext');
            if (noEl) noEl.textContent = `ATLET ${nomor} / ${total}`;
            if (urutEl) urutEl.textContent = nomor;
            if (namaEl) namaEl.textContent = a.nama_lengkap || '-';
            if (metaEl) metaEl.textContent = meta;
            if (btn) btn.textContent = (nomor >= total) ? 'TUTUP' : 'NEXT →';
            syncPresensiKeTv(presensiIndexAktif);
        }

        function openModalPresensi() {
            const modal = document.getElementById('modalPresensi');
            if (!modal) return;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            const modalBody = document.getElementById('panelWasitPaniteraBody');
            if (modalBody) modalBody.scrollTop = 0;
            document.body.style.overflow = 'hidden';
            if (presensiIsBeregu && presensiAtletData.length) renderPresensiBeregu(0);
        }

        async function nextPresensiAtlet() {
            if (!presensiIsBeregu || !presensiAtletData.length) { closeModalPresensi(); return; }
            if (presensiIndexAktif >= presensiAtletData.length - 1) {
                await closeModalPresensi();
                return;
            }
            renderPresensiBeregu(presensiIndexAktif + 1);
        }

        async function closeModalPresensi() {
            const modal = document.getElementById('modalPresensi');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            document.body.style.overflow = '';
            if (presensiIsBeregu) {
                // Kembali ke tampilan seluruh regu seketika pada TV lokal.
                // TV menahan preview ini sampai FINISH benar-benar tersimpan di server.
                notifyLiveTvPresentation({ mode: 'team', nama_atlet:'', foto_atlet:'', urutan_atlet:0, total_atlet:0 });

                // Tunggu seluruh SET PRESENSI sebelumnya selesai. Dengan begitu request lama
                // tidak mungkin datang belakangan dan mengubah state TEAM menjadi PRESENSI lagi.
                try { await presensiServerQueue; } catch(e) {}

                const fd = new FormData();
                fd.append('action','finish_presensi_tv');
                fd.append('court_id','<?= (int)$court_id_terpilih ?>');
                fd.append('peserta_id','<?= (int)$peserta_id_terpilih ?>');
                try {
                    const res = await fetch('input_penilaian.php', {method:'POST', body:fd, cache:'no-store', credentials:'same-origin'});
                    const data = await res.json();
                    if (!data || data.status !== 'success') throw new Error((data && data.message) || 'Gagal menutup presensi');
                    sendLiveTvSignal({ type: 'TV_PRESENTATION_FINISHED' });
                } catch(e) {
                    console.warn('Finish presensi TV gagal:', e);
                    sendLiveTvSignal({ type: 'MAT_CALL_REVERT' });
                }
            }
        }

        function openModalWaza(sudut) {
            const isPutih = String(sudut).toLowerCase() === 'putih';
            const targetData = isPutih ? wazaPutihData : wazaMerahData;
            const cornerName = isPutih ? 'PUTIH' : 'MERAH';

            const titleEl = document.getElementById('modalWazaTitle');
            if (titleEl) titleEl.innerHTML = `<span>📋</span> Komposisi Waza (${cornerName})`;

            let htmlContent = '';
            if (targetData && Object.keys(targetData).length > 0) {
                for (let i = 1; i <= 6; i++) {
                    let wName = targetData[i] || targetData[String(i)] || `Susunan Waza Ke-${i} (Belum Diisi)`;
                    htmlContent += `
                        <div class="text-xs flex items-start gap-2 bg-slate-800/90 px-3 py-2.5 rounded-xl border border-slate-700/50 mb-2">
                            <span class="font-extrabold text-amber-400 shrink-0">Waza ${i}:</span>
                            <span class="text-slate-100 uppercase font-medium leading-relaxed">${wName}</span>
                        </div>`;
                }
            } else {
                htmlContent = `
                    <div class="text-center py-6 text-slate-400 text-xs italic bg-slate-800/40 rounded-xl border border-dashed border-slate-700">
                        ⚠️ Kontingen sudut <b>${cornerName}</b> belum menginput atau menyimpan komposisi Waza.
                    </div>`;
            }

            const contentEl = document.getElementById('modalWazaContent');
            if (contentEl) contentEl.innerHTML = htmlContent;

            const modalEl = document.getElementById('modalWaza');
            if (modalEl) modalEl.classList.remove('hidden');
        }

        function closeModalWaza() {
            const modalEl = document.getElementById('modalWaza');
            if (modalEl) modalEl.classList.add('hidden');
        }

        // ==============================================================
        // V37 — EMBU WARNING GATE
        // ==============================================================
        // Peringatan dari Wasit bukan sekadar notifikasi visual.
        // Selama kasus belum diputuskan oleh Panitera, SAHKAN NILAI wajib terkunci.
        const embuWarningGateV37 = {
            pending: false,
            checking: false,
            message: '',
            signalId: 0
        };

        function embuAllScoresFilledV37() {
            if (isRandoriMode) return false;
            const k = [...document.querySelectorAll('.nilai-komposisi')];
            const t = [...document.querySelectorAll('.nilai-teknik')];
            if (!k.length || k.length !== t.length) return false;

            for (let i = 0; i < k.length; i++) {
                if ((k[i]?.value ?? '') === '' || (t[i]?.value ?? '') === '') return false;
            }
            return true;
        }

        function renderEmbuWarningGateV37() {
            if (isRandoriMode) return;

            const btn = document.getElementById('btn-simpan-nilai');
            const banner = document.getElementById('embu-warning-gate-banner');
            const msg = document.getElementById('embu-warning-gate-message');
            const allFilled = embuAllScoresFilledV37();

            if (embuWarningGateV37.pending || embuWarningGateV37.checking) {
                if (banner) banner.classList.remove('hidden');
                if (msg) {
                    msg.textContent = embuWarningGateV37.checking
                        ? 'Memeriksa status peringatan Wasit sebelum nilai dapat disahkan...'
                        : (embuWarningGateV37.message || 'Ada peringatan Wasit yang belum diselesaikan. Tentukan POTONG NILAI atau TIDAK DENDA terlebih dahulu.');
                }
                if (btn) {
                    btn.disabled = true;
                    btn.textContent = embuWarningGateV37.checking
                        ? 'MEMERIKSA PERINGATAN...'
                        : '⚠ SELESAIKAN PERINGATAN DAHULU';
                    btn.className = 'embu-sahkan w-full bg-red-950/70 border border-red-700/60 text-red-300 font-black text-[11px] px-6 rounded-xl uppercase cursor-not-allowed';
                }
                return;
            }

            if (banner) banner.classList.add('hidden');

            if (btn) {
                btn.disabled = !allFilled;
                btn.textContent = 'SAHKAN NILAI<?= $is_two_corner_embu ? ' ' . strtoupper($corner_aktif) : '' ?>';
                btn.className = allFilled
                    ? 'embu-sahkan w-full bg-blue-600 hover:bg-blue-500 text-white font-black text-[11px] px-6 rounded-xl uppercase cursor-pointer'
                    : 'embu-sahkan w-full bg-[#1e293b] text-slate-500 font-black text-[11px] px-6 rounded-xl uppercase cursor-not-allowed';
            }
        }

        function setEmbuWarningPendingV37(pending, message = '', signalId = 0) {
            if (isRandoriMode) return;
            embuWarningGateV37.pending = !!pending;
            embuWarningGateV37.message = String(message || '');
            if (signalId > 0) embuWarningGateV37.signalId = Number(signalId);
            renderEmbuWarningGateV37();
        }

        async function checkEmbuWarningPendingV37(showModal = false) {
            if (isRandoriMode) return false;

            // Jika receiver lintas perangkat sudah melihat warning dan belum ada
            // keputusan, tidak perlu menunggu request lain: tetap terkunci.
            if (embuWarningGateV37.pending) {
                renderEmbuWarningGateV37();
                if (showModal) {
                    const modal = document.getElementById('modalPelanggaran');
                    if (modal) modal.classList.remove('hidden');
                }
                return true;
            }

            embuWarningGateV37.checking = true;
            renderEmbuWarningGateV37();

            try {
                const url = 'api_cek_signal.php'
                    + '?court_id=<?= (int)($court_id_terpilih ?? 0) ?>'
                    + '&peserta_id=<?= (int)($peserta_id_terpilih ?? 0) ?>'
                    + '&t=' + Date.now();

                const res = await fetch(url, {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' }
                });

                if (!res.ok) {
                    throw new Error('Status peringatan tidak dapat diverifikasi.');
                }

                const data = await res.json();
                const pending = !!(data && data.ada_pelanggaran);

                if (pending) {
                    embuWarningGateV37.pending = true;
                    embuWarningGateV37.message = 'Ada peringatan Wasit yang belum diselesaikan. Putuskan POTONG NILAI atau TIDAK DENDA terlebih dahulu.';
                    if (showModal) {
                        const modal = document.getElementById('modalPelanggaran');
                        if (modal) modal.classList.remove('hidden');
                    }
                }

                return pending;
            } catch (err) {
                // Fail closed: bila status warning tidak dapat diverifikasi tepat
                // sebelum SAHKAN, jangan izinkan nilai resmi dikunci.
                if (showModal) {
                    embuWarningGateV37.pending = true;
                    embuWarningGateV37.message = 'Status peringatan Wasit belum dapat diverifikasi. Periksa koneksi/sistem warning sebelum SAHKAN NILAI.';
                    if (typeof showToast === 'function') {
                        showToast('SAHKAN NILAI ditahan: status peringatan belum dapat diverifikasi.', 'error');
                    }
                }
                return showModal ? true : false;
            } finally {
                embuWarningGateV37.checking = false;
                renderEmbuWarningGateV37();
            }
        }

        async function postJsonPelanggaranV37(payload) {
            const res = await fetch('api_pelanggaran.php', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            });

            const text = await res.text();
            let data = null;
            try { data = text ? JSON.parse(text) : null; } catch (e) {}

            if (!res.ok || (data && data.status && data.status !== 'success')) {
                throw new Error((data && data.message) || text || `HTTP ${res.status}`);
            }
            return data || { status: 'success' };
        }

        function tempatkanPanelPelanggaranDiMedia() {
            const modal = document.getElementById('modalPelanggaran');
            const target = document.getElementById('mediaIdentitasAtlet');
            if (!modal || !target || modal.parentElement === target) return;

            // Pada Embu, peringatan ditempatkan tepat di kotak logo/foto atlet.
            // Jika halaman Randori tidak memiliki target ini, panel tetap memakai posisi default.
            target.appendChild(modal);
            modal.className = 'hidden absolute inset-0 z-[80] p-2 flex items-center justify-center bg-black/70 backdrop-blur-sm rounded-2xl';

            const box = modal.firstElementChild;
            if (box) {
                box.classList.remove('p-5');
                box.classList.add('p-3', 'max-h-full', 'overflow-y-auto');
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', tempatkanPanelPelanggaranDiMedia);
        } else {
            tempatkanPanelPelanggaranDiMedia();
        }

        window.isModalLocked = false;
        window.pollingSinyal = setInterval(cekSinyal, 2000);

        function cekSinyal() {
            if (window.isModalLocked) return;
            fetch('api_cek_signal.php?t=' + Date.now(), { cache: 'no-store' })
            .then(r => r.json())
            .then(data => {
                const modal = document.getElementById('modalPelanggaran');
                if (data.ada_pelanggaran) {
                    if (!isRandoriMode) {
                        setEmbuWarningPendingV37(
                            true,
                            'Ada peringatan Wasit yang belum diselesaikan. Panitera wajib menentukan keputusan sebelum SAHKAN NILAI.'
                        );
                    }
                    if (!window.isModalLocked && modal) {
                        modal.classList.remove('hidden');
                    }
                }
            })
            .catch(e => console.log(e));
        }

                // Fungsi tutup panel (tanpa memproses keputusan)
        function tutupPanelPelanggaran() {
            const modal = document.getElementById('modalPelanggaran');
            if (modal) modal.classList.add('hidden');
            // JANGAN reset isModalLocked di sini — biarkan polling berikutnya memunculkan lagi
            // kecuali user benar-benar memilih POTONG / TIDAK DENDA
        }

        async function prosesKeputusan(keputusan) {
            if (!['potong', 'tidak'].includes(String(keputusan))) return;

            const modal = document.getElementById('modalPelanggaran');
            const inputModal = document.getElementById('inputNilaiDenda');
            const nilaiDenda = inputModal ? (parseFloat(inputModal.value) || 0) : 0;

            if (keputusan === 'potong' && nilaiDenda <= 0) {
                if (typeof showToast === 'function') {
                    showToast('Isi nilai denda terlebih dahulu sebelum memilih POTONG NILAI.', 'error');
                }
                if (inputModal) inputModal.focus();
                return;
            }

            window.isModalLocked = true;
            if (!isRandoriMode) {
                embuWarningGateV37.pending = true;
                embuWarningGateV37.message = 'Sedang menyimpan keputusan peringatan. SAHKAN NILAI tetap dikunci.';
                embuWarningGateV37.checking = true;
                renderEmbuWarningGateV37();
            }

            try {
                // Simpan keputusan lebih dahulu. Bila ini gagal, warning TIDAK di-reset.
                await postJsonPelanggaranV37({
                    court_id: <?= (int)($court_id_terpilih ?? 0) ?>,
                    peserta_id: <?= (int)$peserta_id_terpilih ?>,
                    jenis_pelanggaran: (keputusan === 'potong')
                        ? 'POTONG NILAI (' + nilaiDenda + ')'
                        : 'PERINGATAN TANPA POTONGAN',
                    keterangan: 'Hasil keputusan wasit'
                });

                // Setelah keputusan tercatat, barulah signal aktif boleh ditutup.
                await postJsonPelanggaranV37({ action: 'reset_signal' });

                // Terapkan denda ke nilai hanya setelah penyelesaian server berhasil.
                if (keputusan === 'potong') {
                    dendaManualEmbu = Math.max(
                        0,
                        Number(dendaManualEmbu || 0) + Number(nilaiDenda || 0)
                    );
                    updateDendaEmbuUI(true);
                    if (typeof showToast === 'function') {
                        showToast(`Kasus peringatan selesai. Denda manual +${nilaiDenda} poin diterapkan.`, 'success');
                    }
                } else if (typeof showToast === 'function') {
                    showToast('Kasus peringatan selesai tanpa potongan nilai.', 'success');
                }

                if (inputModal) inputModal.value = 0;
                if (modal) modal.classList.add('hidden');

                // Konfirmasi ulang bahwa signal memang sudah hilang.
                embuWarningGateV37.pending = false;
                embuWarningGateV37.message = '';
                embuWarningGateV37.checking = false;

                const masihPending = await checkEmbuWarningPendingV37(false);
                if (masihPending) {
                    throw new Error('Signal peringatan masih aktif setelah keputusan. Silakan selesaikan kembali.');
                }

                setEmbuWarningPendingV37(false, '');
                hitungNilaiEmbu(false);
            } catch (err) {
                if (!isRandoriMode) {
                    embuWarningGateV37.pending = true;
                    embuWarningGateV37.message = 'Penyelesaian peringatan belum terkonfirmasi server. SAHKAN NILAI tetap dikunci.';
                    embuWarningGateV37.checking = false;
                    renderEmbuWarningGateV37();
                }

                if (modal) modal.classList.remove('hidden');
                if (typeof showToast === 'function') {
                    showToast('Peringatan belum selesai: ' + String(err?.message || err || ''), 'error');
                }
            } finally {
                window.isModalLocked = false;
                if (!isRandoriMode) {
                    embuWarningGateV37.checking = false;
                    renderEmbuWarningGateV37();
                }
            }
        }

        let tvWindow = null;

        // Sinyal instan ke Layar TV pada browser/origin yang sama.
        // Polling database tetap menjadi fallback untuk perangkat TV yang berbeda.
        let tvSyncChannel = null;
        try {
            if ('BroadcastChannel' in window) tvSyncChannel = new BroadcastChannel('kempo_tv_sync_channel');
        } catch (e) { tvSyncChannel = null; }

        function sendLiveTvSignal(payload) {
            payload = Object.assign({
                court_id: <?= (int)$court_id_terpilih ?>,
                peserta_id: <?= (int)$peserta_id_terpilih ?>,
                ts: Date.now()
            }, payload || {});
            try { if (tvSyncChannel) tvSyncChannel.postMessage(payload); } catch (e) {}
            try { localStorage.setItem('kempo_tv_sync_court_' + payload.court_id, JSON.stringify(payload)); } catch (e) {}
            try {
                if (tvWindow && !tvWindow.closed) tvWindow.postMessage(payload, window.location.origin);
            } catch (e) {}
        }

        function notifyLiveTvMatCall() {
            sendLiveTvSignal({ type: 'MAT_CALL_UPDATED' });
        }

        function notifyLiveTvPresentation(presentation) {
            sendLiveTvSignal({
                type: 'TV_PRESENTATION_PREVIEW',
                presentation: presentation || { mode: 'team' }
            });
        }


        function notifyLiveTvFinalScore(data) {
            if (!data || data.status !== 'success') return;

            // V34: hentikan override intro/presensi/media sebelum mengirim skor final.
            sendLiveTvSignal({ type: 'TV_PRESENTATION_FINISHED' });

            sendLiveTvSignal({
                type: 'TV_SCORE_FINAL',
                sudut: data.sudut || 'merah',
                score: {
                    detail: Array.isArray(data.detail) ? data.detail : [],
                    nilai_murni: Number(data.nilai_murni || 0),
                    denda: Number(data.denda || 0),
                    total: Number(data.total || 0),
                    disahkan: true
                },
                total_nilai_merah: Number(data.total_nilai_merah || 0),
                total_nilai_putih: Number(data.total_nilai_putih || 0),
                // Embu biasa tidak membawa status pemenang.
                pemenang: data.pemenang || null,
                display_mode: 'score'
            });
        }
        let isUserTyping = false;
        let typingTimer = null;
        let isRandoriMode = <?= $is_randori ? 'true' : 'false' ?>;

        const courtQueue = [
            <?php foreach ($penugasan_paniteras_tampil as $p_row): ?>
            { id: <?= (int)$p_row['id'] ?>, kelas_id: <?= (int)$p_row['master_kelas_id'] ?>, status: '<?= $p_row['assignment_status'] ?>', ready: <?= (!isset($game_gate_map[(int)$p_row['id']]) || !empty($game_gate_map[(int)$p_row['id']]['ready'])) ? 'true' : 'false' ?>, reason: <?= json_encode((string)($game_gate_map[(int)$p_row['id']]['reason'] ?? ''), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?> },
            <?php endforeach; ?>
        ];

        const currentGameGate = <?= json_encode($current_game_gate, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;

        function showGameLocked(message) {
            const msg = message || 'Partai ini belum dapat dimainkan karena game sumbernya belum selesai.';
            if (typeof Swal !== 'undefined') {
                const safe = String(msg)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');

                const html = safe
                    .replace(/\. Menunggu /g, '.<br><br><b>Menunggu:</b> ')
                    .replace(/; /g, '<br>• ');

                Swal.fire({
                    icon: 'warning',
                    title: 'GAME MASIH TERKUNCI',
                    html: html,
                    confirmButtonText: 'OK'
                });
            } else {
                alert(msg);
            }
        }

        function ensureCurrentGameReady() {
            if (currentGameGate && currentGameGate.ready === false) {
                showGameLocked(currentGameGate.reason);
                return false;
            }
            return true;
        }

        // Sinkronisasi skor ke halaman Drawing & Bagan yang sedang terbuka.
        // BroadcastChannel memberi refresh instan pada tab di browser yang sama;
        // drawing_bagan.php juga memiliki polling DB sebagai fallback lintas perangkat.
        function notifyDrawingScoreUpdated(kelasId = null) {
            const targetKelasId = Number(kelasId || <?= (int)$kelas_id_terpilih ?>);
            try {
                if ('BroadcastChannel' in window) {
                    const scoreChannel = new BroadcastChannel('kempo_drawing_sync_channel');
                    scoreChannel.postMessage({
                        type: 'SCORE_UPDATED',
                        kelas_id: targetKelasId,
                        ts: Date.now()
                    });
                    scoreChannel.close();
                }
            } catch (err) {
                console.warn('Notifikasi refresh bagan gagal:', err);
            }
        }
// Pindah/reload setelah skor tersimpan.
// Sinkronisasi jalur pertandingan dilakukan oleh drawing_bagan.php sebagai sumber kebenaran bagan.
// Jangan GET manajemen_jadwal.php dari sini: regenerasi generik dapat menimpa mapping
// Double Elimination yang sudah benar (contoh G-9 = Kalah G-7 vs Pemenang G-5).
async function triggerSyncAndRedirect(targetUrl = null) {
    if (targetUrl) {
        window.location.href = targetUrl;
    } else {
        window.location.reload();
    }
}
        let timerDetik = <?= (int)($waktu_terpakai_tersimpan ?? 0) ?>;
        let timerInterval = null;
        let isTimerRunning = false;
        let dendaManualEmbu = <?= (float)($denda_manual_tersimpan ?? 0) ?>;
        let dendaWaktuEmbu = <?= (float)($denda_waktu_tersimpan ?? 0) ?>;

        const batasBawahEmbu = <?= (int)($batas_bawah_embu_detik ?? 90) ?>; 
        const batasAtasEmbu = <?= (int)($batas_atas_embu_detik ?? 120) ?>; 
        const dendaPelanggaranWaktu = <?= (float)($nominal_denda_waktu_embu ?? 5.0) ?>;

        function updateDendaEmbuUI(saveTemp = true) {
            const total = Math.max(0, Number(dendaManualEmbu || 0) + Number(dendaWaktuEmbu || 0));
            const input = document.getElementById('denda');
            const manualEl = document.getElementById('denda_manual');
            const waktuEl = document.getElementById('denda_waktu');
            const detikEl = document.getElementById('waktu_terpakai_detik');
            const breakdown = document.getElementById('denda-breakdown');

            if (input) input.value = total.toFixed(2);
            if (manualEl) manualEl.value = Number(dendaManualEmbu || 0).toFixed(2);
            if (waktuEl) waktuEl.value = Number(dendaWaktuEmbu || 0).toFixed(2);
            if (detikEl) detikEl.value = String(Math.max(0, Number(timerDetik || 0)));
            if (breakdown) {
                breakdown.textContent = `Manual ${Number(dendaManualEmbu || 0).toFixed(2)} + Waktu ${Number(dendaWaktuEmbu || 0).toFixed(2)}`;
            }
            if (typeof hitungNilaiEmbu === 'function') hitungNilaiEmbu(saveTemp);
        }

        function onDendaTotalInput() {
            const input = document.getElementById('denda');
            const totalTyped = Math.max(0, parseFloat(input?.value || 0) || 0);
            dendaManualEmbu = Math.max(0, totalTyped - Number(dendaWaktuEmbu || 0));
            updateDendaEmbuUI(true);
        }

        // V50.46 — mirror only. Original stopwatch, penalties and scoring remain authoritative.
        const mkTimerBridgeV1036 = (() => {
            const enabled = <?= ($is_randori && ($is_admin_login || $is_panitera_login)) ? 'true' : 'false' ?>;
            // Embu retains its original local timer and time penalty. No mirror requests.
            if (!enabled) return {emit(){}};
            const court = <?= (int)$court_id_terpilih ?>, pid = <?= (int)$peserta_id_terpilih ?>;
            const side = 'randori';
            const csrf = <?= json_encode((string)($_SESSION['mk5043_finish_csrf'] ?? ''), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
            let owner = '', seq = 0, busy = false, pending = null, authorized = false, lastSent = 0;
            try { owner = Array.from(crypto.getRandomValues(new Uint8Array(16)), b=>b.toString(16).padStart(2,'0')).join(''); } catch(e) {}
            function enqueue(op) {
                if (!enabled || !owner || !csrf || pid < 1 || !document.getElementById('timer-display')) return;
                if (op === 'tick' && !authorized && !pending) return;
                // Never replace a pending explicit command with a tick.
                const action = pending && op==='tick' && pending.op!=='tick' ? pending.op : op;
                pending = {op:action,seconds:Math.max(0,Math.floor(Number(timerDetik)||0)),running:isTimerRunning?'1':'0',seq:++seq};
                drain();
            }
            async function drain() {
                if(busy || !pending)return;
                busy=true; const p=pending;pending=null;
                const ac=new AbortController(), timeout=setTimeout(()=>ac.abort(),3000);
                try {
                    const body=new URLSearchParams({court_id:String(court),peserta_id:String(pid),side,csrf,owner,op:p.op,seq:String(p.seq),seconds:String(p.seconds),running:p.running});
                    const res=await fetch('api_tv_timer_v1036.php',{method:'POST',body,credentials:'same-origin',cache:'no-store',signal:ac.signal});
                    const j=await res.json();
                    authorized=res.ok&&j.status==='success';
                    if(authorized)lastSent=Date.now();
                    else if(res.status===409 || res.status===403){if(pending?.op==='tick')pending=null;}
                }catch(e){ /* mirror failure never interrupts scoring */ }
                finally {clearTimeout(timeout);busy=false;if(pending)drain();}
            }
            setInterval(()=>{if(authorized&&Date.now()-lastSent>=2800)enqueue('tick');},1000);
            return {emit(op){try{enqueue(op);}catch(e){}}};
        })();

        function updateTimerDisplay() {
            const m = String(Math.floor(timerDetik / 60)).padStart(2, '0');
            const s = String(timerDetik % 60).padStart(2, '0');
            const disp = document.getElementById('timer-display');
            if (disp) disp.textContent = `${m}:${s}`;
            const detikEl = document.getElementById('waktu_terpakai_detik');
            if (detikEl) detikEl.value = String(Math.max(0, Number(timerDetik || 0)));
        }

        function toggleTimer() {
            const btn = document.getElementById('btn-timer-start');
            if (isTimerRunning) {
                clearInterval(timerInterval);
                isTimerRunning = false;
                if (btn) btn.textContent = '▶ START';

                if (!isRandoriMode) evaluasiWaktuEmbu(timerDetik);
            } else {
                isTimerRunning = true;
                if (btn) btn.textContent = '⏸ PAUSE';
                timerInterval = setInterval(() => {
                    timerDetik++;
                    updateTimerDisplay();
                    mkTimerBridgeV1036.emit('tick');
                }, 1000);
            }
            mkTimerBridgeV1036.emit('claim');
        }

        function evaluasiWaktuEmbu(waktuTerpakai) {
            const menit = Math.floor(waktuTerpakai / 60);
            const detik = waktuTerpakai % 60;
            const teksWaktu = `${menit}m ${detik}s`;

            // Denda waktu adalah SATU penalti tetap, bukan ditambah setiap kali tombol PAUSE ditekan.
            // Jika timer dilanjutkan hingga masuk rentang aman, penalti waktu otomatis kembali 0.
            const diLuarBatas = waktuTerpakai < batasBawahEmbu || waktuTerpakai > batasAtasEmbu;
            dendaWaktuEmbu = diLuarBatas ? dendaPelanggaranWaktu : 0;

            if (waktuTerpakai < batasBawahEmbu) {
                if (typeof showToast === 'function') showToast(`Waktu Tampil (${teksWaktu}) KURANG dari standar. Denda waktu ${dendaPelanggaranWaktu} poin.`, 'error');
            } else if (waktuTerpakai > batasAtasEmbu) {
                if (typeof showToast === 'function') showToast(`Waktu Tampil (${teksWaktu}) LEBIH dari batas maksimal. Denda waktu ${dendaPelanggaranWaktu} poin.`, 'error');
            } else {
                if (typeof showToast === 'function') showToast(`Waktu Tampil (${teksWaktu}) AMAN. Denda waktu = 0.`, 'success');
            }
            updateDendaEmbuUI(true);
        }

        function resetTimer() {
            clearInterval(timerInterval);
            isTimerRunning = false;
            timerDetik = 0;
            dendaWaktuEmbu = 0;
            updateTimerDisplay();
            updateDendaEmbuUI(true);
            const btn = document.getElementById('btn-timer-start');
            if (btn) btn.textContent = '▶ START';
            mkTimerBridgeV1036.emit('claim');
        }

        // Tampilkan breakdown awal tanpa membuat request autosave saat halaman baru dimuat.
        updateTimerDisplay();
        updateDendaEmbuUI(false);
        mkTimerBridgeV1036.emit('init');

        // C1.1 — AUTO FOCUS PARTAI AKTIF
        // Setelah pindah/reload ke partai berikutnya:
        // 1) halaman kembali ke posisi paling atas;
        // 2) baris partai yang dipilih otomatis diletakkan di bagian atas daftar rundown.
        // Murni client-side: tidak menambah request, query, polling, atau beban server.
        function focusCurrentMatchAtTop() {
            const box = document.getElementById('assignment-scroll');
            if (!box) return;

            // Prioritas MAIN; selected hanya fallback.
            const row = box.querySelector('tr[data-assignment-active="1"]:not([hidden])')
                || box.querySelector('tr[data-assignment-selected="1"]:not([hidden])');

            if (!row) return;

            const head = box.querySelector('thead');
            const headHeight = head ? head.offsetHeight : 0;

            // V50.23:
            // Hitung posisi row terhadap scroller tanpa mengubah urutan DOM.
            // Dengan demikian #1 tetap #1, tetapi bila #15 MAIN,
            // viewport dimulai dari #15.
            let rowTop = 0;
            let node = row;
            while (node && node !== box) {
                rowTop += node.offsetTop || 0;
                node = node.offsetParent;
            }

            const targetTop = Math.max(0, rowTop - headHeight);
            box.scrollTop = targetTop;
        }

        function scheduleCurrentMatchFocus() {
            const run = () => {
                requestAnimationFrame(() => {
                    requestAnimationFrame(focusCurrentMatchAtTop);
                });
            };

            run();

            // Browser dapat memulihkan posisi scroll setelah DOMContentLoaded/pageshow.
            // Ulangi beberapa kali sesudah layout stabil, lalu berhenti.
            setTimeout(focusCurrentMatchAtTop, 80);
            setTimeout(focusCurrentMatchAtTop, 220);
            setTimeout(focusCurrentMatchAtTop, 500);
        }

        window.addEventListener('pageshow', scheduleCurrentMatchFocus);
        document.addEventListener('DOMContentLoaded', scheduleCurrentMatchFocus);

        function gantiCourt(select) { window.location.href = `input_penilaian.php?court_id=${select.value}`; }
        function gantiKategori(select) {
            const courtId = <?= (int)$court_id_terpilih ?>;
            window.location.href = `input_penilaian.php?court_id=${courtId}&kelas_id=${select.value}`;
        }
        function gantiPesertaGlobal(select) {
            const courtId = <?= (int)$court_id_terpilih ?>;
            const selectedOption = select.options[select.selectedIndex];
            const kelasId = selectedOption.getAttribute('data-kelas') || <?= (int)$kelas_id_terpilih ?>;
            window.location.href = `input_penilaian.php?court_id=${courtId}&kelas_id=${kelasId}&peserta_id=${select.value}`;
        }

        function goToNextMatch() {
    const currentPesertaId = <?= (int)$peserta_id_terpilih ?>;
    const currentIndex = courtQueue.findIndex(item => item.id === currentPesertaId);

    let nextItem = null;

    // 1. Cari partai di bawahnya yang statusnya BUKAN 'done'
    if (currentIndex !== -1) {
        for (let i = currentIndex + 1; i < courtQueue.length; i++) {
            if (courtQueue[i].status !== 'done' && courtQueue[i].ready !== false) {
                nextItem = courtQueue[i];
                break;
            }
        }
    }

    // 2. Jika di bawahnya sudah habis/selesai semua, cari dari urutan paling atas yang belum selesai
    if (!nextItem) {
        for (let i = 0; i < courtQueue.length; i++) {
            if (courtQueue[i].status !== 'done' && courtQueue[i].ready !== false && courtQueue[i].id !== currentPesertaId) {
                nextItem = courtQueue[i];
                break;
            }
        }
    }

    // 3. Eksekusi perpindahan halaman
    if (nextItem) {
        triggerSyncAndRedirect(`input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=${nextItem.kelas_id}&peserta_id=${nextItem.id}`);
        return;
    }

    showToast('Semua partai di court ini telah selesai.', 'success');
    setTimeout(() => { triggerSyncAndRedirect(); }, 1200);
}

        function finishAssignment(rundownId) {
    if (!confirm('Tandai penugasan partai ini selesai dan lanjut?')) return;

    const fd = new FormData();
    fd.append('action', 'finish_assignment');
    fd.append('rundown_id', rundownId);
    fd.append('court_id', '<?= $court_id_terpilih ?>');

    fetch('input_penilaian.php', {
        method: 'POST',
        body: fd,
        cache: 'no-store'
    })
        .then(async r => {
            const d = await r.json();
            if (!r.ok || !d || d.status !== 'success') {
                throw new Error(d?.message || `HTTP ${r.status}`);
            }
            return d;
        })
        .then(d => {
            showToast(d.message, 'success');

            // V35: jangan reload URL peserta lama.
            // Server sudah menghitung ulang dependency SETELAH current menjadi DONE.
            if (d.next_url) {
                setTimeout(() => triggerSyncAndRedirect(d.next_url), 350);
                return;
            }

            // Fallback client-side bila server tidak menemukan next_url.
            // Tandai current done agar queue lama tidak memilihnya kembali.
            const idx = courtQueue.findIndex(item => Number(item.id) === Number(rundownId));
            if (idx >= 0) courtQueue[idx].status = 'done';

            setTimeout(() => goToNextMatch(), 350);
        })
        .catch(err => {
            showToast('Gagal menyelesaikan partai: ' + err.message, 'error');
        });
}

        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            if (!container) return;
            const toast = document.createElement('div');
            toast.className = `px-4 py-3 rounded-xl text-xs font-bold text-white shadow-2xl transition border ${type === 'success' ? 'bg-emerald-900/90 border-emerald-600' : 'bg-red-900/90 border-red-600'}`;
            toast.innerHTML = `<span>${type === 'success' ? '✅' : '⚠️'}</span> ${message}`;
            container.appendChild(toast);
            setTimeout(() => toast.remove(), 3500);
        }

        function syncRandoriToTv() {
            if (!isRandoriMode) return;
            const fd = new FormData();
            fd.append('action', 'sync_randori_tv');
            fd.append('court_id', '<?= $court_id_terpilih ?>');
            fd.append('peserta_id', '<?= $peserta_id_terpilih ?>');
            fd.append('skor_merah', document.getElementById('input_skor_merah')?.value || 0);
            fd.append('skor_putih', document.getElementById('input_skor_putih')?.value || 0);
            fetch('input_penilaian.php', { method: 'POST', body: fd });
        }

        async function publishPemenangKeTV(courtId, pesertaId, pemenang, isRandoriFlag) {
            const fd = new FormData();
            fd.append('action', 'publish_pemenang_tv');
            fd.append('court_id', courtId);
            fd.append('peserta_id', pesertaId);
            fd.append('pemenang', pemenang);
            fd.append('is_randori', isRandoriFlag);

            // V1.3: publish ke server terlebih dahulu. Winner Screen baru dikirim ke TV
            // setelah database memastikan is_published=1. Ini mencegah layar sempat tampil
            // lalu kembali lagi bila request lain masih menyusul.
            try {
                const res = await fetch('input_penilaian.php', {
                    method: 'POST',
                    body: fd,
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (data.status === 'success') {
                    const courtWinnerV502 = Number(data.court_id || courtId || <?= (int)$court_id_terpilih ?>);
                    const pesertaWinnerV502 = Number(data.peserta_id || pesertaId || <?= (int)$peserta_id_terpilih ?>);

                    // Recovery context: paksa Layar TV memiliki snapshot peserta lengkap
                    // walaupun sebelumnya sudah masuk STANDBY.
                    if (data.tv_data && Number(data.tv_data.peserta_id || 0) > 0) {
                        const previewWinnerV502 = Object.assign({}, data.tv_data, {
                            is_published: 1,
                            pemenang: data.pemenang || pemenang,
                            total_nilai_merah: Number(data.total_nilai_merah || 0),
                            total_nilai_putih: Number(data.total_nilai_putih || 0)
                        });

                        sendLiveTvSignal({
                            type: 'MAT_CALL_PREVIEW',
                            court_id: courtWinnerV502,
                            peserta_id: pesertaWinnerV502,
                            data: previewWinnerV502,
                            presentation: { mode: 'team' }
                        });
                    }

                    const winnerSignalV502 = {
                        type: 'TV_WINNER_PUBLISHED',
                        court_id: courtWinnerV502,
                        peserta_id: pesertaWinnerV502,
                        is_published: 1,
                        pemenang: data.pemenang || pemenang,
                        total_nilai_merah: Number(data.total_nilai_merah || 0),
                        total_nilai_putih: Number(data.total_nilai_putih || 0)
                    };

                    sendLiveTvSignal(winnerSignalV502);

                    // Tutup race condition tab/polling.
                    setTimeout(() => sendLiveTvSignal(winnerSignalV502), 250);
                    setTimeout(() => sendLiveTvSignal(winnerSignalV502), 800);

                    showToast(data.message, 'success');
                } else {
                    showToast('Gagal publish: ' + data.message, 'error');
                }
            } catch (err) {
                showToast('Error publish: ' + err, 'error');
            }
        }

        // ==============================================================
        // RANDORI WARNING v1
        // Peringatan tercatat, tampil realtime, tetapi TIDAK mengubah skor.
        // ==============================================================
        // Key legacy tetap dipakai untuk kompatibilitas database/TV,
        // tetapi operator hanya melihat satu jenis: PERINGATAN.
        const randoriWarningLabels = {
            MUNDUR: 'PERINGATAN',
            MUTER: 'PERINGATAN',
            MENYERANG_DI_LUAR_DO: 'PERINGATAN'
        };
        let randoriWarningState = <?= json_encode($randori_warning_summary, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
        const randoriWarningPending = new Set();

        function totalPeringatanSudut(sudut) {
            const s = randoriWarningState[sudut] || {};
            return Object.values(s).reduce((n, v) => n + (parseInt(v, 10) || 0), 0);
        }

        function renderRandoriWarning(sudut) {
            const total = totalPeringatanSudut(sudut);
            const count = document.getElementById(`warning-count-${sudut}-total`);
            if (count) count.textContent = total > 0 ? `(${total})` : '';

            const summary = document.getElementById(`warning-summary-${sudut}`);
            if (summary) summary.textContent = total > 0 ? `Peringatan (${total})` : 'Belum ada peringatan.';

            const undo = document.getElementById(`btn-undo-warning-${sudut}`);
            if (undo) undo.disabled = total <= 0;
        }

        function renderSemuaRandoriWarning() {
            renderRandoriWarning('merah');
            renderRandoriWarning('putih');
        }

        // TV PRESENTATION FIX:
        // database tetap menyimpan key legacy, tetapi payload realtime ke TV
        // selalu memakai istilah generik PERINGATAN.
        function warningLastUntukTv(last) {
            if (!last || typeof last !== 'object') return last || null;
            const legacy = String(last.jenis || last.legacy_jenis || '').toUpperCase();
            return Object.assign({}, last, {
                legacy_jenis: legacy,
                jenis: 'PERINGATAN',
                label: 'PERINGATAN'
            });
        }

        async function tambahPeringatanRandori(sudut, jenis) {
            sudut = sudut === 'putih' ? 'putih' : 'merah';
            jenis = String(jenis || '').toUpperCase();
            if (!randoriWarningLabels[jenis]) return;

            const lockKey = `${sudut}|${jenis}`;
            if (randoriWarningPending.has(lockKey)) return;
            randoriWarningPending.add(lockKey);

            try {
                const fd = new FormData();
                fd.append('action', 'save_randori_warning');
                fd.append('court_id', '<?= (int)$court_id_terpilih ?>');
                fd.append('kelas_id', '<?= (int)$kelas_id_terpilih ?>');
                fd.append('peserta_id', '<?= (int)$peserta_id_terpilih ?>');
                fd.append('sudut', sudut);
                fd.append('jenis', jenis);

                const res = await fetch('input_penilaian.php', { method: 'POST', body: fd, cache: 'no-store' });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Gagal menyimpan peringatan.');

                randoriWarningState = data.warnings || randoriWarningState;
                renderSemuaRandoriWarning();
                if (typeof showToast === 'function') showToast(data.message, 'error');

                // Instan untuk TV browser/origin yang sama; snapshot DB menjadi fallback perangkat lain.
                if (typeof sendLiveTvSignal === 'function') {
                    sendLiveTvSignal({
                        type: 'TV_RANDORI_WARNING',
                        warnings: randoriWarningState,
                        last: warningLastUntukTv(data.last || null),
                        display_label: 'PERINGATAN'
                    });
                }
            } catch (err) {
                if (typeof showToast === 'function') showToast(err.message || String(err), 'error');
            } finally {
                window.setTimeout(() => randoriWarningPending.delete(lockKey), 350);
            }
        }

        async function batalkanPeringatanTerakhirRandori(sudut) {
            sudut = sudut === 'putih' ? 'putih' : 'merah';
            const lockKey = `${sudut}|UNDO`;
            if (randoriWarningPending.has(lockKey)) return;
            randoriWarningPending.add(lockKey);

            try {
                const fd = new FormData();
                fd.append('action', 'undo_randori_warning');
                fd.append('court_id', '<?= (int)$court_id_terpilih ?>');
                fd.append('peserta_id', '<?= (int)$peserta_id_terpilih ?>');
                fd.append('sudut', sudut);

                const res = await fetch('input_penilaian.php', { method: 'POST', body: fd, cache: 'no-store' });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Gagal membatalkan peringatan.');

                randoriWarningState = data.warnings || randoriWarningState;
                renderSemuaRandoriWarning();
                if (typeof showToast === 'function') showToast(data.message, 'success');
                if (typeof sendLiveTvSignal === 'function') {
                    sendLiveTvSignal({
                        type: 'TV_RANDORI_WARNING',
                        warnings: randoriWarningState,
                        last: data.last || null,
                        undo: true
                    });
                }
            } catch (err) {
                if (typeof showToast === 'function') showToast(err.message || String(err), 'error');
            } finally {
                window.setTimeout(() => randoriWarningPending.delete(lockKey), 350);
            }
        }

        // V50.36 — metadata tampilan saja. Tidak menjadi sumber skor resmi.
        const randoriDetailV5036 = (() => {
            const sides = ['merah', 'putih'];
            const types = {waza: [5,'Waza-ari'], yusei: [5,'Yusei Kachi'], ippon: [10,'Ippon'], batsu5: [5,'Batsu lawan (+5)'], batsu10: [10,'Batsu lawan (+10)']};
            const state = {}, past = {merah: [], putih: []};
            const num = v => Math.max(0, parseInt(v || 0, 10) || 0);
            const score = side => num(document.getElementById('input_skor_'+side)?.value);
            const empty = unknown => ({unknown: num(unknown), counts: {waza:0,yusei:0,ippon:0,batsu5:0,batsu10:0}});
            const clone = a => ({unknown:a.unknown, counts:{...a.counts}});
            const total = a => a.unknown + Object.keys(types).reduce((sum,k) => sum + a.counts[k]*types[k][0],0);
            const valid = a => a && Number.isSafeInteger(a.unknown) && a.unknown >= 0 && a.counts && Object.keys(types).every(k=>Number.isSafeInteger(a.counts[k]) && a.counts[k]>=0);
            const reconcile = (side, value) => {
                if (!valid(state[side]) || total(state[side]) !== value) state[side] = empty(value);
            };
            function render(side) {
                const el = document.getElementById('randori-rincian-text-'+side+'-v5036');
                if (!el) return;
                reconcile(side, score(side));
                const a = state[side];
                const lines = Object.keys(types).filter(k=>a.counts[k]>0).map(k=>a.counts[k]+' × '+types[k][1]);
                if (a.unknown) lines.push(a.unknown+' poin (jenis tidak tercatat)');
                el.textContent = lines.length ? lines.join(' · ') : 'Belum ada poin';
            }
            // Identitas lokal dibatasi origin, path, Court, kelas, partai, atlet dan kontingen.
            function key() {
                const f = document.getElementById('form-penilaian-randori');
                if (!f) return null;
                const data = new FormData(f);
                const ids = ['court_id','kelas_id','peserta_id'].map(k=>String(data.get(k)||''));
                if (ids.some(v=>!/^\d+$/.test(v)||Number(v)<=0)) return null;
                const names = sides.map(side=>{
                    const el = document.getElementById('randori-rincian-'+side+'-v5036');
                    return [el?.dataset.athlete||'', el?.dataset.kontingen||''];
                });
                return 'mk:randori-detail:v5036:'+JSON.stringify([location.pathname,ids,names]);
            }
            function init() {
                if (!document.getElementById('form-penilaian-randori')) return;
                sides.forEach(side=>state[side]=empty(score(side)));
                try {
                    const k=key();
                    const saved=k ? JSON.parse(sessionStorage.getItem(k)||'null') : null;
                    // Jangan menebak jenis poin dari total atau memulihkan data yang berbeda skor.
                    if (saved && sides.every(side=>valid(saved[side]) && total(saved[side])===score(side))) {
                        sides.forEach(side=>state[side]=clone(saved[side]));
                    }
                } catch (_) {}
                sides.forEach(render);
            }
            function push(side, before) {
                reconcile(side,before);
                past[side].push(clone(state[side]));
                if (past[side].length>100) past[side].shift();
            }
            function add(side,before,after,type) {
                push(side,before);
                if (Object.prototype.hasOwnProperty.call(types,type) && after-before===types[type][0]) state[side].counts[type]++;
                else state[side]=empty(after); // aksi tanpa jenis yang dapat dipastikan
                render(side);
            }
            function reset(side,before) { push(side,before); state[side]=empty(0); render(side); }
            function undo(side,value) {
                const previous=past[side].pop();
                state[side]=valid(previous)&&total(previous)===value ? previous : empty(value);
                render(side);
            }
            function snapshot() {
                sides.forEach(side=>reconcile(side,score(side)));
                return {key:key(), merah:clone(state.merah), putih:clone(state.putih)};
            }
            function save(snapshot) {
                if (snapshot?.key) sessionStorage.setItem(snapshot.key,JSON.stringify({merah:snapshot.merah,putih:snapshot.putih}));
            }
            return {init,add,reset,undo,snapshot,save};
        })();
        try { randoriDetailV5036.init(); } catch (_) {} // Tidak boleh mengganggu penilaian.

        // RANDORI SCORE UNDO v1
        // Menyimpan histori aksi nilai di browser selama partai aktif. Setiap tombol poin
        // maupun RESET dapat dikembalikan satu langkah tanpa mengganggu sudut lawan.
        const randoriScoreHistory = { merah: [], putih: [] };

        function updateUndoSkorButton(sudut) {
            const btn = document.getElementById(`btn-undo-score-${sudut}`);
            if (btn) btn.disabled = !(randoriScoreHistory[sudut] && randoriScoreHistory[sudut].length > 0);
        }

        function pushRandoriScoreHistory(sudut, nilaiSebelum) {
            if (!randoriScoreHistory[sudut]) randoriScoreHistory[sudut] = [];
            randoriScoreHistory[sudut].push(Math.max(0, parseInt(nilaiSebelum || 0, 10) || 0));
            // Batasi histori agar browser tetap ringan walau tombol ditekan sangat banyak.
            if (randoriScoreHistory[sudut].length > 100) randoriScoreHistory[sudut].shift();
            updateUndoSkorButton(sudut);
        }

        function tambahSkor(sudut, poin, isBatsu = false, jenisPoinV5036 = null) {
            let targetSudut = sudut;
            if (isBatsu) {
                targetSudut = (sudut === 'merah') ? 'putih' : 'merah';
            }

            const input = document.getElementById(`input_skor_${targetSudut}`);
            const display = document.getElementById(`display_skor_${targetSudut}`);
            if (!input || !display) return;

            const sebelum = Math.max(0, parseInt(input.value || 0, 10) || 0);
            pushRandoriScoreHistory(targetSudut, sebelum);

            let val = sebelum + (parseInt(poin, 10) || 0);
            if (val < 0) val = 0;

            input.value = val;
            display.textContent = val;
            try { randoriDetailV5036.add(targetSudut, sebelum, val, jenisPoinV5036); } catch (_) {}
            syncRandoriToTv();
        }

        function undoSkorRandori(sudut) {
            sudut = sudut === 'putih' ? 'putih' : 'merah';
            const history = randoriScoreHistory[sudut] || [];
            if (history.length <= 0) return;

            const input = document.getElementById(`input_skor_${sudut}`);
            const display = document.getElementById(`display_skor_${sudut}`);
            if (!input || !display) return;

            const nilaiSebelum = Math.max(0, parseInt(history.pop(), 10) || 0);
            input.value = nilaiSebelum;
            display.textContent = nilaiSebelum;
            try { randoriDetailV5036.undo(sudut, nilaiSebelum); } catch (_) {}
            updateUndoSkorButton(sudut);
            syncRandoriToTv();
            if (typeof showToast === 'function') showToast(`Nilai Pita ${sudut === 'merah' ? 'Merah' : 'Putih'} dikembalikan ke ${nilaiSebelum}.`, 'success');
        }

        function resetSkor(sudut) {
            const input = document.getElementById(`input_skor_${sudut}`);
            const display = document.getElementById(`display_skor_${sudut}`);
            if (!input || !display) return;
            const sebelum = Math.max(0, parseInt(input.value || 0, 10) || 0);
            if (sebelum === 0) return;
            pushRandoriScoreHistory(sudut, sebelum);
            input.value = 0;
            display.textContent = 0;
            try { randoriDetailV5036.reset(sudut, sebelum); } catch (_) {}
            syncRandoriToTv();
        }

        function onManualInput() {
            if (isRandoriMode) return;
            isUserTyping = true;
            clearTimeout(typingTimer);
            hitungNilaiEmbu();
            typingTimer = setTimeout(() => { isUserTyping = false; }, 3000);
        }

        const EMBU_FINAL_LOCKED_V39 = <?= $is_sudah_disahkan ? 'true' : 'false' ?>;

        function updateBongkarNilaiButtonsV39() {
            if (isRandoriMode || EMBU_FINAL_LOCKED_V39) return;

            const k = [...document.querySelectorAll('.nilai-komposisi')];
            const t = [...document.querySelectorAll('.nilai-teknik')];

            for (let i = 0; i < Math.max(k.length, t.length); i++) {
                const btn = document.getElementById(`btn-bongkar-juri-${i+1}`);
                if (!btn) continue;

                const hasValue = String(k[i]?.value ?? '').trim() !== ''
                    && String(t[i]?.value ?? '').trim() !== '';

                btn.disabled = !hasValue;
                if (hasValue) {
                    btn.textContent = '↻ BONGKAR NILAI';
                    btn.className = 'mt-2 w-full rounded-lg border border-amber-700/60 bg-amber-950/35 px-2 py-1.5 text-[9px] font-black uppercase tracking-wide text-amber-300 transition hover:bg-amber-600 hover:text-white';
                } else {
                    btn.textContent = 'BELUM ADA NILAI';
                    btn.className = 'mt-2 w-full cursor-not-allowed rounded-lg border border-slate-800 bg-slate-950/40 px-2 py-1.5 text-[9px] font-black uppercase tracking-wide text-slate-600';
                }
            }
        }

        async function bongkarNilaiJuriV39(posisiJuri) {
            posisiJuri = Number(posisiJuri || 0);
            if (posisiJuri <= 0 || EMBU_FINAL_LOCKED_V39) return;

            const namaEl = document.getElementById(`nama-juri-${posisiJuri}`);
            const namaJuri = String(namaEl?.textContent || '').trim();
            const labelJuri = namaJuri && namaJuri !== 'MEMUAT NAMA...'
                ? `JURI ${posisiJuri} — ${namaJuri}`
                : `JURI ${posisiJuri}`;

            let confirmed = true;
            if (typeof Swal !== 'undefined' && Swal.fire) {
                const c = await Swal.fire({
                    icon: 'warning',
                    title: 'BONGKAR NILAI?',
                    html: `<b>${labelJuri}</b><br><br>Nilai Juri ini akan dihapus dari nilai sementara dan perangkat Juri akan dibuka kembali untuk menilai ulang.<br><br><b>Nilai Juri lain tidak berubah.</b>`,
                    showCancelButton: true,
                    confirmButtonText: 'YA, BONGKAR',
                    cancelButtonText: 'BATAL',
                    confirmButtonColor: '#d97706',
                    cancelButtonColor: '#475569',
                    allowOutsideClick: false
                });
                confirmed = !!c.isConfirmed;
            } else {
                confirmed = window.confirm(`Bongkar nilai ${labelJuri}?`);
            }
            if (!confirmed) return;

            const btn = document.getElementById(`btn-bongkar-juri-${posisiJuri}`);
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'MEMBUKA...';
            }

            try {
                const fd = new FormData();
                fd.append('action', 'unlock_embu_judge_score');
                fd.append('court_id', '<?= (int)$court_id_terpilih ?>');
                fd.append('kelas_id', '<?= (int)$kelas_id_terpilih ?>');
                fd.append('peserta_id', '<?= (int)$peserta_id_terpilih ?>');
                fd.append('sudut', '<?= htmlspecialchars($corner_aktif, ENT_QUOTES, 'UTF-8') ?>');
                fd.append('posisi_juri', String(posisiJuri));

                const res = await fetch('input_penilaian.php', {
                    method: 'POST',
                    body: fd,
                    cache: 'no-store',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' }
                });
                const data = await readJsonResponseV41(res, 'Bongkar Nilai');

                if (!res.ok || !data || data.status !== 'success' || data.verified_deleted !== true) {
                    throw new Error(data?.message || `Bongkar tidak terverifikasi (HTTP ${res.status})`);
                }

                // V46: server sudah memverifikasi row database benar-benar hilang.
                // Baru setelah itu UI dikosongkan.
                if (typeof liveScoreLastSignatureV44 !== 'undefined') {
                    liveScoreLastSignatureV44 = '';
                }
                if (typeof liveScoreLastSignatureV45 !== 'undefined') {
                    liveScoreLastSignatureV45 = '';
                }

                // Kosongkan hanya slot Juri yang dibongkar.
                const k = [...document.querySelectorAll('.nilai-komposisi')];
                const t = [...document.querySelectorAll('.nilai-teknik')];
                const idx = posisiJuri - 1;
                if (k[idx]) k[idx].value = '';
                if (t[idx]) t[idx].value = '';

                const subtotal = document.getElementById(`subtotal-juri-${posisiJuri}`);
                if (subtotal) {
                    subtotal.textContent = 'MENUNGGU';
                    subtotal.classList.remove('line-through','text-red-400','opacity-60');
                    subtotal.classList.add('text-amber-300');
                }

                const card = document.getElementById(`card-juri-${posisiJuri}`);
                if (card) {
                    card.classList.add('ring-2','ring-amber-500/70','bg-amber-950/20');
                    setTimeout(() => card.classList.remove('ring-2','ring-amber-500/70','bg-amber-950/20'), 1800);
                }

                // V41: hitung ulang UI TANPA menulis placeholder kembali.
                // Server harus benar-benar kosong agar Dashboard Juri membaca exists=false
                // dan membuka form penilaian ulang.
                hitungNilaiEmbu(false);
                updateBongkarNilaiButtonsV39();

                if (typeof showToast === 'function') {
                    showToast(data.message, 'success');
                }

                // Pastikan kartu membaca ulang keadaan server SETELAH DELETE.
                if (typeof fetchLiveScores === 'function') {
                    window.setTimeout(() => fetchLiveScores(), 80);
                    window.setTimeout(() => fetchLiveScores(), 450);
                }

                if (typeof Swal !== 'undefined' && Swal.fire) {
                    await Swal.fire({
                        icon: 'success',
                        title: 'NILAI BERHASIL DIBONGKAR',
                        html: `<b>${labelJuri}</b><br><br>Nilai telah dihapus dari server dan kartu kembali MENUNGGU.<br>Perangkat Juri akan otomatis membuka form penilaian ulang selama partai ini masih aktif.`,
                        timer: 1900,
                        showConfirmButton: false
                    });
                }
            } catch (err) {
                const msgV46 = 'Gagal bongkar nilai: ' + String(err?.message || err || '');
                if (typeof showToast === 'function') {
                    showToast(msgV46, 'error');
                }
                if (typeof Swal !== 'undefined' && Swal.fire) {
                    await Swal.fire({
                        icon: 'error',
                        title: 'BONGKAR NILAI GAGAL',
                        text: msgV46,
                        confirmButtonText: 'TUTUP',
                        confirmButtonColor: '#dc2626'
                    });
                }
            } finally {
                updateBongkarNilaiButtonsV39();
            }
        }

        let liveScoreFetchBusyV45 = false;
        let liveScoreLastSignatureV45 = '';
        let liveScoreErrorCountV45 = 0;
        let liveScoreContextWarnedV45 = false;

        async function fetchLiveScores() {
            // V50.4: polling tetap jalan walau Panitera mengetik di field lain.
            if (isRandoriMode || liveScoreFetchBusyV45) return;
            liveScoreFetchBusyV45 = true;

            try {
                // V50.12: gunakan pathname halaman aktif agar aman bila MassKenshi
                // dipasang di subfolder/domain clone yang berbeda.
                const liveUrlV512 = new URL(window.location.href);
                liveUrlV512.hash = '';
                liveUrlV512.search = '';
                liveUrlV512.searchParams.set('action', 'get_live_judge_rows_v45');
                liveUrlV512.searchParams.set('court_id', '<?= (int)$court_id_terpilih ?>');
                liveUrlV512.searchParams.set('peserta_id', '<?= (int)$peserta_id_terpilih ?>');
                liveUrlV512.searchParams.set('sudut', '<?= htmlspecialchars((string)$corner_aktif, ENT_QUOTES, "UTF-8") ?>');
                liveUrlV512.searchParams.set('_', String(Date.now()));

                const res = await fetch(liveUrlV512.toString(), {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Cache-Control': 'no-cache'
                    }
                });

                const data = (typeof readJsonResponseV41 === 'function')
                    ? await readJsonResponseV41(res, 'Live Nilai Juri')
                    : await res.json();

                if (!res.ok || !data || data.status !== 'success') {
                    throw new Error(data?.message || `HTTP ${res.status}`);
                }

                liveScoreErrorCountV45 = 0;
                // V50.32: heartbeat polling utama. Bridge V50.13 hanya fetch bila
                // heartbeat ini stale, sehingga realtime tetap punya fallback tanpa double polling.
                window.__mkInputPrimaryLiveLastOkV5032 = Date.now();

                // Jangan diam bila URL Input Penilaian tidak sama dengan peserta yang
                // sedang aktif pada session_matras. Ini biasanya berarti operator belum
                // menekan PANGGIL setelah pindah baris.
                if (data.context_match === false && !liveScoreContextWarnedV45) {
                    liveScoreContextWarnedV45 = true;
                    if (typeof showToast === 'function') {
                        showToast(
                            `Konteks Matras berbeda: halaman ini Partai #<?= (int)$peserta_id_terpilih ?>, `
                            + `sedangkan session aktif Partai #${Number(data.active_peserta_id || 0)}. `
                            + `Klik PANGGIL PESERTA KE MATRAS pada partai ini.`,
                            'error'
                        );
                    }
                } else if (data.context_match !== false) {
                    liveScoreContextWarnedV45 = false;
                }

                const rows = Array.isArray(data.rows) ? data.rows : [];
                const kompoInputs = [...document.querySelectorAll('.nilai-komposisi')];
                const teknikInputs = [...document.querySelectorAll('.nilai-teknik')];
                const serverMap = {};

                rows.forEach(r => {
                    const pos = Number(r?.posisi_juri || 0);
                    if (pos >= 1 && pos <= <?= (int)$jumlah_wasit_aktif ?>) {
                        serverMap[pos] = {
                            k: Number(r?.k),
                            t: Number(r?.t)
                        };
                    }
                });

                const signature = JSON.stringify(
                    Object.keys(serverMap)
                        .sort((a,b)=>Number(a)-Number(b))
                        .map(k=>[Number(k),serverMap[k].k,serverMap[k].t])
                );

                let changed = false;

                for (let i=0; i<<?= (int)$jumlah_wasit_aktif ?>; i++) {
                    const pos = i+1;
                    const server = serverMap[pos];
                    const kInput = kompoInputs[i];
                    const tInput = teknikInputs[i];
                    if (!kInput || !tInput) continue;

                    // V50.4: lindungi hanya slot yang sedang benar-benar diedit.
                    // Nilai Juri lain tetap masuk realtime.
                    const sedangDieditPanitera =
                        document.activeElement === kInput ||
                        document.activeElement === tInput;

                    if (sedangDieditPanitera) continue;

                    const localHasValue =
                        String(kInput.value ?? '').trim() !== '' ||
                        String(tInput.value ?? '').trim() !== '';

                    // V47 AUTHORITATIVE DELETE:
                    // Bila server TIDAK lagi memiliki row Juri (mis. setelah BONGKAR),
                    // UI wajib ikut kosong. Inilah yang sebelumnya membuat tombol
                    // terlihat seperti tidak bekerja.
                    if (!server) {
                        if (localHasValue) {
                            kInput.value = '';
                            tInput.value = '';
                            changed = true;

                            const subtotal = document.getElementById(`subtotal-juri-${pos}`);
                            if (subtotal) {
                                subtotal.textContent = 'MENUNGGU';
                                subtotal.classList.remove(
                                    'line-through','decoration-red-500',
                                    'opacity-40','opacity-60','text-red-400'
                                );
                                subtotal.classList.add('text-emerald-400');
                            }

                            const card = document.getElementById(`card-juri-${pos}`);
                            if (card) {
                                card.classList.add(
                                    'ring-2','ring-amber-500/70','bg-amber-950/25'
                                );
                                setTimeout(() => card.classList.remove(
                                    'ring-2','ring-amber-500/70','bg-amber-950/25'
                                ), 1200);
                            }
                        }
                        continue;
                    }

                    if (!Number.isFinite(server.k) || !Number.isFinite(server.t)) continue;

                    const localK = kInput.value === '' ? NaN : Number(kInput.value);
                    const localT = tInput.value === '' ? NaN : Number(tInput.value);

                    if (!Number.isFinite(localK) || !Number.isFinite(localT)
                        || Math.abs(localK-server.k)>0.001
                        || Math.abs(localT-server.t)>0.001) {
                        kInput.value = String(server.k);
                        tInput.value = String(server.t);
                        changed = true;

                        const card = document.getElementById(`card-juri-${pos}`);
                        if (card) {
                            card.classList.add('ring-2','ring-emerald-500/70','bg-emerald-950/25');
                            setTimeout(()=>card.classList.remove('ring-2','ring-emerald-500/70','bg-emerald-950/25'),1200);
                        }
                    }
                }

                if (changed || signature !== liveScoreLastSignatureV45) {
                    liveScoreLastSignatureV45 = signature;
                    // UI only. Nilai live tidak boleh ditulis balik oleh polling Panitera.
                    hitungNilaiEmbu(false);
                    updateBongkarNilaiButtonsV39();
                }
            } catch (err) {
                liveScoreErrorCountV45++;
                console.error('DIRECT Live judge score error:', err);

                // Jangan spam operator; baru tampilkan bila gagal berulang.
                if (liveScoreErrorCountV45 === 3 && typeof showToast === 'function') {
                    showToast('LIVE JURI gagal membaca server: ' + String(err?.message || err || ''), 'error');
                }
            } finally {
                liveScoreFetchBusyV45 = false;
            }
        }

        function triggerSaveTempEmbu() {
            const form = document.getElementById('form-penilaian-embu');
            if (!form) return;
            const formData = new FormData(form);
            formData.set('action', 'save_temp_embu');
            fetch('input_penilaian.php', {
                method: 'POST',
                body: formData,
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).catch(err => console.error('save_temp_embu gagal:', err));
        }

        function hitungNilaiEmbu(saveTemp = true) {
            if (isRandoriMode) return;
            const k = [...document.querySelectorAll('.nilai-komposisi')];
            const t = [...document.querySelectorAll('.nilai-teknik')];
            const statuses = [...document.querySelectorAll('.subtotal-juri')];

            let allFilled = k.length > 0;
            const terisi = [];

            for (let i = 0; i < k.length; i++) {
                if (statuses[i]) {
                    statuses[i].classList.remove('line-through', 'decoration-red-500', 'opacity-40', 'text-red-400', 'text-emerald-400');
                    statuses[i].classList.add('text-emerald-400');
                }
                const rawK = k[i]?.value ?? '';
                const rawT = t[i]?.value ?? '';
                if (rawK === '' || rawT === '') allFilled = false;

                const nilaiK = parseFloat(rawK || 0); // K = total 10 komponen
                if (statuses[i]) statuses[i].textContent = (rawK !== '' || rawT !== '') ? 'DIPAKAI' : 'MENUNGGU';
                if (rawK !== '' || rawT !== '') terisi.push({ index: i, k: nilaiK });
            }

            if (saveTemp) triggerSaveTempEmbu();

            const btn = document.getElementById('btn-simpan-nilai');
            if (btn) {
                // V37: nilai lengkap saja belum cukup. Warning Embu yang belum
                // diputuskan selalu mengalahkan kondisi allFilled.
                if (typeof embuWarningGateV37 !== 'undefined' && (embuWarningGateV37.pending || embuWarningGateV37.checking)) {
                    renderEmbuWarningGateV37();
                } else {
                    btn.disabled = !allFilled;
                    if (allFilled) btn.className = 'embu-sahkan w-full bg-blue-600 hover:bg-blue-500 text-white font-black text-[11px] px-6 rounded-xl uppercase cursor-pointer';
                    else btn.className = 'embu-sahkan w-full bg-[#1e293b] text-slate-500 font-black text-[11px] px-6 rounded-xl uppercase cursor-not-allowed';
                }
            }

            // Nilai resmi = jumlah 3 K tengah. T tidak pernah ditambahkan ke K.
            let nilaiMurni = 0;
            if (terisi.length === 5) {
                const urut = [...terisi].sort((a, b) => (a.k - b.k) || (a.index - b.index));
                urut.slice(1, 4).forEach(x => nilaiMurni += x.k);
                [urut[0].index, urut[4].index].forEach(idx => {
                    if (statuses[idx]) {
                        statuses[idx].textContent = 'DICORET';
                        statuses[idx].classList.remove('text-emerald-400');
                        statuses[idx].classList.add('text-red-400', 'opacity-60');
                    }
                });
            } else {
                terisi.forEach(x => nilaiMurni += x.k);
            }

            const denda = parseFloat(document.getElementById('denda')?.value || 0);
            const akhir = Math.max(0, nilaiMurni - denda);
            document.getElementById('total-preview').textContent = akhir.toFixed(2);
            updateBongkarNilaiButtonsV39();
        }

        async function simpanRandoriScore(e) {
    e.preventDefault();
    if (!ensureCurrentGameReady()) return;
    const form = e.target;
    let detailSnapshotV5036 = null;
    try { detailSnapshotV5036 = randoriDetailV5036.snapshot(); } catch (_) {}
    try {
        const res = await fetch('input_penilaian.php', { method: 'POST', body: new FormData(form) });
        const data = await res.json();
        if (data.status === 'success') {
            try { randoriDetailV5036.save(detailSnapshotV5036); } catch (_) {}
            showToast(data.message, 'success');
            notifyDrawingScoreUpdated(<?= (int)$kelas_id_terpilih ?>);
            // MENGUNCI HALAMAN AGAR BANNER MUNCUL
            setTimeout(() => { 
                triggerSyncAndRedirect(`input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $kelas_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?>`); 
            }, 800);
        } else {
            showToast('Gagal: ' + data.message, 'error');
        }
    } catch (err) { 
        showToast('Error simpan score: ' + err, 'error'); 
    }
}

        async function publishEmbuRankingV49() {
            const btn=document.getElementById('btn-publish-embu-ranking-v49');
            if(!btn)return;
            let ok=window.confirm('Publish peringkat/hasil akhir ke Layar TV?');
            if(typeof Swal!=='undefined'&&Swal.fire){
                const c=await Swal.fire({icon:'question',title:'PUBLISH KE LAYAR TV?',
                    text:'Peringkat/hasil akhir stage ini akan ditampilkan pada Layar TV.',
                    showCancelButton:true,confirmButtonText:'YA, PUBLISH',cancelButtonText:'BATAL',
                    confirmButtonColor:'#d97706'});
                ok=!!c.isConfirmed;
            }
            if(!ok)return;
            const old=btn.textContent;btn.disabled=true;btn.textContent='MEM-PUBLISH...';
            try{
                const fd=new FormData();
                fd.append('action','publish_embu_ranking_v49');
                fd.append('court_id','<?= (int)$court_id_terpilih ?>');
                fd.append('kelas_id','<?= (int)$kelas_id_terpilih ?>');
                fd.append('peserta_id','<?= (int)$peserta_id_terpilih ?>');
                const res=await fetch('input_penilaian.php',{method:'POST',body:fd,cache:'no-store',credentials:'same-origin',headers:{'Accept':'application/json'}});
                const data=typeof readJsonResponseV41==='function'?await readJsonResponseV41(res,'Publish Peringkat'):await res.json();
                if(!res.ok||!data||data.status!=='success')throw new Error(data?.message||`HTTP ${res.status}`);
                btn.textContent='✅ SUDAH DIPUBLISH';
                btn.className='bg-emerald-600 text-white font-black text-xs py-3 px-6 rounded-xl uppercase tracking-wider cursor-default shadow-lg';
                if(typeof showToast==='function')showToast(data.message,'success');
                try{
                    const bc=new BroadcastChannel('masskenshi_tv_rank_v49');
                    bc.postMessage({type:'RANK_PUBLISHED',court_id:<?= (int)$court_id_terpilih ?>,ts:Date.now()});
                    bc.close();
                }catch(e){}
            }catch(err){
                btn.disabled=false;btn.textContent=old;
                if(typeof showToast==='function')showToast('Publish gagal: '+String(err?.message||err||''),'error');
            }
        }

        async function simpanNilaiEmbu(e) {
    e.preventDefault();
    if (!ensureCurrentGameReady()) return;

    // V37: cek ulang tepat sebelum SAHKAN untuk menutup race antara
    // warning lintas-perangkat dan klik operator.
    if (!isRandoriMode) {
        const warningMasihPending = await checkEmbuWarningPendingV37(true);
        if (warningMasihPending) {
            if (typeof Swal !== 'undefined' && Swal.fire) {
                await Swal.fire({
                    icon: 'warning',
                    title: 'PERINGATAN BELUM SELESAI',
                    text: 'Nilai belum boleh disahkan. Selesaikan keputusan peringatan Wasit terlebih dahulu.',
                    confirmButtonText: 'SELESAIKAN PERINGATAN',
                    confirmButtonColor: '#dc2626',
                    allowOutsideClick: false
                });
            } else if (typeof showToast === 'function') {
                showToast('Nilai belum boleh disahkan. Selesaikan peringatan Wasit terlebih dahulu.', 'error');
            }
            const modal = document.getElementById('modalPelanggaran');
            if (modal) modal.classList.remove('hidden');
            return;
        }
    }

    const form = e.target;
    try {
        const res = await fetch('input_penilaian.php', { method: 'POST', body: new FormData(form) });
        const data = await res.json();
        if (data.status === 'success') {
            const totalResmi = Number(data.total || 0);
            showToast(data.message + ' Total: ' + totalResmi.toFixed(2), 'success');

            // Nilai resmi ditayangkan; jangan membuka VAR/video dan jangan publish winner.
            notifyLiveTvFinalScore(data);
            notifyDrawingScoreUpdated(<?= (int)$kelas_id_terpilih ?>);

            const resultBox = document.getElementById('hasil-nilai-embu-live');
            const resultTotal = document.getElementById('hasil-nilai-embu-total');
            if (resultTotal) resultTotal.textContent = totalResmi.toFixed(2);
            if (resultBox) resultBox.classList.remove('hidden');

            const rankBtnV49=document.getElementById('btn-publish-embu-ranking-v49');
            if(rankBtnV49)rankBtnV49.classList.remove('hidden');

            const btn = document.getElementById('btn-simpan-nilai');
            if (btn) {
                btn.disabled = true;
                btn.textContent = '✅ NILAI DISAHKAN · ' + totalResmi.toFixed(2);
                btn.className = 'embu-sahkan w-full bg-emerald-700 text-white font-black text-[11px] px-6 rounded-xl uppercase cursor-default';
            }

            <?php if ($is_two_corner_embu && $corner_aktif === 'merah'): ?>
                // Hanya Double Eliminasi Embu authoritative yang mempunyai sudut kedua.
                setTimeout(() => {
                    triggerSyncAndRedirect(`input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $kelas_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?>&corner=putih`);
                }, 1200);
            <?php else: ?>
                // V34: tetap di halaman hasil. Operator menutup partai secara eksplisit
                // dengan tombol SELESAI PARTAI & LANJUT agar TV tidak kembali ke standby/video.
            <?php endif; ?>
        } else {
            showToast('Gagal: ' + data.message, 'error');
        }
    } catch (err) {
        showToast('Error simpan nilai: ' + err, 'error');
    }
}

        async function readJsonResponseV41(res, label = 'Request') {
            const text = await res.text();
            const clean = String(text || '').replace(/^\uFEFF/, '').trim();

            if (!clean) {
                throw new Error(`${label}: server tidak mengirim response.`);
            }

            let data = null;
            try {
                data = JSON.parse(clean);
            } catch (e) {
                const preview = clean
                    .replace(/\s+/g, ' ')
                    .slice(0, 180);

                if (clean.startsWith('<')) {
                    throw new Error(
                        `${label}: server mengirim halaman HTML, bukan JSON. ` +
                        `Kemungkinan sesi/login berubah atau terjadi error PHP. ` +
                        `Response: ${preview}`
                    );
                }

                throw new Error(`${label}: response server bukan JSON valid. Response: ${preview}`);
            }

            return data;
        }

        // ==============================================================
        // V33 NAMA JURI REALTIME PADA KARTU PENILAIAN
        // Sumber authoritative sama dengan Panel Koordinator: wasit_panel_assignment.
        // ==============================================================
        // V43: state sudah diinisialisasi di awal script.
        namaJuriKartuBusy = false;
        namaJuriKartuSignature = '';
        namaJuriKartuTimer = null;

        function applyNamaJuriKeKartu(rows) {
            const panel = Array.isArray(rows) ? rows : [];
            const normalized = [];

            for (let pos = 1; pos <= 5; pos++) {
                const row = panel.find(r => Number(r && r.posisi || 0) === pos) || {};
                const nama = String(row.nama || '').trim();
                const pendingNama = String(row.pending_nama || '').trim();
                normalized.push([pos, nama, pendingNama]);

                const el = document.getElementById('nama-juri-' + pos);
                if (!el) continue;

                if (nama) {
                    el.textContent = nama;
                    el.title = nama;
                    el.className = 'nama-juri-kartu mb-2 mt-0.5 min-h-[16px] max-w-full truncate px-1 text-[9px] font-black uppercase tracking-wide text-white';
                } else if (pendingNama) {
                    el.textContent = pendingNama + ' · MENUNGGU AKTIF';
                    el.title = 'Wasit sudah dipilih Koordinator tetapi masih berstatus berikutnya/pending';
                    el.className = 'nama-juri-kartu mb-2 mt-0.5 min-h-[16px] max-w-full truncate px-1 text-[9px] font-black uppercase tracking-wide text-amber-300';
                } else {
                    el.textContent = 'BELUM DITUGASKAN';
                    el.title = 'Belum ada penugasan aktif dari Koordinator Wasit';
                    el.className = 'nama-juri-kartu mb-2 mt-0.5 min-h-[16px] max-w-full truncate px-1 text-[9px] font-black uppercase tracking-wide text-amber-400';
                }
            }

            namaJuriKartuSignature = JSON.stringify(normalized);
        }

        async function syncNamaJuriPadaKartu(force = false) {
            if (window.namaJuriKartuBusy === true || namaJuriKartuBusy === true) return;
            if (!force && document.hidden) return;
            if (!document.querySelector('.nama-juri-kartu')) return;

            namaJuriKartuBusy = true;
            window.namaJuriKartuBusy = true;
            try {
                const url = new URL('input_penilaian.php', window.location.href);
                url.searchParams.set('action', 'get_panel_wasit_aktif');
                url.searchParams.set('court_id', '<?= (int)$court_id_terpilih ?>');
                url.searchParams.set('_', Date.now());

                const res = await fetch(url.toString(), {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                const data = await readJsonResponseV41(res, 'Sinkron Nama Juri');
                if (!data || data.status !== 'success' || !Array.isArray(data.panel)) return;

                const nextSig = JSON.stringify(data.panel.map(row => [
                    Number(row.posisi || 0),
                    String(row.nama || '').trim(),
                    String(row.pending_nama || '').trim()
                ]));

                if (force || nextSig !== namaJuriKartuSignature) {
                    applyNamaJuriKeKartu(data.panel);
                }
            } catch (e) {
                // Jangan mengganggu penilaian bila sinkron nama Juri sedang gagal jaringan.
            } finally {
                namaJuriKartuBusy = false;
                window.namaJuriKartuBusy = false;
            }
        }

        // Sinkron awal + realtime ringan. Hanya aktif saat tab terlihat.
        syncNamaJuriPadaKartu(true);
        namaJuriKartuTimer = window.setInterval(() => syncNamaJuriPadaKartu(false), 5000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) syncNamaJuriPadaKartu(true);
        });
        window.addEventListener('focus', () => syncNamaJuriPadaKartu(true));

        // ==============================================================
        // PANEL WASIT PANITERA V1 - READ ONLY
        // ==============================================================
        // V43: state sudah diinisialisasi di awal script.
        panelWasitPaniteraLoading = false;

        function escapePanelWasitHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function renderPanelWasitPaniteraSnapshotV40(data) {
            const loading = document.getElementById('panelWasitPaniteraLoading');
            const list = document.getElementById('panelWasitPaniteraList');
            const warn = document.getElementById('panelWasitPaniteraWarning');
            const courtTitle = document.getElementById('panelWasitPaniteraCourt');
            const partaiInfo = document.getElementById('panelWasitPaniteraPartai');

            if (!data || !Array.isArray(data.panel)) return false;

            if (courtTitle) {
                courtTitle.textContent = `COURT ${Number(data.court_id || <?= (int)$court_id_terpilih ?>)} · MATRAS ${String(data.matras || '-')}`;
            }

            if (partaiInfo) {
                const gameLabel = <?= json_encode((string)($active_game_label ?? 'Partai Aktif'), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
                const kategori = <?= json_encode((string)($kategori_aktif['nama'] ?? ''), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
                partaiInfo.textContent = `${gameLabel}${kategori ? ' · ' + kategori : ''}`;
            }

            const jumlahJuri = Math.max(0, parseInt(data.jumlah_juri, 10) || 0);
            const isRandoriPanel = (data.is_randori === true || Number(data.is_randori || 0) === 1);

            // V50.1: pertahanan UI.
            // EMBU hanya 3/5 sesuai setting; RANDORI hanya sebanyak assignment aktif
            // yang dikirim endpoint. Tidak boleh membuat W4/W5 palsu.
            const rows = Array.isArray(data.panel)
                ? data.panel.slice(0, jumlahJuri > 0 ? jumlahJuri : data.panel.length)
                : [];

            applyNamaJuriKeKartu(rows);

            const guideCopy = document.getElementById('panelWasitPaniteraGuideCopy');
            if (guideCopy) {
                guideCopy.textContent = isRandoriPanel
                    ? `Bacakan ${jumlahJuri} nama Wasit yang aktif untuk partai Randori ini sesuai urutan di atas.`
                    : `Bacakan nama Juri Embu sesuai konfigurasi ${jumlahJuri} Juri aktif dan urutan di atas.`;
            }

            const html = rows.map(function(row) {
                const pos = parseInt(row.posisi, 10) || 0;
                const nama = String(row.nama || '').trim();
                const pendingNama = String(row.pending_nama || '').trim();
                const ready = nama !== '';
                const tingkatan = String((ready ? row.tingkatan : row.pending_tingkatan) || '').trim();
                const displayNama = ready
                    ? nama
                    : (pendingNama ? pendingNama + ' · MENUNGGU AKTIF' : 'BELUM DITUGASKAN');

                return `
                    <div class="panel-wasit-row rounded-xl border ${ready ? 'border-emerald-800/60 bg-emerald-950/15' : 'border-amber-800/50 bg-amber-950/15'} px-3 py-3">
                        <div class="panel-wasit-slot flex h-11 w-12 shrink-0 items-center justify-center rounded-xl border ${ready ? 'border-emerald-700 bg-emerald-950/50 text-emerald-300' : 'border-amber-700 bg-amber-950/50 text-amber-300'} text-xs font-black">
                            W${pos}
                        </div>
                        <div class="min-w-0">
                            <div class="text-[9px] font-black uppercase tracking-[0.15em] text-slate-500">JURI ${pos}</div>
                            <div class="panel-wasit-name mt-0.5 text-sm font-black uppercase ${ready ? 'text-white' : 'text-amber-300'}">
                                ${escapePanelWasitHtml(displayNama)}
                            </div>
                            ${ready || pendingNama ? `<div class="mt-1 text-[11px] font-bold text-slate-400">Tingkatan: ${escapePanelWasitHtml(tingkatan || 'Belum tercatat')}</div>` : ''}
                        </div>
                        <div class="text-center text-lg">${ready ? '✓' : '!'}</div>
                    </div>
                `;
            }).join('');

            if (loading) loading.classList.add('hidden');
            if (list) {
                list.innerHTML = html || '<div class="text-center text-xs text-slate-500">Belum ada data panel.</div>';
                list.classList.remove('hidden');
            }

            const lengkap = (data.lengkap === true || data.panel_lengkap === true);
            if (warn) {
                if (isRandoriPanel) {
                    warn.classList.toggle('hidden', rows.length > 0);
                    if (rows.length === 0) {
                        warn.textContent = '⚠ Belum ada Wasit aktif untuk partai Randori ini. Hubungi Koordinator/Arbitrase.';
                    }
                } else {
                    warn.classList.toggle('hidden', lengkap);
                    if (!lengkap) {
                        warn.textContent = `⚠ Panel Embu belum lengkap. Diperlukan ${jumlahJuri} Juri aktif sesuai pengaturan.`;
                    }
                }
            }

            return true;
        }

        async function openPanelWasitPanitera(autoOpen = false, snapshotData = null) {
            const modal = document.getElementById('modalPanelWasitPanitera');
            const loading = document.getElementById('panelWasitPaniteraLoading');
            const list = document.getElementById('panelWasitPaniteraList');
            const warn = document.getElementById('panelWasitPaniteraWarning');
            const courtTitle = document.getElementById('panelWasitPaniteraCourt');
            const partaiInfo = document.getElementById('panelWasitPaniteraPartai');

            if (!modal || panelWasitPaniteraLoading === true) return;

            modal.classList.remove('hidden');
            modal.classList.add('flex');

            if (snapshotData && Array.isArray(snapshotData.panel)) {
                if (loading) loading.classList.add('hidden');
                renderPanelWasitPaniteraSnapshotV40(snapshotData);
                return;
            }

            if (loading) {
                loading.classList.remove('hidden');
                loading.textContent = 'Memuat panel wasit aktif...';
            }
            if (list) {
                list.classList.add('hidden');
                list.innerHTML = '';
            }
            if (warn) warn.classList.add('hidden');

            if (partaiInfo) {
                const gameLabel = <?= json_encode((string)($active_game_label ?? 'Partai Aktif'), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
                const kategori = <?= json_encode((string)($kategori_aktif['nama'] ?? ''), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
                partaiInfo.textContent = `${gameLabel}${kategori ? ' · ' + kategori : ''}`;
            }

            panelWasitPaniteraLoading = true;
            try {
                const url = new URL('input_penilaian.php', window.location.href);
                url.searchParams.set('action', 'get_panel_wasit_aktif');
                url.searchParams.set('include_tingkatan', '1');
                url.searchParams.set('court_id', '<?= (int)$court_id_terpilih ?>');
                url.searchParams.set('_', Date.now());

                const res = await fetch(url.toString(), {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                const data = await readJsonResponseV41(res, 'Panel Wasit');
                if (!data || data.status !== 'success') {
                    throw new Error((data && data.message) || 'Panel Wasit tidak dapat dimuat.');
                }

                renderPanelWasitPaniteraSnapshotV40(data);

                if (!Array.isArray(data.panel) || data.panel.length === 0) {
                    const listElV43 = document.getElementById('panelWasitPaniteraList');
                    const warnElV43 = document.getElementById('panelWasitPaniteraWarning');
                    if (listElV43) {
                        listElV43.innerHTML = `
                            <div class="rounded-xl border border-amber-700/50 bg-amber-950/20 px-4 py-4 text-center">
                                <div class="text-xs font-black text-amber-300">BELUM ADA PANEL WASIT AKTIF</div>
                                <div class="mt-1 text-[10px] leading-relaxed text-slate-400">
                                    Koordinator Wasit perlu menyimpan penugasan W1-W3/W5 pada Court ini.
                                </div>
                            </div>`;
                        listElV43.classList.remove('hidden');
                    }
                    if (warnElV43) warnElV43.classList.remove('hidden');
                }

            } catch (err) {
                if (loading) {
                    loading.classList.remove('hidden');
                    loading.textContent = err && err.message ? err.message : 'Gagal memuat Panel Wasit.';
                }
                if (!autoOpen && typeof showToast === 'function') {
                    showToast('Panel Wasit: ' + (err.message || err), 'error');
                }
            } finally {
                panelWasitPaniteraLoading = false;
            }
        }

        function closePanelWasitPanitera() {
            const modal = document.getElementById('modalPanelWasitPanitera');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function panelWasitSudahDibacakan() {
            closePanelWasitPanitera();
            if (typeof showToast === 'function') {
                showToast('✓ Panel Wasit sudah dibacakan.', 'success');
            }
        }

        // UX responsif: klik area backdrop atau tekan Esc untuk menutup.
        document.addEventListener('click', function(e) {
            const modal = document.getElementById('modalPanelWasitPanitera');
            if (modal && e.target === modal && !modal.classList.contains('hidden')) {
                closePanelWasitPanitera();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('modalPanelWasitPanitera');
                if (modal && !modal.classList.contains('hidden')) {
                    closePanelWasitPanitera();
                }
            }
        });

        async function panggilKeMatras() {
            if (!ensureCurrentGameReady()) return;
            // V50.41: tahan preview TV lokal sebelum request jika konflik identitas.
            const drawingIssueV5041 = <?= json_encode((string)($activeMetaV17['drawing_issue'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
            if (drawingIssueV5041) { showGameLocked(drawingIssueV5041 + ' · Gunakan Sinkron Drawing di Input Penilaian.'); return; }

            const fd = new FormData();
            fd.append('action', 'panggil_matras');
            fd.append('court_id', '<?= (int)$court_id_terpilih ?>');
            fd.append('peserta_id', '<?= (int)$peserta_id_terpilih ?>');
            fd.append('kategori', <?= json_encode((string)($kategori_aktif['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('nama', <?= json_encode((string)($active_nama ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('kontingen', <?= json_encode((string)($active_kontingen ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('nama_merah', <?= json_encode((string)($parsed_merah['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('kontingen_merah', <?= json_encode((string)($parsed_merah['kontingen'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('nama_putih', <?= json_encode((string)($parsed_putih['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('kontingen_putih', <?= json_encode((string)($parsed_putih['kontingen'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_1', <?= json_encode((string)($active_foto_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_2', <?= json_encode((string)($active_foto_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_merah_1', <?= json_encode((string)($foto_merah_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_merah_2', <?= json_encode((string)($foto_merah_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_putih_1', <?= json_encode((string)($foto_putih_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_putih_2', <?= json_encode((string)($foto_putih_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('logo_kontingen', <?= json_encode((string)($active_logo ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);

            let phpMerah = <?= is_numeric($data_hasil_embu['total_nilai_merah'] ?? null) ? (float)$data_hasil_embu['total_nilai_merah'] : 0 ?>;
            let phpPutih = <?= is_numeric($data_hasil_embu['total_nilai_putih'] ?? null) ? (float)$data_hasil_embu['total_nilai_putih'] : 0 ?>;
            let finalMerah = isRandoriMode ? (document.getElementById('input_skor_merah') ? parseInt(document.getElementById('input_skor_merah').value || 0) : 0) : phpMerah;
            let finalPutih = isRandoriMode ? (document.getElementById('input_skor_putih') ? parseInt(document.getElementById('input_skor_putih').value || 0) : 0) : phpPutih;

            fd.append('total_nilai_merah', finalMerah);
            fd.append('total_nilai_putih', finalPutih);

            // V34: status pemenang hanya milik Randori.
            // Embu selalu mulai/berjalan sebagai presentasi nilai, bukan winner screen.
            let statusPemenang = isRandoriMode
                ? <?= json_encode((string)(!empty($pemenang_randori_tersimpan) ? $pemenang_randori_tersimpan : ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
                : '';
            fd.append('pemenang', statusPemenang);
            fd.append('active_corner', "<?= $corner_aktif ?>");
            fd.append('is_randori', isRandoriMode ? 1 : 0);
            fd.append('is_beregu', <?= $is_beregu ? 1 : 0 ?>);
            fd.append('is_berpasangan', <?= $is_berpasangan ? 1 : 0 ?>);

            // PREVIEW REALTIME LOKAL: jangan menunggu proses PHP/database selesai hanya untuk
            // menampilkan peserta pada TV yang dibuka di browser/origin yang sama. Server tetap
            // menerima POST di bawah ini sebagai sumber kebenaran dan perangkat lain tetap polling.
            const tvPreviewData = {
                court_id: <?= (int)$court_id_terpilih ?>,
                peserta_id: <?= (int)$peserta_id_terpilih ?>,
                kategori: <?= json_encode((string)($kategori_aktif['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                nama: <?= json_encode((string)($active_nama ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                kontingen: <?= json_encode((string)($active_kontingen ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                nama_merah: <?= json_encode((string)($parsed_merah['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                kontingen_merah: <?= json_encode((string)($parsed_merah['kontingen'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                nama_putih: <?= json_encode((string)($parsed_putih['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                kontingen_putih: <?= json_encode((string)($parsed_putih['kontingen'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_1: <?= json_encode((string)($active_foto_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_2: <?= json_encode((string)($active_foto_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_merah_1: <?= json_encode((string)($foto_merah_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_merah_2: <?= json_encode((string)($foto_merah_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_putih_1: <?= json_encode((string)($foto_putih_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_putih_2: <?= json_encode((string)($foto_putih_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                logo_kontingen: <?= json_encode((string)($active_logo ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                total_nilai_merah: finalMerah,
                total_nilai_putih: finalPutih,
                pemenang: null,
                is_published: 0,
                is_randori: isRandoriMode ? 1 : 0,
                is_beregu: <?= $is_beregu ? 1 : 0 ?>,
                is_berpasangan: <?= $is_berpasangan ? 1 : 0 ?>,
                active_corner: <?= json_encode((string)$corner_aktif, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
            };
            sendLiveTvSignal({
                type: 'MAT_CALL_PREVIEW',
                data: tvPreviewData,
                presentation: {
                    mode: (tvPreviewData.is_beregu === 1 && tvPreviewData.is_randori === 0) ? 'intro' : 'team',
                    peserta_id: tvPreviewData.peserta_id,
                    nama_atlet:'', foto_atlet:'', urutan_atlet:0, total_atlet:0
                }
            });

            try {
                const res = await fetch('input_penilaian.php', {
                    method: 'POST',
                    body: fd,
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                const data = await readJsonResponseV41(res, 'Panggil Peserta');
                if (data.status === 'success') {
                    showToast('📢 ' + data.message, 'success');

                    // V32: kirim ulang preview sesudah server memastikan session_matras
                    // + assignment ACTIVE. Perangkat lain tetap membaca snapshot DB.
                    sendLiveTvSignal({
                        type: 'MAT_CALL_PREVIEW',
                        data: tvPreviewData,
                        presentation: {
                            mode: (tvPreviewData.is_beregu === 1 && tvPreviewData.is_randori === 0) ? 'intro' : 'team',
                            peserta_id: tvPreviewData.peserta_id,
                            nama_atlet:'', foto_atlet:'', urutan_atlet:0, total_atlet:0
                        }
                    });
                    notifyLiveTvMatCall();
                    mkTimerBridgeV1036.emit('claim');

                    if (isRandoriMode) {
                        syncRandoriToTv();

                        // V50.1 RANDORI:
                        // Tidak ada lagi tombol manual PANEL WASIT. Setelah PANGGIL sukses,
                        // daftar Wasit aktif langsung muncul untuk dibacakan Panitera.
                        try {
                            await openPanelWasitPanitera(true);
                        } catch (panelErrV501) {
                            console.error('Daftar Wasit Randori setelah PANGGIL gagal:', panelErrV501);
                            if (typeof showToast === 'function') {
                                showToast(
                                    'Peserta Randori sudah aktif, tetapi daftar Wasit belum dapat dimuat.',
                                    'error'
                                );
                            }
                        }
                    } else {
                        // EMBU: setelah PANGGIL sukses, tampilkan tepat 3/5 Juri sesuai setting.
                        try {
                            await syncNamaJuriPadaKartu(true);
                            await openPanelWasitPanitera(true);
                        } catch (panelErrV43) {
                            console.error('Panel Wasit setelah PANGGIL gagal:', panelErrV43);
                            if (typeof showToast === 'function') {
                                showToast(
                                    'Peserta sudah aktif, tetapi daftar Juri belum dapat dimuat.',
                                    'error'
                                );
                            }
                        }
                    }
                } else {
                    sendLiveTvSignal({ type: 'MAT_CALL_REVERT' });
                    showToast('Gagal memanggil peserta: ' + data.message, 'error');
                }
            } catch (err) { 
                sendLiveTvSignal({ type: 'MAT_CALL_REVERT' });
                showToast('Error memanggil peserta: ' + err, 'error'); 
            }
        }

        function toggleLiveTvState(checkbox) {
            // Selalu arahkan target LIVE TV ke layar_tv.php Court yang benar.
            // Jangan hanya focus() window lama, karena window tersebut bisa saja
            // pernah dinavigasikan ke halaman lain (mis. input_penilaian.php).
            const tvUrl = new URL('layar_tv.php', window.location.href);
            tvUrl.searchParams.set('court_id', '<?= (int)$court_id_terpilih ?>');
            const tvWindowName = `layar_tv_court_<?= (int)$court_id_terpilih ?>`;

            if (checkbox.checked) {
                const openedTv = window.open(tvUrl.toString(), tvWindowName);
                if (openedTv) {
                    tvWindow = openedTv;
                    tvWindow.focus();
                } else {
                    checkbox.checked = false;
                    if (typeof showToast === 'function') {
                        showToast('Popup LIVE TV diblokir browser. Izinkan pop-up untuk membuka layar TV.', 'error');
                    }
                }
            } else {
                if (tvWindow && !tvWindow.closed) tvWindow.close();
                tvWindow = null;
            }
        }

        let mediaStream = null;
        let mediaRecorder = null;
        let recordedChunks = [];
        let recordedBlob = null;

        async function openVarModal() {
            document.getElementById('varModal').classList.remove('hidden');
            resetVarState();
            
            const liveVideo = document.getElementById('varLiveVideo');
            if (liveVideo) liveVideo.classList.remove('hidden');
            const playback = document.getElementById('varVideoPlayback');
            if (playback) playback.classList.add('hidden');

            try {
                mediaStream = await navigator.mediaDevices.getUserMedia({ 
                    video: { facingMode: "environment" }, 
                    audio: true 
                });
                if (liveVideo) liveVideo.srcObject = mediaStream;
                document.getElementById('varInfoStatus').innerText = "Status: Kamera Aktif, Siap Merekam";
                const btnMulai = document.getElementById('btnMulaiRekam');
                btnMulai.disabled = false;
                btnMulai.className = "flex-1 bg-red-600 hover:bg-red-500 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-pointer shadow";
            } catch (err) {
                document.getElementById('varInfoStatus').innerText = "Gagal mengakses kamera / izin diblokir.";
                if (typeof showToast === 'function') showToast('Gagal membuka kamera perangkat.', 'error');
            }
        }

        function closeVarModal() {
            matikanKameraVar();
            document.getElementById('varModal').classList.add('hidden');
        }

        function matikanKameraVar() {
            if (mediaStream) {
                mediaStream.getTracks().forEach(track => track.stop());
                mediaStream = null;
            }
        }

        function resetVarState() {
            recordedChunks = [];
            recordedBlob = null;
            const btnStop = document.getElementById('btnStopRekam');
            btnStop.disabled = true;
            btnStop.className = "flex-1 bg-slate-700 text-slate-400 font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-not-allowed shadow";
            const btnSimpan = document.getElementById('btnSimpanFinal');
            btnSimpan.disabled = true;
            btnSimpan.className = "bg-gray-700 text-gray-400 text-xs font-bold px-4 py-2.5 rounded-xl cursor-not-allowed uppercase";
            document.getElementById('varStatusBadge').classList.add('hidden');
        }

        function mulaiRekamanVar() {
            if (!mediaStream) {
                if (typeof showToast === 'function') showToast('Kamera belum siap.', 'error');
                return;
            }

            recordedChunks = [];
            try {
                mediaRecorder = new MediaRecorder(mediaStream, { mimeType: 'video/webm;codecs=vp9,opus' });
            } catch (e) {
                try {
                    mediaRecorder = new MediaRecorder(mediaStream, { mimeType: 'video/mp4' });
                } catch (err) {
                    mediaRecorder = new MediaRecorder(mediaStream);
                }
            }

            mediaRecorder.ondataavailable = function(e) {
                if (e.data && e.data.size > 0) {
                    recordedChunks.push(e.data);
                }
            };

            mediaRecorder.onstop = function() {
                recordedBlob = new Blob(recordedChunks, { type: 'video/webm' });
                const videoUrl = URL.createObjectURL(recordedBlob);
                
                const playback = document.getElementById('varVideoPlayback');
                playback.src = videoUrl;
                playback.classList.remove('hidden');
                document.getElementById('varLiveVideo').classList.add('hidden');

                const btnSimpan = document.getElementById('btnSimpanFinal');
                btnSimpan.disabled = false;
                btnSimpan.className = "bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold px-4 py-2.5 rounded-xl cursor-pointer uppercase shadow";
                document.getElementById('varInfoStatus').innerText = "Status: Rekaman Selesai & Siap Disimpan";
            };

            mediaRecorder.start();
            document.getElementById('varStatusBadge').classList.remove('hidden');
            const btnMulai = document.getElementById('btnMulaiRekam');
            btnMulai.disabled = true;
            btnMulai.className = "flex-1 bg-slate-800 text-slate-500 font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-not-allowed";
            const btnStop = document.getElementById('btnStopRekam');
            btnStop.disabled = false;
            btnStop.className = "flex-1 bg-amber-600 hover:bg-amber-500 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-pointer shadow";
            document.getElementById('varInfoStatus').innerText = "Status: Sedang Merekam Pertandingan...";
        }

        function hentikanRekamanVar() {
            if (mediaRecorder && mediaRecorder.state !== "inactive") {
                mediaRecorder.stop();
                document.getElementById('varStatusBadge').classList.add('hidden');
                const btnStop = document.getElementById('btnStopRekam');
                btnStop.disabled = true;
                btnStop.className = "flex-1 bg-slate-700 text-slate-400 font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-not-allowed shadow";
                matikanKameraVar();
            }
        }

        async function simpanAtauUnduhRekaman() {
            if (!recordedBlob) return;
            const opsiPenyimpanan = document.getElementById('targetPenyimpanan').value;

            if (opsiPenyimpanan === 'download') {
                const a = document.createElement('a');
                a.style.display = 'none';
                a.href = URL.createObjectURL(recordedBlob);
                a.download = `VAR_<?= $nama_kelas_bersih ?>_Partai_<?= $peserta_id_terpilih ?>.webm`;
                document.body.appendChild(a);
                a.click();
                setTimeout(() => {
                    document.body.removeChild(a);
                    window.URL.revokeObjectURL(a.href);
                }, 100);
                if (typeof showToast === 'function') showToast('Video VAR berhasil diunduh ke perangkat.', 'success');
                closeVarModal();
            } else {
                if (typeof showToast === 'function') showToast('Mengunggah rekaman ke server...', 'success');
                document.getElementById('varInfoStatus').innerText = "Menyimpan ke server database...";

                const reader = new FileReader();
                reader.readAsDataURL(recordedBlob);
                reader.onloadend = function() {
                    const base64Video = reader.result;
                    const fd = new FormData();
                    fd.append('action', 'save_var');
                    fd.append('court_id', '<?= $court_id_terpilih ?>');
                    fd.append('kelas_id', '<?= $kelas_id_terpilih ?>');
                    fd.append('peserta_id', '<?= $peserta_id_terpilih ?>');
                    fd.append('video_data', base64Video);

                    fetch('input_penilaian.php', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(d => {
                            if (typeof showToast === 'function') showToast(d.message, d.status === 'success' ? 'success' : 'error');
                            if (d.status === 'success') closeVarModal();
                        })
                        .catch(err => {
                            if (typeof showToast === 'function') showToast('Gagal mengunggah video ke server.', 'error');
                        });
                };
            }
        }



        // ==============================================================
        // V50.7 HARD REALTIME JUDGE SNAPSHOT
        // POST snapshot langsung ke penilaian_sementara.
        // ==============================================================
        let liveHardBusyV507 = false;
        let liveHardSignatureV507 = '';

        async function fetchLiveJudgeSnapshotV507() {
            if (isRandoriMode || liveHardBusyV507) return;
            liveHardBusyV507 = true;

            try {
                const fdV507 = new FormData();
                fdV507.set('action', 'live_judge_snapshot_v507');
                fdV507.set('court_id', '<?= (int)$court_id_terpilih ?>');
                fdV507.set('peserta_id', '<?= (int)$peserta_id_terpilih ?>');
                fdV507.set('sudut', '<?= htmlspecialchars((string)$corner_aktif, ENT_QUOTES, "UTF-8") ?>');
                fdV507.set('_ts', String(Date.now()));

                // V50.10:
                // JANGAN panggil input_penilaian.php tanpa query context.
                // Halaman aktif membutuhkan court_id/kelas_id/peserta_id dari URL.
                // Refresh berhasil karena context itu ada; polling lama membuangnya.
                const liveUrlV510 = new URL(window.location.href);
                liveUrlV510.hash = '';
                liveUrlV510.searchParams.set('_live_score', String(Date.now()));

                const resV507 = await fetch(liveUrlV510.toString(), {
                    method: 'POST',
                    body: fdV507,
                    cache: 'no-store',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Cache-Control': 'no-cache, no-store, max-age=0',
                        'Pragma': 'no-cache'
                    }
                });

                const rawV510 = await resV507.text();
                let jsonV507 = null;
                try {
                    jsonV507 = JSON.parse(rawV510);
                } catch (parseErrV510) {
                    throw new Error(
                        `Live score bukan JSON (HTTP ${resV507.status}): ` +
                        rawV510.slice(0, 180).replace(/\s+/g, ' ')
                    );
                }

                if (!resV507.ok || !jsonV507 || jsonV507.status !== 'success') {
                    throw new Error(jsonV507?.message || `HTTP ${resV507.status}`);
                }

                const rowsV507 = Array.isArray(jsonV507.rows) ? jsonV507.rows : [];
                const mapV507 = {};

                for (const rV507 of rowsV507) {
                    const pV507 = Number(rV507?.posisi_juri || 0);
                    const kV507 = Number(rV507?.k);
                    const tV507 = Number(rV507?.t);
                    if (
                        pV507 >= 1 &&
                        pV507 <= <?= (int)$jumlah_wasit_aktif ?> &&
                        Number.isFinite(kV507) &&
                        Number.isFinite(tV507)
                    ) {
                        mapV507[pV507] = { k:kV507, t:tV507 };
                    }
                }

                const sigV507 = JSON.stringify(
                    Object.keys(mapV507)
                        .sort((a,b)=>Number(a)-Number(b))
                        .map(p=>[Number(p),mapV507[p].k,mapV507[p].t])
                );

                const kompoV507 = [...document.querySelectorAll('.nilai-komposisi')];
                const teknikV507 = [...document.querySelectorAll('.nilai-teknik')];
                let changedV507 = false;

                for (let iV507=0; iV507<<?= (int)$jumlah_wasit_aktif ?>; iV507++) {
                    const posV507 = iV507 + 1;
                    const serverV507 = mapV507[posV507];
                    const kElV507 = kompoV507[iV507];
                    const tElV507 = teknikV507[iV507];

                    if (!kElV507 || !tElV507) continue;

                    // Jangan menimpa Panitera jika sedang benar-benar mengedit slot itu.
                    if (
                        document.activeElement === kElV507 ||
                        document.activeElement === tElV507
                    ) continue;

                    if (!serverV507) {
                        // Hanya kosongkan jika server memang tidak punya nilai.
                        const hasLocalV507 =
                            String(kElV507.value ?? '').trim() !== '' ||
                            String(tElV507.value ?? '').trim() !== '';

                        if (hasLocalV507) {
                            kElV507.value = '';
                            tElV507.value = '';
                            const subtotalV507 = document.getElementById(`subtotal-juri-${posV507}`);
                            if (subtotalV507) {
                                subtotalV507.textContent = 'MENUNGGU';
                                subtotalV507.classList.remove(
                                    'line-through','decoration-red-500',
                                    'opacity-40','opacity-60','text-red-400'
                                );
                                subtotalV507.classList.add('text-emerald-400');
                            }
                            changedV507 = true;
                        }
                        continue;
                    }

                    const localKV507 = kElV507.value === '' ? NaN : Number(kElV507.value);
                    const localTV507 = tElV507.value === '' ? NaN : Number(tElV507.value);

                    if (
                        !Number.isFinite(localKV507) ||
                        !Number.isFinite(localTV507) ||
                        Math.abs(localKV507-serverV507.k) > 0.001 ||
                        Math.abs(localTV507-serverV507.t) > 0.001
                    ) {
                        kElV507.value = String(serverV507.k);
                        tElV507.value = String(serverV507.t);
                        changedV507 = true;

                        const cardV507 = document.getElementById(`card-juri-${posV507}`);
                        if (cardV507) {
                            cardV507.classList.add(
                                'ring-2','ring-emerald-400/80','bg-emerald-950/25'
                            );
                            window.setTimeout(() => {
                                cardV507.classList.remove(
                                    'ring-2','ring-emerald-400/80','bg-emerald-950/25'
                                );
                            }, 900);
                        }
                    }
                }

                if (changedV507 || sigV507 !== liveHardSignatureV507) {
                    liveHardSignatureV507 = sigV507;

                    // Hanya kalkulasi UI, TIDAK menulis balik nilai.
                    if (typeof hitungNilaiEmbu === 'function') {
                        hitungNilaiEmbu(false);
                    }
                    if (typeof updateBongkarNilaiButtonsV39 === 'function') {
                        updateBongkarNilaiButtonsV39();
                    }
                }

            } catch (eV507) {
                console.error('V50.7 hard realtime judge snapshot:', eV507);
            } finally {
                liveHardBusyV507 = false;
            }
        }

        // ==============================================================
        // V50.4 REALTIME JUDGE POLLING
        // Recursive setTimeout mencegah request polling bertumpuk.
        // Tab aktif ±600 ms; tab hidden ±1500 ms.
        // ==============================================================
        let liveJudgePollingTimerV504 = null;

        async function startLiveJudgePollingV504() {
            if (isRandoriMode) return;

            if (liveJudgePollingTimerV504) {
                clearTimeout(liveJudgePollingTimerV504);
                liveJudgePollingTimerV504 = null;
            }

            try {
                // V50.12:
                // Gunakan jalur DIRECT existing yang sudah memahami struktur UI
                // Input Penilaian, Bongkar Nilai, context_match, dan sumber
                // authoritative penilaian_sementara.
                await fetchLiveScores();
            } catch (e) {
                console.warn('Live Judge polling V50.12:', e);
            }

            const delayV504 = document.hidden ? 1500 : 500;
            liveJudgePollingTimerV504 =
                window.setTimeout(startLiveJudgePollingV504, delayV504);
        }

        document.addEventListener('DOMContentLoaded', () => {
            if (bongkarResultV48 === 'success') {
                if (typeof showToast === 'function') {
                    showToast(`Nilai JURI ${bongkarJuriV48} berhasil dibongkar. Perangkat Juri dapat menilai ulang.`, 'success');
                }
                try {
                    const u = new URL(window.location.href);
                    u.searchParams.delete('bongkar');
                    u.searchParams.delete('juri');
                    u.searchParams.delete('msg');
                    window.history.replaceState({}, '', u.toString());
                } catch (e) {}
            } else if (bongkarResultV48 === 'error') {
                if (typeof showToast === 'function') {
                    showToast(`Bongkar nilai gagal: ${bongkarMsgV48 || 'Kesalahan server'}`, 'error');
                }
            }

            if (isRandoriMode) renderSemuaRandoriWarning();
            if (!isRandoriMode) {
                // V37: refresh halaman tidak boleh menghapus lock warning.
                // Cek state signal terlebih dahulu, lalu hitung status tombol.
                checkEmbuWarningPendingV37(false).finally(() => hitungNilaiEmbu(false));
                // V50.4: sinkron live non-overlap tanpa perlu refresh.
                startLiveJudgePollingV504();
}
        });

        // Saat tab/window kembali aktif, sinkronkan nilai Juri seketika.
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && !isRandoriMode) {
                startLiveJudgePollingV504();
            }
        });

        window.addEventListener('focus', () => {
            if (!isRandoriMode) {
                // Sinkron langsung saat operator kembali ke tab.
                fetchLiveScores().catch(()=>{});
                startLiveJudgePollingV504();
            }
        });

        (function initCrossDeviceViolationReceiver() {
            const warningState = { lastId: 0, polling: false, timer: null };
            const warningCourtId = <?= (int)($court_id_terpilih ?? 0) ?>;
            const warningPesertaId = <?= (int)($peserta_id_terpilih ?? 0) ?>;

            async function cekPeringatanLintasPerangkat() {
                if (warningState.polling || warningCourtId <= 0 || warningPesertaId <= 0) return;
                warningState.polling = true;
                try {
                    const url = 'api_signal_pelanggaran.php?action=check'
                        + '&court_id=' + encodeURIComponent(warningCourtId)
                        + '&peserta_id=' + encodeURIComponent(warningPesertaId)
                        + '&after_id=' + encodeURIComponent(warningState.lastId)
                        + '&_=' + Date.now();
                    const response = await fetch(url, { method: 'GET', cache: 'no-store', headers: { 'Accept': 'application/json' } });
                    if (!response.ok) return;
                    const result = await response.json();
                    const signal = result && result.signal;
                    const signalId = signal ? parseInt(signal.id, 10) : 0;
                    if (result.status !== 'success' || !signal || !signalId || signalId <= warningState.lastId) return;

                    warningState.lastId = signalId;
                    const sudut = String(signal.sudut || '').toLowerCase() === 'putih' ? 'PITA PUTIH' : 'PITA MERAH';
                    const posisiJuri = parseInt(signal.posisi_juri, 10) || '-';
                    const pesan = 'JURI ' + posisiJuri + ' | ' + sudut + ' — peserta menerima peringatan pelanggaran.';

                    if (!isRandoriMode) {
                        setEmbuWarningPendingV37(true, pesan + ' Selesaikan kasus ini sebelum SAHKAN NILAI.', signalId);
                    }

                    const modal = document.getElementById('modalPelanggaran');
                    if (modal) {
                        const description = modal.querySelector('p');
                        if (description) description.textContent = pesan;
                        modal.classList.remove('hidden');
                    } else if (typeof showToast === 'function') {
                        showToast(pesan, 'error');
                    }
                } catch (error) {
                    console.warn('Polling peringatan gagal:', error);
                } finally {
                    warningState.polling = false;
                }
            }

            function mulaiReceiverPeringatan() {
                if (warningState.timer) clearInterval(warningState.timer);
                warningState.timer = setInterval(cekPeringatanLintasPerangkat, 700);
                cekPeringatanLintasPerangkat();
            }

            mulaiReceiverPeringatan();
            window.addEventListener('beforeunload', function () {
                if (warningState.timer) clearInterval(warningState.timer);
            });
        })();
    </script>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        let pengesahanPairPoll = null;
        let pengesahanPairUrl = '';
        const pengesahanCourtId = <?= (int)$court_id_terpilih ?>;
        const pengesahanSeedPesertaId = <?= (int)$peserta_id_terpilih ?>;

        function openModalPengesahan() {
            document.getElementById('modalPengesahan').classList.remove('hidden');
            siapkanPairingPengesahan();
        }

        function closeModalPengesahan() {
            if (pengesahanPairPoll) clearInterval(pengesahanPairPoll);
            pengesahanPairPoll = null;
            document.getElementById('modalPengesahan').classList.add('hidden');
        }

        function renderQrPairing(url) {
            const el = document.getElementById('pairQrPengesahan');
            if (!el) return;
            el.innerHTML = '';
            if (typeof QRCode === 'undefined') {
                el.innerHTML = '<div class="text-red-600 text-xs text-center">Library QR belum termuat.<br>Muat ulang halaman.</div>';
                return;
            }
            new QRCode(el, { text:url, width:220, height:220, correctLevel:QRCode.CorrectLevel.M });
        }

        function renderPengesahanItems(items) {
            const merah=document.getElementById('listPihakMerah');
            const putih=document.getElementById('listPihakPutih');
            const wasit=document.getElementById('listPihakWasit');
            let hm='',hp='',hw='';
            const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
            (Array.isArray(items)?items:[]).forEach(item=>{
                const parts=String(item.role||'').split('|');
                const cat=(parts[0]||'merah').toLowerCase();
                const real=parts[1]||item.role||'Pihak';
                const card='<div class="bg-slate-900 border border-slate-800 p-2 rounded-lg flex justify-between items-center gap-2"><div class="min-w-0"><span class="font-bold text-white uppercase text-[11px] block truncate">'+esc(item.identifier||'-')+'</span><span class="block text-[9px] text-amber-400 uppercase font-extrabold">'+esc(real)+'</span></div><span class="text-emerald-400 text-[10px] font-bold shrink-0">✅ SETUJU</span></div>';
                if(cat==='merah')hm+=card;else if(cat==='putih')hp+=card;else if(cat==='wasit')hw+=card;
            });
            if(merah)merah.innerHTML=hm||'<div class="text-slate-500 italic text-xs">Belum ada dari kubu merah.</div>';
            if(putih)putih.innerHTML=hp||'<div class="text-slate-500 italic text-xs">Belum ada dari kubu putih.</div>';
            if(wasit)wasit.innerHTML=hw||'<div class="text-slate-500 italic text-xs">Belum ada wasit yang scan.</div>';
        }

        function renderLaptopPairStatus(data) {
            const dev=document.getElementById('pairDeviceStatus');
            const st=document.getElementById('statusScanInfo');
            const match=document.getElementById('pairMatchInfo');
            if(dev){
                if(data.device && data.device.connected){
                    dev.textContent='✅ HP PANITERA TERHUBUNG';
                    dev.className='w-full text-center text-xs font-black text-emerald-300';
                }else{
                    dev.textContent='⏳ Menunggu HP Panitera scan QR...';
                    dev.className='w-full text-center text-xs font-black text-amber-300';
                }
            }
            if(data.current && match){
                match.textContent='#'+Number(data.current.urutan||0)+' · '+String(data.current.kategori||'')+(data.current.keterangan_partai?' · '+data.current.keterangan_partai:'');
            }
            if(st)st.textContent=data.current?'Status: mengikuti partai aktif #'+Number(data.current.urutan||0):'Status: belum ada partai aktif pada Court.';
            renderPengesahanItems(data.items||[]);
        }

        async function siapkanPairingPengesahan() {
            const st=document.getElementById('statusScanInfo');
            if(st)st.textContent='Status: membuat QR pairing Court...';
            try{
                const fd=new FormData();
                fd.append('action','laptop_pair');fd.append('court_id',String(pengesahanCourtId));fd.append('peserta_id',String(pengesahanSeedPesertaId));
                const res=await fetch('pengesahan_hp_api.php',{method:'POST',body:fd,cache:'no-store',headers:{'Accept':'application/json'}});
                const data=await res.json();
                if(!res.ok||data.status!=='success')throw new Error(data.message||'Pairing gagal.');
                pengesahanPairUrl=String(data.pair_url||'');
                renderQrPairing(pengesahanPairUrl);
                renderLaptopPairStatus(data);
                if(pengesahanPairPoll)clearInterval(pengesahanPairPoll);
                pengesahanPairPoll=setInterval(muatDaftarPengesahan,1800);
            }catch(e){
                if(st)st.textContent='Gagal menyiapkan QR: '+(e.message||e);
            }
        }

        async function muatDaftarPengesahan() {
            try{
                const res=await fetch('pengesahan_hp_api.php?action=laptop_status&court_id='+encodeURIComponent(pengesahanCourtId)+'&_='+Date.now(),{cache:'no-store',headers:{'Accept':'application/json'}});
                const data=await res.json();
                if(res.ok&&data.status==='success')renderLaptopPairStatus(data);
            }catch(e){}
        }
    </script>

<?php if (!$is_randori && (int)$peserta_id_terpilih > 0): ?>
<script>
/* ============================================================
   V50.13 — INDEPENDENT LIVE BRIDGE
   Sengaja berdiri sendiri agar tetap jalan walaupun blok JS
   utama Input Penilaian mengalami error.
   ============================================================ */
(function () {
    'use strict';

    const court = <?= (int)$court_id_terpilih ?>;
    const peserta = <?= (int)$peserta_id_terpilih ?>;
    const sudut = <?= json_encode((string)$corner_aktif, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
    const jumlahJuri = <?= (int)$jumlah_wasit_aktif ?>;

    if (court <= 0 || peserta <= 0 || jumlahJuri <= 0) return;

    let busy = false;
    let timer = null;
    let lastSignature = '';

    function endpoint() {
        const u = new URL(window.location.href);
        u.hash = '';
        u.search = '';
        u.searchParams.set('action', 'get_live_judge_rows_v45');
        u.searchParams.set('court_id', String(court));
        u.searchParams.set('peserta_id', String(peserta));
        u.searchParams.set('sudut', String(sudut || 'merah'));
        u.searchParams.set('_v513', String(Date.now()));
        return u.toString();
    }

    function applyRows(rows) {
        const serverMap = Object.create(null);

        for (const row of (Array.isArray(rows) ? rows : [])) {
            const pos = Number(row && row.posisi_juri);
            const k = Number(row && row.k);
            const t = Number(row && row.t);

            if (
                Number.isInteger(pos) &&
                pos >= 1 &&
                pos <= jumlahJuri &&
                Number.isFinite(k) &&
                Number.isFinite(t)
            ) {
                serverMap[pos] = {k, t};
            }
        }

        const signature = JSON.stringify(
            Object.keys(serverMap)
                .sort((a,b) => Number(a)-Number(b))
                .map(p => [Number(p), serverMap[p].k, serverMap[p].t])
        );

        const kInputs = document.querySelectorAll('input.nilai-komposisi');
        const tInputs = document.querySelectorAll('input.nilai-teknik');
        let changed = false;

        for (let pos = 1; pos <= jumlahJuri; pos++) {
            const server = serverMap[pos];
            if (!server) continue;

            const kEl = kInputs[pos - 1];
            const tEl = tInputs[pos - 1];
            if (!kEl || !tEl) continue;

            // Jangan menimpa slot yang sedang diketik manual oleh Panitera.
            if (document.activeElement === kEl || document.activeElement === tEl) {
                continue;
            }

            const localK = String(kEl.value || '').trim() === '' ? NaN : Number(kEl.value);
            const localT = String(tEl.value || '').trim() === '' ? NaN : Number(tEl.value);

            if (
                !Number.isFinite(localK) ||
                !Number.isFinite(localT) ||
                Math.abs(localK - server.k) > 0.001 ||
                Math.abs(localT - server.t) > 0.001
            ) {
                kEl.value = String(server.k);
                tEl.value = String(server.t);
                changed = true;

                // Beri event agar handler existing yang masih sehat ikut bereaksi.
                try { kEl.dispatchEvent(new Event('input', {bubbles:true})); } catch (_) {}
                try { tEl.dispatchEvent(new Event('input', {bubbles:true})); } catch (_) {}

                const card = document.getElementById('card-juri-' + pos);
                if (card) {
                    card.style.boxShadow = '0 0 0 2px rgba(16,185,129,.85)';
                    setTimeout(() => { card.style.boxShadow = ''; }, 900);
                }

                const subtotal = document.getElementById('subtotal-juri-' + pos);
                if (subtotal) {
                    subtotal.textContent = 'K ' + server.k.toFixed(2) + ' · T ' + server.t.toFixed(2);
                }
            }

            // V50.14:
            // Realtime watcher berdiri di scope terpisah, sehingga fungsi
            // updateBongkarNilaiButtonsV39() dari script utama tidak selalu
            // tersedia sebagai window function. Sinkronkan tombol langsung.
            const btnBongkar = document.getElementById('btn-bongkar-juri-' + pos);
            if (btnBongkar) {
                const hasServerValue =
                    Number.isFinite(server.k) &&
                    Number.isFinite(server.t);

                btnBongkar.disabled = !hasServerValue;

                if (hasServerValue) {
                    btnBongkar.textContent = '↻ BONGKAR NILAI';
                    btnBongkar.className =
                        'mt-2 w-full rounded-lg border border-amber-700/60 ' +
                        'bg-amber-950/35 px-2 py-1.5 text-[9px] font-black uppercase ' +
                        'tracking-wide text-amber-300 transition hover:bg-amber-600 hover:text-white';
                } else {
                    btnBongkar.textContent = 'BELUM ADA NILAI';
                    btnBongkar.className =
                        'mt-2 w-full cursor-not-allowed rounded-lg border border-slate-800 ' +
                        'bg-slate-950/40 px-2 py-1.5 text-[9px] font-black uppercase ' +
                        'tracking-wide text-slate-600';
                }
            }
        }

        if (changed || signature !== lastSignature) {
            lastSignature = signature;

            // Jika fungsi utama tersedia, gunakan untuk menghitung total resmi UI.
            try {
                if (typeof window.hitungNilaiEmbu === 'function') {
                    window.hitungNilaiEmbu(false);
                }
            } catch (_) {}

            // V50.14: sinkron semua tombol dari nilai yang terlihat di kartu.
            try {
                const kNow = document.querySelectorAll('input.nilai-komposisi');
                const tNow = document.querySelectorAll('input.nilai-teknik');

                for (let i = 0; i < Math.max(kNow.length, tNow.length); i++) {
                    const btn = document.getElementById('btn-bongkar-juri-' + (i + 1));
                    if (!btn) continue;

                    const hasValue =
                        String(kNow[i]?.value ?? '').trim() !== '' &&
                        String(tNow[i]?.value ?? '').trim() !== '';

                    btn.disabled = !hasValue;

                    if (hasValue) {
                        btn.textContent = '↻ BONGKAR NILAI';
                        btn.className =
                            'mt-2 w-full rounded-lg border border-amber-700/60 ' +
                            'bg-amber-950/35 px-2 py-1.5 text-[9px] font-black uppercase ' +
                            'tracking-wide text-amber-300 transition hover:bg-amber-600 hover:text-white';
                    } else {
                        btn.textContent = 'BELUM ADA NILAI';
                        btn.className =
                            'mt-2 w-full cursor-not-allowed rounded-lg border border-slate-800 ' +
                            'bg-slate-950/40 px-2 py-1.5 text-[9px] font-black uppercase ' +
                            'tracking-wide text-slate-600';
                    }
                }
            } catch (_) {}
        }
    }

    async function poll() {
        if (busy) return;

        // V50.32: selama polling utama sehat, bridge independen hanya menjadi watchdog
        // dan TIDAK mengirim request kedua ke endpoint yang sama.
        const primaryLastOkV5032 = Number(window.__mkInputPrimaryLiveLastOkV5032 || 0);
        if (primaryLastOkV5032 > 0 && (Date.now() - primaryLastOkV5032) < 3000) {
            return;
        }

        busy = true;

        try {
            const res = await fetch(endpoint(), {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Cache-Control': 'no-cache, no-store, max-age=0',
                    'Pragma': 'no-cache'
                }
            });

            const raw = await res.text();
            let data = null;

            try {
                data = JSON.parse(raw);
            } catch (_) {
                throw new Error('Respons live bukan JSON: ' + raw.slice(0,100));
            }

            if (!res.ok || !data || data.status !== 'success') {
                throw new Error((data && data.message) || ('HTTP ' + res.status));
            }

            applyRows(data.rows || []);
        } catch (err) {
            // Jangan mengganggu pertandingan dengan popup berulang.
            console.warn('[V50.13 LIVE BRIDGE]', err);
        } finally {
            busy = false;
        }
    }

    function start() {
        if (timer) clearInterval(timer);
        poll();
        timer = setInterval(poll, document.hidden ? 3000 : 1200);
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            start();
        } else {
            start();
        }
    });

    window.addEventListener('focus', poll);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {once:true});
    } else {
        start();
    }
})();
</script>
<?php endif; ?>


<script>
// V50.21 — API kompatibilitas untuk kode existing.
// Semua auto-focus sekarang memakai satu mesin: focusCurrentMatchAtTop().
window.focusCurrentAssignmentRow = function () {
    if (typeof focusCurrentMatchAtTop === 'function') {
        focusCurrentMatchAtTop();
        setTimeout(focusCurrentMatchAtTop, 80);
        setTimeout(focusCurrentMatchAtTop, 220);
    }
};

// V50.27 — MAIN AUTO FOCUS + FREE MANUAL SCROLL.
// Fokus otomatis hanya pada load/pageshow dan saat MAIN benar-benar berganti.
// Setelah itu scroll manual Panitera tidak disentuh.
(function followMainWithFreeScrollV5027(){
    const scroller = document.getElementById('assignment-scroll');
    if (!scroller) return;

    let lastMainId = '';

    function getMainRowV5027() {
        return scroller.querySelector('tr[data-assignment-active="1"]:not([hidden])')
            || scroller.querySelector('tr[data-assignment-selected="1"]:not([hidden])');
    }

    function putMainAtTopV5027() {
        const row = getMainRowV5027();
        if (!row) return;

        const thead = scroller.querySelector('thead');
        const scrollerRect = scroller.getBoundingClientRect();
        const rowRect = row.getBoundingClientRect();
        const headHeight = thead ? thead.getBoundingClientRect().height : 0;

        const desiredTop = scrollerRect.top + headHeight;
        const delta = rowRect.top - desiredTop;

        scroller.scrollTop = Math.max(0, scroller.scrollTop + delta);
        lastMainId = row.id || '';
    }

    function syncMainOnceV5027() {
        putMainAtTopV5027();
        requestAnimationFrame(putMainAtTopV5027);
        setTimeout(putMainAtTopV5027, 80);
        setTimeout(putMainAtTopV5027, 180);
    }

    // Fokus awal halaman.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncMainOnceV5027, {once:true});
    } else {
        syncMainOnceV5027();
    }

    window.addEventListener('load', syncMainOnceV5027, {once:true});
    window.addEventListener('pageshow', function(){
        syncMainOnceV5027();
    });

    // Hanya fokus ulang saat MAIN berganti ke partai baru.
    const observer = new MutationObserver(() => {
        const row = getMainRowV5027();
        const nowId = row ? (row.id || '') : '';

        if (nowId && nowId !== lastMainId) {
            syncMainOnceV5027();
        }
    });

    observer.observe(scroller, {
        subtree: true,
        childList: true,
        attributes: true,
        attributeFilter: ['data-assignment-active', 'data-assignment-selected']
    });

    // API kompatibilitas existing.
    window.focusCurrentAssignmentRow = syncMainOnceV5027;
})();

</script>

</body>
</html>