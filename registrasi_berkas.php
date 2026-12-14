<?php
/**
 * MASSKENSHI — Registrasi, Pemeriksaan Berkas, Iuran & QR Pengesahan (single-file)
 * PATCH V8: akses registrasi tanpa login/password + fitur V7 tetap dipertahankan.
 * Letakkan di folder yang sama dengan config.php, auth_check.php, dashboard_admin.php
 * Memakai tabel inti atlet, kontingen, manajer_official, admins (tidak mengubahnya).
 * PHP 8.1+, PDO MySQL, sesi admin MASSKENSHI, tanpa file CSS/JS/SQL tambahan.
 * Status keputusan adalah khusus modul ini; tidak otomatis memblokir bagan/penilaian.
 */
declare(strict_types=1);
/*
  Vendored QR library acknowledgments / licenses (kept within single file).
QRCode for JavaScript - Copyright (c) 2009 Kazuhiko Arase.
Original library: http://www.d-project.com/
Licensed under MIT license (http://opensource.org/licenses/mit-license.php).
Vendored from qrcode-terminal QRCode components, adapted for local browser use.
The word "QR Code" is a registered trademark of DENSO WAVE INCORPORATED.

MIT License
Copyright (c) 2009 Kazuhiko Arase

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.

Original qrcode-terminal component Apache License 2.0:

                                 Apache License
                           Version 2.0, January 2004
                        http://www.apache.org/licenses/

   TERMS AND CONDITIONS FOR USE, REPRODUCTION, AND DISTRIBUTION

   1. Definitions.

      "License" shall mean the terms and conditions for use, reproduction,
      and distribution as defined by Sections 1 through 9 of this document.

      "Licensor" shall mean the copyright owner or entity authorized by
      the copyright owner that is granting the License.

      "Legal Entity" shall mean the union of the acting entity and all
      other entities that control, are controlled by, or are under common
      control with that entity. For the purposes of this definition,
      "control" means (i) the power, direct or indirect, to cause the
      direction or management of such entity, whether by contract or
      otherwise, or (ii) ownership of fifty percent (50%) or more of the
      outstanding shares, or (iii) beneficial ownership of such entity.

      "You" (or "Your") shall mean an individual or Legal Entity
      exercising permissions granted by this License.

      "Source" form shall mean the preferred form for making modifications,
      including but not limited to software source code, documentation
      source, and configuration files.

      "Object" form shall mean any form resulting from mechanical
      transformation or translation of a Source form, including but
      not limited to compiled object code, generated documentation,
      and conversions to other media types.

      "Work" shall mean the work of authorship, whether in Source or
      Object form, made available under the License, as indicated by a
      copyright notice that is included in or attached to the work
      (an example is provided in the Appendix below).

      "Derivative Works" shall mean any work, whether in Source or Object
      form, that is based on (or derived from) the Work and for which the
      editorial revisions, annotations, elaborations, or other modifications
      represent, as a whole, an original work of authorship. For the purposes
      of this License, Derivative Works shall not include works that remain
      separable from, or merely link (or bind by name) to the interfaces of,
      the Work and Derivative Works thereof.

      "Contribution" shall mean any work of authorship, including
      the original version of the Work and any modifications or additions
      to that Work or Derivative Works thereof, that is intentionally
      submitted to Licensor for inclusion in the Work by the copyright owner
      or by an individual or Legal Entity authorized to submit on behalf of
      the copyright owner. For the purposes of this definition, "submitted"
      means any form of electronic, verbal, or written communication sent
      to the Licensor or its representatives, including but not limited to
      communication on electronic mailing lists, source code control systems,
      and issue tracking systems that are managed by, or on behalf of, the
      Licensor for the purpose of discussing and improving the Work, but
      excluding communication that is conspicuously marked or otherwise
      designated in writing by the copyright owner as "Not a Contribution."

      "Contributor" shall mean Licensor and any individual or Legal Entity
      on behalf of whom a Contribution has been received by Licensor and
      subsequently incorporated within the Work.

   2. Grant of Copyright License. Subject to the terms and conditions of
      this License, each Contributor hereby grants to You a perpetual,
      worldwide, non-exclusive, no-charge, royalty-free, irrevocable
      copyright license to reproduce, prepare Derivative Works of,
      publicly display, publicly perform, sublicense, and distribute the
      Work and such Derivative Works in Source or Object form.

   3. Grant of Patent License. Subject to the terms and conditions of
      this License, each Contributor hereby grants to You a perpetual,
      worldwide, non-exclusive, no-charge, royalty-free, irrevocable
      (except as stated in this section) patent license to make, have made,
      use, offer to sell, sell, import, and otherwise transfer the Work,
      where such license applies only to those patent claims licensable
      by such Contributor that are necessarily infringed by their
      Contribution(s) alone or by combination of their Contribution(s)
      with the Work to which such Contribution(s) was submitted. If You
      institute patent litigation against any entity (including a
      cross-claim or counterclaim in a lawsuit) alleging that the Work
      or a Contribution incorporated within the Work constitutes direct
      or contributory patent infringement, then any patent licenses
      granted to You under this License for that Work shall terminate
      as of the date such litigation is filed.

   4. Redistribution. You may reproduce and distribute copies of the
      Work or Derivative Works thereof in any medium, with or without
      modifications, and in Source or Object form, provided that You
      meet the following conditions:

      (a) You must give any other recipients of the Work or
          Derivative Works a copy of this License; and

      (b) You must cause any modified files to carry prominent notices
          stating that You changed the files; and

      (c) You must retain, in the Source form of any Derivative Works
          that You distribute, all copyright, patent, trademark, and
          attribution notices from the Source form of the Work,
          excluding those notices that do not pertain to any part of
          the Derivative Works; and

      (d) If the Work includes a "NOTICE" text file as part of its
          distribution, then any Derivative Works that You distribute must
          include a readable copy of the attribution notices contained
          within such NOTICE file, excluding those notices that do not
          pertain to any part of the Derivative Works, in at least one
          of the following places: within a NOTICE text file distributed
          as part of the Derivative Works; within the Source form or
          documentation, if provided along with the Derivative Works; or,
          within a display generated by the Derivative Works, if and
          wherever such third-party notices normally appear. The contents
          of the NOTICE file are for informational purposes only and
          do not modify the License. You may add Your own attribution
          notices within Derivative Works that You distribute, alongside
          or as an addendum to the NOTICE text from the Work, provided
          that such additional attribution notices cannot be construed
          as modifying the License.

      You may add Your own copyright statement to Your modifications and
      may provide additional or different license terms and conditions
      for use, reproduction, or distribution of Your modifications, or
      for any such Derivative Works as a whole, provided Your use,
      reproduction, and distribution of the Work otherwise complies with
      the conditions stated in this License.

   5. Submission of Contributions. Unless You explicitly state otherwise,
      any Contribution intentionally submitted for inclusion in the Work
      by You to the Licensor shall be under the terms and conditions of
      this License, without any additional terms or conditions.
      Notwithstanding the above, nothing herein shall supersede or modify
      the terms of any separate license agreement you may have executed
      with Licensor regarding such Contributions.

   6. Trademarks. This License does not grant permission to use the trade
      names, trademarks, service marks, or product names of the Licensor,
      except as required for reasonable and customary use in describing the
      origin of the Work and reproducing the content of the NOTICE file.

   7. Disclaimer of Warranty. Unless required by applicable law or
      agreed to in writing, Licensor provides the Work (and each
      Contributor provides its Contributions) on an "AS IS" BASIS,
      WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or
      implied, including, without limitation, any warranties or conditions
      of TITLE, NON-INFRINGEMENT, MERCHANTABILITY, or FITNESS FOR A
      PARTICULAR PURPOSE. You are solely responsible for determining the
      appropriateness of using or redistributing the Work and assume any
      risks associated with Your exercise of permissions under this License.

   8. Limitation of Liability. In no event and under no legal theory,
      whether in tort (including negligence), contract, or otherwise,
      unless required by applicable law (such as deliberate and grossly
      negligent acts) or agreed to in writing, shall any Contributor be
      liable to You for damages, including any direct, indirect, special,
      incidental, or consequential damages of any character arising as a
      result of this License or out of the use or inability to use the
      Work (including but not limited to damages for loss of goodwill,
      work stoppage, computer failure or malfunction, or any and all
      other commercial damages or losses), even if such Contributor
      has been advised of the possibility of such damages.

   9. Accepting Warranty or Additional Liability. While redistributing
      the Work or Derivative Works thereof, You may choose to offer,
      and charge a fee for, acceptance of support, warranty, indemnity,
      or other liability obligations and/or rights consistent with this
      License. However, in accepting such obligations, You may act only
      on Your own behalf and on Your sole responsibility, not on behalf
      of any other Contributor, and only if You agree to indemnify,
      defend, and hold each Contributor harmless for any liability
      incurred by, or claims asserted against, such Contributor by reason
      of your accepting any such warranty or additional liability.

   END OF TERMS AND CONDITIONS

   APPENDIX: How to apply the Apache License to your work.

      To apply the Apache License to your work, attach the following
      boilerplate notice, with the fields enclosed by brackets "[]"
      replaced with your own identifying information. (Don't include
      the brackets!)  The text should be enclosed in the appropriate
      comment syntax for the file format. We also recommend that a
      file or class name and description of purpose be included on the
      same "printed page" as the copyright notice for easier
      identification within third-party archives.

   Copyright [yyyy] [name of copyright owner]

   Licensed under the Apache License, Version 2.0 (the "License");
   you may not use this file except in compliance with the License.
   You may obtain a copy of the License at

       http://www.apache.org/licenses/LICENSE-2.0

   Unless required by applicable law or agreed to in writing, software
   distributed under the License is distributed on an "AS IS" BASIS,
   WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
   See the License for the specific language governing permissions and
   limitations under the License.

==============================================================
This product also include the following software:
==============================================================

 QRCode for JavaScript

 Copyright (c) 2009 Kazuhiko Arase

 URL: http://www.d-project.com/

 Licensed under the MIT license:
   http://www.opensource.org/licenses/mit-license.php

 The word "QR Code" is registered trademark of 
 DENSO WAVE INCORPORATED
   http://www.denso-wave.com/qrcode/faqpatent-e.html

Located in ./vendor/QRCode
- project has been modified to work in Node and some refactoring was done for code cleanup

*/


date_default_timezone_set('Asia/Jakarta');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');

// PATCH V8: registrasi_berkas dibuka tanpa login/password.
// Halaman QR tetap memakai token pengesahan, sedangkan dashboard/detail/rekap
// dapat diakses langsung tanpa auth_check.php.
$isSignPage = isset($_GET['t']);
require_once __DIR__.'/config.php';       // MASSKENSHI: menghasilkan variabel $pdo (PDO)
if (!isset($pdo) || !$pdo instanceof PDO) { http_response_code(503); exit('Koneksi PDO belum tersedia dari config.php'); }
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
try { $pdo->exec("SET time_zone = '+07:00'"); } catch (Throwable $e) { /* Gunakan zona waktu DB jika tidak diizinkan */ }

const RB_FIELDS = [
    'hadir'=>'Hadir', 'identitas_kk'=>'KTP/KIA/KK',
    'surat_kesehatan'=>'Surat Kesehatan', 'bpjs'=>'BPJS', 'simperkemi'=>'SIMPERKEMI',
    'surat_pembebasan'=>'Surat Pembebasan', 'iuran_atlet'=>'Iuran Atlet',
];
// Pas Foto tetap dipertahankan di database/hash lama untuk kompatibilitas data,
// tetapi tidak lagi menjadi checklist/kekurangan pada Registrasi Berkas.
const RB_HASH_FIELDS = ['hadir','pas_foto','identitas_kk','surat_kesehatan','bpjs','simperkemi','surat_pembebasan','iuran_atlet'];
function rb_e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function rb_barcode_svg(string $value): string {
    // Code 39: cukup untuk barcode OFF-..., angka, huruf besar, spasi, titik, /, +, %, dan -.
    $map = [
        '0'=>'nnnwwnwnn','1'=>'wnnwnnnnw','2'=>'nnwwnnnnw','3'=>'wnwwnnnnn','4'=>'nnnwwnnnw',
        '5'=>'wnnwwnnnn','6'=>'nnwwwnnnn','7'=>'nnnwnnwnw','8'=>'wnnwnnwnn','9'=>'nnwwnnwnn',
        'A'=>'wnnnnwnnw','B'=>'nnwnnwnnw','C'=>'wnwnnwnnn','D'=>'nnnnwwnnw','E'=>'wnnnwwnnn',
        'F'=>'nnwnwwnnn','G'=>'nnnnnwwnw','H'=>'wnnnnwwnn','I'=>'nnwnnwwnn','J'=>'nnnnwwwnn',
        'K'=>'wnnnnnnww','L'=>'nnwnnnnww','M'=>'wnwnnnnwn','N'=>'nnnnwnnww','O'=>'wnnnwnnwn',
        'P'=>'nnwnwnnwn','Q'=>'nnnnnnwww','R'=>'wnnnnnwwn','S'=>'nnwnnnwwn','T'=>'nnnnwnwwn',
        'U'=>'wwnnnnnnw','V'=>'nwwnnnnnw','W'=>'wwwnnnnnn','X'=>'nwnnwnnnw','Y'=>'wwnnwnnnn',
        'Z'=>'nwwnwnnnn','-'=>'nwnnnnwnw','.'=>'wwnnnnwnn',' '=>'nwwnnnwnn','$'=>'nwnwnwnnn',
        '/'=>'nwnwnnnwn','+'=>'nwnnnwnwn','%'=>'nnnwnwnwn','*'=>'nwnnwnwnn'
    ];
    $value = strtoupper(trim($value));
    if ($value === '') return '';
    $clean = '';
    for ($i=0,$len=strlen($value); $i<$len; $i++) {
        $c=$value[$i]; if (isset($map[$c]) && $c!=='*') $clean.=$c;
    }
    if ($clean === '') return '';
    $encoded='*'.$clean.'*';
    $n=2; $w=5; $gap=2; $pad=10; $h=46; $x=$pad; $rects='';
    for ($ci=0,$cl=strlen($encoded); $ci<$cl; $ci++) {
        $pat=$map[$encoded[$ci]];
        for ($j=0; $j<9; $j++) {
            $bw=($pat[$j]==='w')?$w:$n;
            if (($j % 2)===0) $rects.='<rect x="'.$x.'" y="6" width="'.$bw.'" height="'.$h.'" fill="#050505"/>';
            $x += $bw;
        }
        if ($ci < $cl-1) $x += $gap;
    }
    $width=$x+$pad;
    return '<svg class="signature-barcode-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$width.' 58" role="img" aria-label="Barcode pengesahan"><rect width="100%" height="58" rx="4" fill="#fff"/>'.$rects.'</svg>';
}
function rb_sql(string $sql, array $v=[]): PDOStatement { global $pdo; $s=$pdo->prepare($sql); $s->execute($v); return $s; }
function rb_g(string $key): string { return trim((string)($_GET[$key]??'')); }
function rb_post(string $key): string { return trim((string)($_POST[$key]??'')); }
function rb_num($v): int { return max(0,(int)$v); }
function rb_bool($v): int { return (string)$v === '1' ? 1 : 0; }
function rb_cut(string $text,int $max): string {return function_exists('mb_substr')?mb_substr(trim($text),0,$max):substr(trim($text),0,$max);}
function rb_csrf(): string { return $_SESSION['rb_csrf'] ??= bin2hex(random_bytes(24)); }
function rb_csrf_check(): void { if (!hash_equals(rb_csrf(),rb_post('csrf'))) {http_response_code(419);exit('Sesi tidak cocok, segarkan halaman dan coba lagi.');} }
function rb_go(string $uri): never {header('Location: registrasi_berkas.php'.$uri,true,303);exit;}
function rb_flash(string $msg, bool $error=false): void {$_SESSION['rb_flash']=['message'=>$msg,'error'=>$error];}
function rb_info(): ?array {$v=$_SESSION['rb_flash']??null;unset($_SESSION['rb_flash']);return $v;}
function rb_ready(): bool {try{return (bool)rb_sql("SHOW TABLES LIKE 'reg_pengesahan'")->fetchColumn() && (bool)rb_sql("SHOW TABLES LIKE 'reg_atlet'")->fetchColumn() && (bool)rb_sql("SHOW TABLES LIKE 'reg_finalisasi'")->fetchColumn() && (bool)rb_sql("SHOW TABLES LIKE 'reg_kontingen'")->fetchColumn() && (bool)rb_sql("SHOW TABLES LIKE 'reg_log'")->fetchColumn();}catch(Throwable $e){return false;}}
function rb_setup(): void {
    global $pdo;
    // Versi tabel kompatibel dengan MASSKENSHI_MODUL_REGISTRASI_QR_V1 (jika pernah diimpor).
    $queries=[
        "CREATE TABLE IF NOT EXISTS reg_kontingen (kontingen_id INT NOT NULL PRIMARY KEY, iuran_lunas TINYINT(1) NOT NULL DEFAULT 0, catatan VARCHAR(500) NOT NULL DEFAULT '', updated_by INT NULL, updated_at DATETIME NULL, CONSTRAINT fk_reg_kontingen_core FOREIGN KEY (kontingen_id) REFERENCES kontingen(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS reg_atlet (atlet_id INT NOT NULL PRIMARY KEY, hadir TINYINT(1) NOT NULL DEFAULT 0, pas_foto TINYINT(1) NOT NULL DEFAULT 0, identitas_kk TINYINT(1) NOT NULL DEFAULT 0, surat_kesehatan TINYINT(1) NOT NULL DEFAULT 0, bpjs TINYINT(1) NOT NULL DEFAULT 0, simperkemi TINYINT(1) NOT NULL DEFAULT 0, surat_pembebasan TINYINT(1) NOT NULL DEFAULT 0, iuran_atlet TINYINT(1) NOT NULL DEFAULT 0, catatan VARCHAR(300) NOT NULL DEFAULT '', keputusan ENUM('boleh','tidak_boleh') NOT NULL DEFAULT 'boleh', updated_by INT NULL, updated_at DATETIME NULL, CONSTRAINT fk_reg_atlet_core FOREIGN KEY (atlet_id) REFERENCES atlet(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS reg_pengesahan (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, kontingen_id INT NOT NULL, token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, snapshot_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, status ENUM('pending','signed','revoked') NOT NULL DEFAULT 'pending', created_by INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NOT NULL, attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, manajer_id INT NULL, penanda_tangan VARCHAR(255) NULL, jabatan VARCHAR(100) NULL, sign_barcode VARCHAR(100) NULL, qr_payload TEXT NULL, signed_at DATETIME NULL, sign_ip VARCHAR(45) NULL, UNIQUE KEY uk_reg_token (token_hash), KEY idx_reg_pengesahan_team (kontingen_id,status,signed_at), CONSTRAINT fk_reg_pengesahan_kont FOREIGN KEY (kontingen_id) REFERENCES kontingen(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS reg_finalisasi (kontingen_id INT NOT NULL PRIMARY KEY, pengesahan_id BIGINT UNSIGNED NOT NULL, snapshot_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, final_by INT NOT NULL, final_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, catatan VARCHAR(500) NOT NULL DEFAULT '', CONSTRAINT fk_reg_final_kont FOREIGN KEY (kontingen_id) REFERENCES kontingen(id) ON DELETE CASCADE, CONSTRAINT fk_reg_final_approval FOREIGN KEY (pengesahan_id) REFERENCES reg_pengesahan(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS reg_log (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, kontingen_id INT NULL, atlet_id INT NULL, actor_kind VARCHAR(24) NOT NULL, actor_id INT NULL, aksi VARCHAR(60) NOT NULL, detail TEXT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_log_team_time (kontingen_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach($queries as $sql) $pdo->exec($sql);
    // Kompatibilitas instalasi lama: tambah kolom keputusan dan barcode pengesahan bila belum ada.
    try {
        $hasKeputusan = (bool)$pdo->query("SHOW COLUMNS FROM reg_atlet LIKE 'keputusan'")->fetchColumn();
        if (!$hasKeputusan) {
            $pdo->exec("ALTER TABLE reg_atlet ADD COLUMN keputusan ENUM('boleh','tidak_boleh') NOT NULL DEFAULT 'boleh' AFTER catatan");
        }
        $hasSignBarcode = (bool)$pdo->query("SHOW COLUMNS FROM reg_pengesahan LIKE 'sign_barcode'")->fetchColumn();
        if (!$hasSignBarcode) {
            $pdo->exec("ALTER TABLE reg_pengesahan ADD COLUMN sign_barcode VARCHAR(100) NULL AFTER jabatan");
        }
        $hasQrPayload = (bool)$pdo->query("SHOW COLUMNS FROM reg_pengesahan LIKE 'qr_payload'")->fetchColumn();
        if (!$hasQrPayload) {
            $pdo->exec("ALTER TABLE reg_pengesahan ADD COLUMN qr_payload TEXT NULL AFTER sign_barcode");
        }
    } catch (Throwable $e) {
        error_log('[REG BERKAS SCHEMA V3] ' . $e->getMessage());
    }
}
function rb_ensure_v2_schema(): void {
    global $pdo;
    try {
        if (!(bool)rb_sql("SHOW TABLES LIKE 'reg_atlet'")->fetchColumn()) return;
        $hasKeputusan = (bool)$pdo->query("SHOW COLUMNS FROM reg_atlet LIKE 'keputusan'")->fetchColumn();
        if (!$hasKeputusan) {
            $pdo->exec("ALTER TABLE reg_atlet ADD COLUMN keputusan ENUM('boleh','tidak_boleh') NOT NULL DEFAULT 'boleh' AFTER catatan");
        }
        $hasSignBarcode = (bool)$pdo->query("SHOW COLUMNS FROM reg_pengesahan LIKE 'sign_barcode'")->fetchColumn();
        if (!$hasSignBarcode) {
            $pdo->exec("ALTER TABLE reg_pengesahan ADD COLUMN sign_barcode VARCHAR(100) NULL AFTER jabatan");
        }
        $hasQrPayload = (bool)$pdo->query("SHOW COLUMNS FROM reg_pengesahan LIKE 'qr_payload'")->fetchColumn();
        if (!$hasQrPayload) {
            $pdo->exec("ALTER TABLE reg_pengesahan ADD COLUMN qr_payload TEXT NULL AFTER sign_barcode");
        }
    } catch (Throwable $e) {
        error_log('[REG BERKAS SCHEMA V3] ' . $e->getMessage());
        throw new RuntimeException('Kolom registrasi tambahan belum dapat disiapkan. Periksa izin ALTER TABLE database.');
    }
}
function rb_teams(): array {return rb_sql('SELECT id,nama_kontingen FROM kontingen ORDER BY nama_kontingen')->fetchAll();}
function rb_team(int $id): ?array {return rb_sql('SELECT id,nama_kontingen FROM kontingen WHERE id=?',[$id])->fetch()?:null;}
function rb_fee(int $id): array {return rb_sql('SELECT iuran_lunas,catatan FROM reg_kontingen WHERE kontingen_id=?',[$id])->fetch()?:['iuran_lunas'=>0,'catatan'=>''];}
function rb_players(int $team): array {return rb_sql("SELECT a.id,a.nama_lengkap,a.jenis_kelamin, COALESCE(r.hadir,0) hadir, COALESCE(r.pas_foto,0) pas_foto, COALESCE(r.identitas_kk,0) identitas_kk, COALESCE(r.surat_kesehatan,0) surat_kesehatan, COALESCE(r.bpjs,0) bpjs, COALESCE(r.simperkemi,0) simperkemi, COALESCE(r.surat_pembebasan,0) surat_pembebasan, COALESCE(r.iuran_atlet,0) iuran_atlet, COALESCE(r.catatan,'') catatan, COALESCE(NULLIF(r.keputusan,''),'boleh') keputusan FROM atlet a LEFT JOIN reg_atlet r ON a.id=r.atlet_id WHERE a.kontingen_id=? ORDER BY a.nama_lengkap,a.id",[$team])->fetchAll();}
function rb_missing(array $a, int $fee=1): array {
    $missing=[];foreach(RB_FIELDS as $field=>$label)if((int)($a[$field]??0)!==1)$missing[]=$label;
    if(!$fee)$missing[]='Iuran Kontingen';return $missing;
}
function rb_hash(int $team, array $players, array $fee): string {
    $data=[];foreach($players as $a){$r=['id'=>(int)$a['id'],'nama'=>$a['nama_lengkap']];foreach(RB_HASH_FIELDS as $k)$r[$k]=(int)($a[$k]??0);$r['catatan']=(string)$a['catatan'];$r['keputusan']=((string)($a['keputusan']??'boleh')==='tidak_boleh'?'tidak_boleh':'boleh');$data[]=$r;}
    return hash('sha256',json_encode(['v'=>2,'team'=>$team,'iuran'=>(int)$fee['iuran_lunas'],'catatan'=>(string)$fee['catatan'],'players'=>$data],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}
function rb_state(int $id): array {
    $fee=rb_fee($id);$players=rb_players($id);$hash=rb_hash($id,$players,$fee);
    $sign=rb_sql("SELECT id,penanda_tangan,jabatan,sign_barcode,qr_payload,signed_at FROM reg_pengesahan WHERE kontingen_id=? AND snapshot_hash=? AND status='signed' ORDER BY signed_at DESC,id DESC LIMIT 1",[$id,$hash])->fetch()?:null;
    $final=null;if($sign)$final=rb_sql('SELECT * FROM reg_finalisasi WHERE kontingen_id=? AND pengesahan_id=? AND snapshot_hash=?',[$id,$sign['id'],$hash])->fetch()?:null;
    $ready=0;foreach($players as $p)if(!rb_missing($p,(int)$fee['iuran_lunas']))$ready++;
    return compact('id','fee','players','hash','sign','final','ready');
}
function rb_decision(array $p, array $s): string {
    // Keputusan Panitia bersifat manual per atlet. Default awal = BOLEH MAIN.
    return ((string)($p['keputusan'] ?? 'boleh') === 'tidak_boleh') ? 'TIDAK BOLEH MAIN' : 'BOLEH MAIN';
}
function rb_actor(): int { return (int)($_SESSION['admin_id']??$_SESSION['user_id']??0) ?: 0; }
function rb_log(int $team,?int $athlete,string $kind,string $event,array $data=[]): void {
    rb_sql('INSERT INTO reg_log(kontingen_id,atlet_id,actor_kind,actor_id,aksi,detail) VALUES(?,?,?,?,?,?)',[$team,$athlete,$kind,rb_actor()?:null,$event,json_encode($data,JSON_UNESCAPED_UNICODE)]);
}
function rb_invalidate(int $team): void {rb_sql("UPDATE reg_pengesahan SET status='revoked' WHERE kontingen_id=? AND status IN ('pending','signed')",[$team]);}
function rb_url_with_token(string $token): string {
    $host=(string)($_SERVER['HTTP_HOST']??'localhost');
    if(!preg_match('/^[a-z0-9.:-]+$/i',$host)) $host='localhost';
    $https=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') || (int)($_SERVER['SERVER_PORT']??0)===443;
    $path=(string)($_SERVER['SCRIPT_NAME']??'/registrasi_berkas.php');
    return ($https?'https://':'http://').$host.$path.'?t='.rawurlencode($token);
}
function rb_mobile_sign(): void {
    global $pdo;
    $token=rb_g('t');if(!preg_match('/^[a-f0-9]{40}$/D',$token)){http_response_code(404);rb_page_start('QR tidak ditemukan',true);echo '<div class="card">Tautan pengesahan tidak valid.</div>';rb_page_end();return;}
    if(!rb_ready()){http_response_code(503);exit('Modul registrasi belum disiapkan.');}
    $req=rb_sql('SELECT * FROM reg_pengesahan WHERE token_hash=?',[hash('sha256',$token)])->fetch();
    if(!$req){http_response_code(404);exit('Tautan pengesahan tidak ditemukan.');}
    $team=(int)$req['kontingen_id'];$k=rb_team($team);if(!$k){http_response_code(404);exit('Kontingen tidak ditemukan.');}
    $state=rb_state($team);$error='';$success=false;
    if($_SERVER['REQUEST_METHOD']==='POST'){
        rb_csrf_check();
        $who=rb_num($_POST['manajer_id']??0);
        try{
            $pdo->beginTransaction();
            $locked=rb_sql('SELECT * FROM reg_pengesahan WHERE id=? FOR UPDATE',[$req['id']])->fetch();
            $manager=rb_sql('SELECT id,nama,jabatan FROM manajer_official WHERE id=? AND kontingen_id=?',[$who,$team])->fetch();
            // Baca ulang snapshot setelah lock agar tidak menandatangani data usang.
            $actual=rb_state($team);
            if(!$locked || $locked['status']!=='pending')$error='QR ini telah digunakan atau dibatalkan.';
            elseif(strtotime((string)$locked['expires_at'])<time())$error='QR kedaluwarsa. Minta QR baru.';
            elseif((int)$locked['attempts']>=5)$error='QR terkunci karena terlalu banyak percobaan.';
            elseif(!hash_equals((string)$locked['snapshot_hash'],$actual['hash']))$error='Data atlet/berkas berubah. Minta QR baru.';
            elseif(!$manager)$error='Perwakilan kontingen tidak valid.';
            else{
                // QR yang dipindai adalah QR pengesahan pada record ini. Payload QR sudah
                // disimpan ketika QR dibuat agar QR yang sama dapat ditampilkan kembali.
                $upd=rb_sql("UPDATE reg_pengesahan SET status='signed',manajer_id=?,penanda_tangan=?,jabatan=?,sign_barcode=NULL,signed_at=NOW(),sign_ip=? WHERE id=? AND status='pending'",[(int)$manager['id'],$manager['nama'],$manager['jabatan'],substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),$req['id']]);
                if($upd->rowCount()!==1)throw new RuntimeException('Pengesahan telah berubah.');
                rb_sql('INSERT INTO reg_log(kontingen_id,actor_kind,actor_id,aksi,detail) VALUES(?,?,?,?,?)',[$team,'manajer',$manager['id'],'sahkan_qr',json_encode(['snapshot'=>$actual['hash'],'jumlah_atlet'=>count($actual['players']),'qr_pengesahan'=>true],JSON_UNESCAPED_UNICODE)]);
                $success=true;
            }
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[REG BERKAS SIGN] '.$e->getMessage());$error='Pengesahan gagal diproses. Hubungi panitia.';}
        $req=rb_sql('SELECT * FROM reg_pengesahan WHERE id=?',[$req['id']])->fetch();$state=rb_state($team);
    }
    rb_page_start('Pengesahan Manajer / Official',true);
    echo '<div class="card"><div class="eyebrow">MASSKENSHI • PENGESAHAN DIGITAL REGISTRASI</div><h2>'.rb_e($k['nama_kontingen']).'</h2><p class="muted">Pengesahan ini mencakup daftar atlet dan hasil pemeriksaan administrasi pada saat ini, bukan tanda tangan untuk hasil pertandingan.</p>';
    if($req['status']==='signed')echo '<div class="alert ok"><b>BERHASIL DISAHKAN</b><br>'.rb_e($req['penanda_tangan']).' • '.rb_e($req['jabatan']).'<br>'.rb_e($req['signed_at']).' WIB</div>';
    elseif($req['status']!=='pending' || strtotime($req['expires_at'])<time() || (int)$req['attempts']>=5 || !hash_equals((string)$req['snapshot_hash'],$state['hash']))echo '<div class="alert danger">QR tidak berlaku / sudah kedaluwarsa / data telah berubah. Minta petugas membuat QR baru.</div>';
    else {
        if($error)echo '<div class="alert danger">'.rb_e($error).'</div>';
        echo '<div class="alert warn">'.count($state['players']).' atlet • '.(int)$state['ready'].' administrasi lengkap • Iuran kontingen '.((int)$state['fee']['iuran_lunas']?'LUNAS':'BELUM LUNAS').'</div>';
        echo '<div class="scroll"><table><thead><tr><th>Atlet</th><th>Hasil Pemeriksaan</th></tr></thead><tbody>';
        foreach($state['players'] as $p){$miss=rb_missing($p,(int)$state['fee']['iuran_lunas']);echo '<tr><td>'.rb_e($p['nama_lengkap']).'</td><td>'.rb_e($miss?implode(', ',$miss):'Lengkap').'</td></tr>';}
        echo '</tbody></table></div><form method="post" class="signform"><input type="hidden" name="csrf" value="'.rb_e(rb_csrf()).'">';
        echo '<label>Pilih manajer / official <select name="manajer_id" required><option value="">Pilih nama...</option>';
        $ms=rb_sql("SELECT id,nama,jabatan FROM manajer_official WHERE kontingen_id=? ORDER BY nama",[$team])->fetchAll();
        foreach($ms as $m){
            $label=$m['nama'].' — '.$m['jabatan'];
            echo '<option value="'.(int)$m['id'].'">'.rb_e($label).'</option>';
        }
        echo '</select></label>';
        echo '<div class="muted" style="margin:4px 0 12px">Anda membuka halaman ini dengan memindai QR Pengesahan. Pilih nama perwakilan kontingen, centang persetujuan, lalu sahkan registrasi. QR yang dipindai akan menjadi bukti pengesahan.</div>';
        echo '<label class="agree"><input type="checkbox" required> Saya telah memeriksa daftar atlet dan menyetujui catatan verifikasi di atas.</label><button class="btn green" type="submit">Setujui & Sahkan Registrasi</button></form>';
    }
    echo '</div>';
    rb_page_end();
}
function rb_page_start(string $title,bool $mobile=false): void {
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.rb_e($title).' — MASSKENSHI</title><style>';
    echo <<<'CSS'
:root{color-scheme:light;font-family:system-ui,-apple-system,'Segoe UI',Arial,sans-serif;color:#162f44;background:#f3f6fa;font-size:14px}*{box-sizing:border-box}body{margin:0}.top{background:linear-gradient(110deg,#092747,#08667b);color:#fff;padding:15px max(20px,calc((100% - 1440px)/2));display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.top b{font-size:19px}.top small{display:block;font-size:10px;color:#b3edeb;letter-spacing:1.3px}.top a{color:#fff;padding:9px 12px;text-decoration:none;border-radius:8px}.top a:hover{background:#ffffff20}.container{max-width:1440px;margin:0 auto;padding:22px}.head{display:flex;gap:14px;flex-wrap:wrap;justify-content:space-between;align-items:center;margin:8px 0 18px}h1{margin:0;font-size:25px;color:#102c47}h2{margin:5px 0 13px;color:#0b3553;font-size:20px}.eyebrow{font-weight:800;color:#0c8995;letter-spacing:1px;font-size:10px}.card{background:white;border:1px solid #d9e5ed;border-radius:12px;padding:19px;box-shadow:0 4px 16px #17354a08;margin:0 0 16px}.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}.metric{border-left:4px solid #118b8b;background:white;border-radius:10px;padding:16px;border-top:1px solid #dce6eb;border-bottom:1px solid #dce6eb}.metric b{display:block;color:#11344d;font-size:29px}.metric span{font-size:12px;color:#5e7585}.btn{display:inline-flex;align-items:center;justify-content:center;cursor:pointer;background:#14627c;color:white;border:0;border-radius:8px;text-decoration:none;font-weight:750;padding:10px 14px;font-size:12px;white-space:normal}.btn:hover{opacity:.92}.btn.green{background:#06815d}.btn.red{background:#be543b}.btn.soft{background:#e9f0f6;color:#134961}.btn.ghost{background:#fff;border:1px solid #cddbe4;color:#114660}.btn.small{padding:7px 10px;font-size:11px}.row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.between{justify-content:space-between}.muted{font-size:12px;color:#657c8c;line-height:1.55}.notice,.alert{padding:13px;border-radius:9px;border:1px solid #bedee8;background:#e7f4f6;color:#16516b;margin:10px 0 16px}.ok{background:#e4f7e9;border-color:#a4dec1;color:#087044}.warn{background:#fff5dc;border-color:#f5d47b;color:#82560e}.danger{background:#ffeded;border-color:#ffc5c0;color:#a33332}.scroll{overflow-x:auto;width:100%}table{width:100%;border-collapse:collapse;font-size:12px;min-width:640px}th{background:#123e61;color:white;padding:11px 8px;text-align:left;white-space:nowrap}td{padding:9px 8px;border-bottom:1px solid #e5ebf0;vertical-align:middle}tr:nth-child(even) td{background:#f9fbfd}tr:hover td{background:#f0f7fb}table.compact th,table.compact td{padding:7px 6px}.center{text-align:center}.nowrap{white-space:nowrap}.name{min-width:180px;font-weight:700}.pill{padding:5px 9px;border-radius:30px;background:#e8eff3;color:#506b78;font-size:11px;font-weight:800;display:inline-block}.pill.ok{background:#d9f7e8;color:#096948}.pill.danger{background:#ffe1df;color:#a52f26}.pill.warn{background:#fff1bf;color:#91610d}.pill.neutral{background:#e8eef5;color:#3c5770}input[type=checkbox]{accent-color:#0a8b80;width:18px;height:18px;cursor:pointer}input[type=text],input[type=password],input[type=search],select,textarea{border:1px solid #cddce6;border-radius:7px;padding:9px 10px;font:inherit;background:#fff;max-width:100%}textarea{width:100%;resize:vertical}.athlete-scroll{max-height:68vh;overflow:auto;width:100%;position:relative;border:1px solid #1e293b;border-radius:10px}.checkgrid{min-width:1190px}.checkgrid thead th{position:sticky;top:0;z-index:30;box-shadow:0 1px 0 #334155}.checkgrid .short{min-width:57px;text-align:center}.checkgrid .short input{width:19px;height:19px}.checkgrid input[type=text]{min-width:185px}.checkgrid th{white-space:normal;font-size:10px;text-align:center}.checkgrid th:first-child{text-align:left}.checkgrid td:first-child{min-width:215px}.two{display:grid;grid-template-columns:1.2fr .8fr;gap:13px}.two .card{margin-bottom:12px}.toggle{display:flex;align-items:center;gap:9px;font-size:13px;font-weight:700}.stack{display:flex;flex-direction:column;gap:10px}.stack label,.signform label{display:block;font-weight:700;color:#224660;font-size:13px;margin:8px 0}.signform input[type=password],.signform select{display:block;width:100%;margin:6px 0 10px}.agree{display:flex!important;align-items:center;gap:10px}.signform .btn{width:100%;margin:10px 0}.toolbar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:11px}.qrbox{text-align:center;padding:15px;background:#f4fbfb;border:1px dashed #8ac4cb;border-radius:12px}.qrbox #qr-code{display:grid;place-items:center;margin:10px auto;padding:12px;width:max-content;background:#fff}.qrbox svg{max-width:100%}.qrbox a{overflow-wrap:anywhere}.mini{font-size:11px;color:#628093}.signature{display:grid;grid-template-columns:1fr 1fr;gap:16px;text-align:center;margin:34px 0}.signature.signature-single{grid-template-columns:1fr;max-width:720px;margin:34px auto}.signature b{display:block;margin-top:10px}.signature small{display:block;line-height:1.6}.signature-empty{margin-top:65px;font-weight:800}.signature-barcode{width:min(360px,90%);margin:14px auto 8px;padding:5px;background:#fff;border-radius:7px}.signature-barcode-svg{display:block;width:100%;height:58px}.signature-qr-wrap{margin:14px auto 8px;display:flex;flex-direction:column;align-items:center}.signature-qr-code{display:grid;place-items:center;background:#fff;border-radius:8px;padding:8px;width:max-content;max-width:100%}.signature-qr-code svg{width:145px;height:145px;max-width:100%}.hide-print{}@media(max-width:960px){.cards{grid-template-columns:repeat(2,1fr)}.two{grid-template-columns:1fr}.top{padding:13px 16px}.container{padding:13px}}@media(max-width:460px){.cards{gap:7px}.metric{padding:11px}.metric b{font-size:23px}h1{font-size:22px}}

/* PATCH V2 — DARK THEME MASSKENSHI */
:root{color-scheme:dark;color:#cbd5e1;background:#020617}
body{background:#020617;color:#cbd5e1}
a{color:#7dd3fc}.top{background:linear-gradient(110deg,#0f172a,#111827);border-bottom:1px solid #1f2937;box-shadow:0 10px 30px #0004}.top small{color:#94a3b8}.top a{color:#e2e8f0}.top a:hover{background:#1e293b}
h1,h2{color:#f8fafc}.eyebrow{color:#38bdf8}.card{background:#0f172a;border-color:#1f2937;box-shadow:0 8px 28px #0003}.metric{background:#0f172a;border-color:#1f2937;border-left-color:#ef4444}.metric b{color:#fff}.metric span,.muted,.mini{color:#94a3b8}
.btn{background:#2563eb;color:#fff}.btn.green{background:#059669}.btn.red{background:#dc2626}.btn.soft,.btn.ghost{background:#1e293b;color:#e2e8f0;border:1px solid #334155}.btn:hover{filter:brightness(1.08)}
.notice,.alert{background:#082f49;border-color:#0e7490;color:#bae6fd}.ok{background:#052e2b;border-color:#047857;color:#a7f3d0}.warn{background:#422006;border-color:#a16207;color:#fde68a}.danger{background:#450a0a;border-color:#b91c1c;color:#fecaca}
table{color:#cbd5e1}th{background:#020617;color:#94a3b8;border-bottom:1px solid #334155}td{border-color:#1e293b}tr:nth-child(even) td{background:#0b1220}tr:hover td{background:#111827}
.name{color:#f8fafc}.pill{background:#1e293b;color:#cbd5e1}.pill.ok{background:#064e3b;color:#a7f3d0}.pill.danger{background:#450a0a;color:#fecaca}.pill.warn{background:#451a03;color:#fde68a}.pill.neutral{background:#1e293b;color:#cbd5e1}
input[type=checkbox]{accent-color:#10b981}input[type=text],input[type=password],input[type=search],select,textarea{background:#020617;color:#e2e8f0;border-color:#334155}input::placeholder,textarea::placeholder{color:#64748b}.stack label,.signform label{color:#cbd5e1}.toggle{color:#e2e8f0}
.qrbox{background:#020617;border-color:#0e7490;color:#cbd5e1}.qrbox #qr-code{background:#fff}.signature{color:#cbd5e1}
.decision-select{min-width:150px;font-weight:800;border-radius:8px;padding:8px 10px;background:#052e2b;color:#a7f3d0;border:1px solid #047857}.decision-select:focus{outline:2px solid #38bdf8;outline-offset:1px}
@media print{@page{size:A4 landscape;margin:9mm}body{background:#fff!important;color:#111!important}.top,.hide-print,.btn{display:none!important}.container{max-width:none;padding:0}.card{border:0;box-shadow:none;padding:2px;break-inside:avoid}.scroll{overflow:visible}.athlete-scroll{max-height:none!important;overflow:visible!important;border:0!important}.checkgrid{min-width:0}table{min-width:0;font-size:9px}th{background:#123e61!important;color:#fff!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}th,td{padding:5px 4px}.checkgrid th{font-size:8px}.checkgrid td:first-child{min-width:135px}.checkgrid input[type=text]{min-width:85px}.checkgrid input[type=checkbox]{width:13px;height:13px}.decision-select{background:#fff!important;color:#111!important;border:1px solid #aaa!important}.head{margin:1px 0 7px}h1{font-size:18px}.signature{margin-top:12px}.signature-barcode{width:280px!important;margin:8px auto 5px!important}}
CSS;
    echo '</style></head><body><header class="top"><div><b>◈ MASSKENSHI</b><small>REGISTRASI • BERKAS • IURAN • PENGESAHAN</small></div>';
    // PATCH V7: navigasi atas dihilangkan agar header lebih bersih.
    echo '</header><main class="container"><div class="head"><h1>'.rb_e($title).'</h1><div class="muted">Shorinji Kempo • Data MASSKENSHI</div></div>';
    $flash=rb_info();if($flash)echo '<div class="alert '.($flash['error']?'danger':'ok').'">'.rb_e($flash['message']).'</div>';
}
function rb_page_end(): void {echo '</main></body></html>';}

// -------------------------- ROUTING -----------------------------
// Migrasi ringan V2 dijalankan otomatis agar instalasi lama langsung kompatibel.
if (rb_ready()) { rb_ensure_v2_schema(); }
if($isSignPage){rb_mobile_sign();exit;}

$action=rb_post('act');
if($_SERVER['REQUEST_METHOD']==='POST'){
    rb_csrf_check();
    if($action==='setup'){
        try{rb_setup();rb_flash('Tabel registrasi berhasil disiapkan. Data inti MASSKENSHI tetap utuh.');}catch(Throwable $e){error_log('[REG BERKAS SETUP] '.$e->getMessage());rb_flash('Gagal membuat tabel: periksa hak CREATE TABLE database pada config.php.',true);}rb_go('');
    }
}
if(!rb_ready()){
    rb_page_start('Aktivasi Modul Registrasi');
    echo '<div class="card"><h2>Persiapan pertama</h2><p>Halaman ini menggunakan database MASSKENSHI yang sama. Klik tombol berikut <strong>sekali</strong> untuk membuat tabel <code>reg_*</code> tambahan tanpa mengubah tabel <code>atlet</code>, <code>kontingen</code>, atau <code>manajer_official</code>.</p><p class="muted">Backup database terlebih dahulu. Pengguna database perlu izin membuat tabel saat aktivasi.</p><form method="post"><input type="hidden" name="csrf" value="'.rb_e(rb_csrf()).'"><input type="hidden" name="act" value="setup"><button type="submit" class="btn green">Siapkan Tabel Registrasi</button></form></div>';
    rb_page_end();exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    global $pdo;
    $team=rb_num($_POST['team_id']??0);$existingTeam=rb_team($team);
    if(!$existingTeam){http_response_code(404);exit('Kontingen tidak ditemukan');}
    try{
        if(in_array($action,['save_fee','save_players','new_qr','finalize'],true)){
            $expected=rb_post('state_hash');$current=rb_state($team);
            if(!hash_equals($current['hash'],$expected)){rb_flash('Data telah berubah di perangkat lain. Muat kembali dan periksa sebelum menyimpan.',true);rb_go('?page=team&id='.$team);}
        }
        if($action==='save_fee'){
            $pay=rb_bool($_POST['iuran_lunas']??0);$note=rb_cut(rb_post('catatan'),500);
            $old=rb_fee($team);
            if((int)$old['iuran_lunas']!==$pay || (string)$old['catatan']!==$note){
                $pdo->beginTransaction();
                rb_sql('INSERT INTO reg_kontingen(kontingen_id,iuran_lunas,catatan,updated_by,updated_at) VALUES(?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE iuran_lunas=VALUES(iuran_lunas),catatan=VALUES(catatan),updated_by=VALUES(updated_by),updated_at=NOW()',[$team,$pay,$note,rb_actor()?:null]);
                rb_invalidate($team);rb_log($team,null,'panitia','ubah_iuran_kontingen',['lunas'=>$pay]);$pdo->commit();
                rb_flash('Iuran kontingen disimpan. Pengesahan ulang diperlukan setelah perubahan.');
            }else rb_flash('Tidak ada perubahan status iuran kontingen.');
            rb_go('?page=team&id='.$team);
        }
        if($action==='save_players'){
            $incoming=$_POST['rows']??[];if(!is_array($incoming))$incoming=[];
            $existing=rb_players($team);$changed=[];
            $pdo->beginTransaction();
            foreach($existing as $p){
                $id=(int)$p['id'];$r=$incoming[$id]??[];if(!is_array($r))$r=[];$new=[];
                foreach(RB_FIELDS as $field=>$label)$new[$field]=rb_bool($r[$field]??0);
                $new['catatan']=rb_cut((string)($r['catatan']??''),300);
                $new['keputusan']=((string)($r['keputusan']??'boleh')==='tidak_boleh')?'tidak_boleh':'boleh';
                $different=false;foreach($new as $field=>$val)if((string)$val!==(string)$p[$field]){$different=true;break;}
                if(!$different)continue;
                rb_sql('INSERT INTO reg_atlet(atlet_id,hadir,identitas_kk,surat_kesehatan,bpjs,simperkemi,surat_pembebasan,iuran_atlet,catatan,keputusan,updated_by,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE hadir=VALUES(hadir),identitas_kk=VALUES(identitas_kk),surat_kesehatan=VALUES(surat_kesehatan),bpjs=VALUES(bpjs),simperkemi=VALUES(simperkemi),surat_pembebasan=VALUES(surat_pembebasan),iuran_atlet=VALUES(iuran_atlet),catatan=VALUES(catatan),keputusan=VALUES(keputusan),updated_by=VALUES(updated_by),updated_at=NOW()',[$id,$new['hadir'],$new['identitas_kk'],$new['surat_kesehatan'],$new['bpjs'],$new['simperkemi'],$new['surat_pembebasan'],$new['iuran_atlet'],$new['catatan'],$new['keputusan'],rb_actor()?:null]);
                $changed[]=$id;
            }
            if($changed){rb_invalidate($team);rb_log($team,null,'panitia','verifikasi_atlet',['jumlah'=>count($changed),'atlet_ids'=>$changed]);}
            $pdo->commit();rb_flash($changed?count($changed).' atlet diperbarui. Jika pernah disahkan, manajer wajib mengesahkan ulang.':'Tidak ada perubahan.');rb_go('?page=team&id='.$team);
        }
        if($action==='new_qr'){
            $managerCount=(int)rb_sql("SELECT COUNT(*) FROM manajer_official WHERE kontingen_id=?",[$team])->fetchColumn();
            if(!$managerCount)throw new RuntimeException('Kontingen belum mempunyai perwakilan (manajer/official). Isi melalui portal_official.php terlebih dahulu.');
            if(!count($current['players']))throw new RuntimeException('Kontingen tidak memiliki atlet.');
            $token=bin2hex(random_bytes(20));
            $qrPayload=rb_url_with_token($token);
            $pdo->beginTransaction();rb_sql("UPDATE reg_pengesahan SET status='revoked' WHERE kontingen_id=? AND status='pending'",[$team]);
            rb_sql("INSERT INTO reg_pengesahan(kontingen_id,token_hash,snapshot_hash,status,created_by,expires_at,qr_payload) VALUES(?,?,?,'pending',?,DATE_ADD(NOW(),INTERVAL 15 MINUTE),?)",[$team,hash('sha256',$token),$current['hash'],rb_actor()?:null,$qrPayload]);
            rb_log($team,null,'panitia','buat_qr',['qr_payload_tersimpan'=>true]);$pdo->commit();
            $_SESSION['rb_latest_qr']=['team'=>$team,'token'=>$token,'until'=>time()+900];
            rb_go('?page=team&id='.$team.'&qr=1');
        }
        if($action==='finalize'){
            if(!$current['sign'])throw new RuntimeException('Manajer/official belum mengesahkan versi data terbaru.');
            $note=rb_cut(rb_post('catatan_final'),500);
            $pdo->beginTransaction();rb_sql('INSERT INTO reg_finalisasi(kontingen_id,pengesahan_id,snapshot_hash,final_by,final_at,catatan) VALUES(?,?,?,?,NOW(),?) ON DUPLICATE KEY UPDATE pengesahan_id=VALUES(pengesahan_id),snapshot_hash=VALUES(snapshot_hash),final_by=VALUES(final_by),final_at=NOW(),catatan=VALUES(catatan)',[$team,$current['sign']['id'],$current['hash'],rb_actor(),$note]);rb_log($team,null,'panitia','finalisasi',['pengesahan_id'=>$current['sign']['id']]);$pdo->commit();
            rb_flash('Keputusan telah difinalisasi sesuai pilihan BOLEH MAIN / TIDAK BOLEH MAIN pada masing-masing atlet.');rb_go('?page=team&id='.$team);
        }
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[REG BERKAS] '.$e->getMessage());rb_flash($e instanceof RuntimeException?$e->getMessage():'Proses gagal. Periksa log server.',true);rb_go('?page=team&id='.$team);}
}
$page=rb_g('page');$teams=rb_teams();
if($page==='team'){
    $team=rb_num($_GET['id']??0);$k=rb_team($team);if(!$k){http_response_code(404);exit('Kontingen tidak ditemukan.');}
    $s=rb_state($team);$total=count($s['players']);$missing=$total-$s['ready'];$bolehManual=count(array_filter($s['players'],fn($p)=>rb_decision($p,$s)==='BOLEH MAIN'));
    rb_page_start('Registrasi & Verifikasi Atlet');
    echo '<div class="toolbar hide-print"><a class="btn soft" href="registrasi_berkas.php">← Kembali ke Dashboard</a><button class="btn ghost" onclick="window.print()">Cetak Form</button></div>';
    echo '<div class="card"><div class="eyebrow">KONTINGEN</div><h2>'.rb_e($k['nama_kontingen']).'</h2><div class="row"><span class="pill neutral">'.$total.' atlet</span><span class="pill '.((int)$s['fee']['iuran_lunas']?'ok':'danger').'">Iuran Kontingen: '.((int)$s['fee']['iuran_lunas']?'LUNAS':'BELUM LUNAS').'</span><span class="pill '.($s['sign']?'ok':'warn').'">Pengesahan: '.($s['sign']?rb_e($s['sign']['penanda_tangan']):'Belum sah').'</span><span class="pill '.($s['final']?'ok':'danger').'">Keputusan: '.($s['final']?'Final':'Belum Final').'</span></div></div>';
    echo '<div class="cards"><div class="metric"><b>'.$total.'</b><span>Jumlah Atlet</span></div><div class="metric"><b>'.$s['ready'].'</b><span>Administrasi Lengkap</span></div><div class="metric"><b>'.$missing.'</b><span>Belum Lengkap</span></div><div class="metric"><b>'.$bolehManual.'</b><span>Boleh Main</span></div></div>';
    echo '<div class="two"><div class="card"><h2>Iuran Kontingen</h2><form method="post" id="feeForm"><input type="hidden" name="csrf" value="'.rb_e(rb_csrf()).'"><input type="hidden" name="act" value="save_fee"><input type="hidden" name="team_id" value="'.$team.'"><input type="hidden" name="state_hash" value="'.rb_e($s['hash']).'"><label class="toggle"><input type="checkbox" name="iuran_lunas" value="1" onchange="this.form.submit()" '.((int)$s['fee']['iuran_lunas']?'checked':'').'> LUNAS IURAN KONTINGEN</label><label>Catatan pembayaran</label><textarea name="catatan" rows="2" onchange="this.form.submit()" placeholder="Nomor bukti bayar atau informasi lain">'.rb_e($s['fee']['catatan']).'</textarea><div class="mini" style="margin-top:8px">Perubahan tersimpan otomatis.</div></form></div>';
    echo '<div class="card"><h2>Pengesahan Digital & Keputusan</h2><div class="muted">Perwakilan kontingen mengesahkan seluruh daftar atlet secara digital. Nama, jabatan, dan QR Pengesahan yang dipindai perwakilan akan tampil pada area pengesahan. Panitia kemudian finalisasi keputusan.</div>';
    if($s['sign'])echo '<div class="alert ok">Disahkan oleh <strong>'.rb_e($s['sign']['penanda_tangan']).'</strong> ('.rb_e($s['sign']['signed_at']).' WIB)</div>';
    else echo '<div class="alert warn">Belum ada pengesahan manajer untuk data saat ini.</div>';
    echo '<div class="row hide-print"><form method="post"><input type="hidden" name="csrf" value="'.rb_e(rb_csrf()).'"><input type="hidden" name="act" value="new_qr"><input type="hidden" name="team_id" value="'.$team.'"><input type="hidden" name="state_hash" value="'.rb_e($s['hash']).'"><button class="btn" type="submit">Buat QR Pengesahan</button></form>';
    if($s['sign'])echo '<form method="post" onsubmit="return confirm(\'Finalisasi keputusan berdasarkan verifikasi saat ini?\')"><input type="hidden" name="csrf" value="'.rb_e(rb_csrf()).'"><input type="hidden" name="act" value="finalize"><input type="hidden" name="team_id" value="'.$team.'"><input type="hidden" name="state_hash" value="'.rb_e($s['hash']).'"><button class="btn green" type="submit">Finalisasi Panitia</button></form>';
    echo '</div>';
    $qr=$_SESSION['rb_latest_qr']??null;
    if(rb_g('qr')==='1' && is_array($qr) && (int)($qr['team']??0)===$team && (int)($qr['until']??0)>time()){
        $link=rb_url_with_token($qr['token']);echo '<div class="qrbox"><b>SCAN QR DENGAN HP MANAJER</b><div id="qr-code" data-url="'.rb_e($link).'"></div><small>Aktif selama 15 menit. HP dan server harus saling dapat diakses.</small><p class="mini"><a href="'.rb_e($link).'" target="_blank" rel="noopener noreferrer">'.rb_e($link).'</a></p></div>';
    }
    echo '</div></div>';
    echo '<div class="card"><div class="toolbar"><div><h2>Pemeriksaan Atlet</h2><div class="muted">Centang masing-masing syarat bila sudah diperiksa; kosong berarti belum terpenuhi. Gabungan KTP/KIA/KK diperiksa sebagai satu kelompok.</div></div><input class="hide-print" type="search" id="searchName" placeholder="Cari nama atlet..." oninput="filterNames()"></div>';
    echo '<form method="post" id="athleteForm"><input type="hidden" name="csrf" value="'.rb_e(rb_csrf()).'"><input type="hidden" name="act" value="save_players"><input type="hidden" name="team_id" value="'.$team.'"><input type="hidden" name="state_hash" value="'.rb_e($s['hash']).'">';
    echo '<div class="scroll athlete-scroll"><table class="checkgrid" id="athleteTable"><thead><tr><th>Nama Atlet</th>';
    foreach(RB_FIELDS as $label)echo '<th>'.rb_e($label).'</th>';echo '<th>Catatan Kekurangan</th><th>Keputusan</th></tr></thead><tbody>';
    foreach($s['players'] as $a){$id=(int)$a['id'];$miss=rb_missing($a,(int)$s['fee']['iuran_lunas']);$ok=rb_decision($a,$s)==='BOLEH MAIN';echo '<tr data-name="'.rb_e(strtolower($a['nama_lengkap'])).'"><td class="name">'.rb_e($a['nama_lengkap']).'<br><span class="mini">ID '.$id.' • '.rb_e($a['jenis_kelamin']).'</span></td>';
        foreach(RB_FIELDS as $field=>$label)echo '<td class="short"><input type="checkbox" name="rows['.$id.']['.rb_e($field).']" value="1" '.((int)$a[$field]?'checked':'').' aria-label="'.rb_e($label.' '.$a['nama_lengkap']).'"></td>';
        $keputusanValue=((string)($a['keputusan']??'boleh')==='tidak_boleh')?'tidak_boleh':'boleh';
        echo '<td><input type="text" name="rows['.$id.'][catatan]" value="'.rb_e($a['catatan']).'" placeholder="Catatan berkas..."></td><td><select class="decision-select" name="rows['.$id.'][keputusan]" aria-label="Keputusan '.$a['nama_lengkap'].'"><option value="boleh" '.($keputusanValue==='boleh'?'selected':'').'>BOLEH MAIN</option><option value="tidak_boleh" '.($keputusanValue==='tidak_boleh'?'selected':'').'>TIDAK BOLEH MAIN</option></select><br><span class="mini">'.rb_e($miss?implode(', ',$miss):'Administrasi lengkap').'</span></td></tr>';
    }
    echo '</tbody></table></div><div class="toolbar" style="margin-top:15px"><small class="muted">Perubahan berkas/iuran setelah QR disahkan membatalkan pengesahan sebelumnya. Simpan sebelum membuat QR.</small><button class="btn green hide-print" type="submit">Simpan Verifikasi Semua Atlet</button></div></form></div>';
    $signJob=''; $signQrPayload='';
    if($s['sign']){
        $signJob=(string)($s['sign']['jabatan']??'');
        $signQrPayload=trim((string)($s['sign']['qr_payload']??''));
    }
    echo '<div class="card"><div class="signature signature-single"><div>Manajer / Official Kontingen'.($s['sign']&&$signQrPayload!==''?'<div class="signature-qr-wrap"><div class="signature-qr-code" data-qr-payload="'.rb_e($signQrPayload).'"></div><div class="mini">QR Pengesahan yang dipindai</div></div>':'<div class="signature-empty">(..................................)</div>').'<b>'.($s['sign']?rb_e($s['sign']['penanda_tangan']):'').'</b><small>'.($s['sign']?($signJob!==''?rb_e($signJob).'<br>':'').rb_e($s['sign']['signed_at']).' WIB':'Belum tanda tangan digital').'</small></div></div></div>';
    echo '<script>function filterNames(){const q=document.getElementById("searchName").value.toLowerCase().trim();document.querySelectorAll("#athleteTable tbody tr").forEach(tr=>tr.style.display=(tr.dataset.name||"").includes(q)?"":"none")}</script>';
    if(isset($link) || $signQrPayload !== '') { ?>
<script>
/* Bundled local QR library. QRCode algorithm: Copyright (c) 2009 Kazuhiko Arase (MIT). Original qrcode-terminal package Apache-2.0. */
(function(global){"use strict";
var modules=Object.create(null),cache=Object.create(null);
function req(n){n=n.replace(/^\.\//,"");if(cache[n])return cache[n].exports;if(!modules[n])throw Error("Unknown QR module: "+n);var m={exports:{}};cache[n]=m;modules[n](m,m.exports,req);return m.exports;}
modules["QRMode"]=function(module,exports,require){
module.exports = {
    MODE_NUMBER :       1 << 0,
    MODE_ALPHA_NUM :    1 << 1,
    MODE_8BIT_BYTE :    1 << 2,
    MODE_KANJI :        1 << 3
};

};
modules["QRErrorCorrectLevel"]=function(module,exports,require){
module.exports = {
	L : 1,
	M : 0,
	Q : 3,
	H : 2
};


};
modules["QRMaskPattern"]=function(module,exports,require){
module.exports = {
	PATTERN000 : 0,
	PATTERN001 : 1,
	PATTERN010 : 2,
	PATTERN011 : 3,
	PATTERN100 : 4,
	PATTERN101 : 5,
	PATTERN110 : 6,
	PATTERN111 : 7
};

};
modules["QRMath"]=function(module,exports,require){
var QRMath = {

	glog : function(n) {
	
		if (n < 1) {
			throw new Error("glog(" + n + ")");
		}
		
		return QRMath.LOG_TABLE[n];
	},
	
	gexp : function(n) {
	
		while (n < 0) {
			n += 255;
		}
	
		while (n >= 256) {
			n -= 255;
		}
	
		return QRMath.EXP_TABLE[n];
	},
	
	EXP_TABLE : new Array(256),
	
	LOG_TABLE : new Array(256)

};
	
for (var i = 0; i < 8; i++) {
	QRMath.EXP_TABLE[i] = 1 << i;
}
for (var i = 8; i < 256; i++) {
	QRMath.EXP_TABLE[i] = QRMath.EXP_TABLE[i - 4]
		^ QRMath.EXP_TABLE[i - 5]
		^ QRMath.EXP_TABLE[i - 6]
		^ QRMath.EXP_TABLE[i - 8];
}
for (var i = 0; i < 255; i++) {
	QRMath.LOG_TABLE[QRMath.EXP_TABLE[i] ] = i;
}

module.exports = QRMath;

};
modules["QRPolynomial"]=function(module,exports,require){
var QRMath = require('./QRMath');

function QRPolynomial(num, shift) {
	if (num.length === undefined) {
		throw new Error(num.length + "/" + shift);
	}

	var offset = 0;

	while (offset < num.length && num[offset] === 0) {
		offset++;
	}

	this.num = new Array(num.length - offset + shift);
	for (var i = 0; i < num.length - offset; i++) {
		this.num[i] = num[i + offset];
	}
}

QRPolynomial.prototype = {

	get : function(index) {
		return this.num[index];
	},
	
	getLength : function() {
		return this.num.length;
	},
	
	multiply : function(e) {
	
		var num = new Array(this.getLength() + e.getLength() - 1);
	
		for (var i = 0; i < this.getLength(); i++) {
			for (var j = 0; j < e.getLength(); j++) {
				num[i + j] ^= QRMath.gexp(QRMath.glog(this.get(i) ) + QRMath.glog(e.get(j) ) );
			}
		}
	
		return new QRPolynomial(num, 0);
	},
	
	mod : function(e) {
	
		if (this.getLength() - e.getLength() < 0) {
			return this;
		}
	
		var ratio = QRMath.glog(this.get(0) ) - QRMath.glog(e.get(0) );
	
		var num = new Array(this.getLength() );
		
		for (var i = 0; i < this.getLength(); i++) {
			num[i] = this.get(i);
		}
		
		for (var x = 0; x < e.getLength(); x++) {
			num[x] ^= QRMath.gexp(QRMath.glog(e.get(x) ) + ratio);
		}
	
		// recursive call
		return new QRPolynomial(num, 0).mod(e);
	}
};

module.exports = QRPolynomial;

};
modules["QRRSBlock"]=function(module,exports,require){
var QRErrorCorrectLevel = require('./QRErrorCorrectLevel');

function QRRSBlock(totalCount, dataCount) {
	this.totalCount = totalCount;
	this.dataCount  = dataCount;
}

QRRSBlock.RS_BLOCK_TABLE = [

	// L
	// M
	// Q
	// H

	// 1
	[1, 26, 19],
	[1, 26, 16],
	[1, 26, 13],
	[1, 26, 9],
	
	// 2
	[1, 44, 34],
	[1, 44, 28],
	[1, 44, 22],
	[1, 44, 16],

	// 3
	[1, 70, 55],
	[1, 70, 44],
	[2, 35, 17],
	[2, 35, 13],

	// 4		
	[1, 100, 80],
	[2, 50, 32],
	[2, 50, 24],
	[4, 25, 9],
	
	// 5
	[1, 134, 108],
	[2, 67, 43],
	[2, 33, 15, 2, 34, 16],
	[2, 33, 11, 2, 34, 12],
	
	// 6
	[2, 86, 68],
	[4, 43, 27],
	[4, 43, 19],
	[4, 43, 15],
	
	// 7		
	[2, 98, 78],
	[4, 49, 31],
	[2, 32, 14, 4, 33, 15],
	[4, 39, 13, 1, 40, 14],
	
	// 8
	[2, 121, 97],
	[2, 60, 38, 2, 61, 39],
	[4, 40, 18, 2, 41, 19],
	[4, 40, 14, 2, 41, 15],
	
	// 9
	[2, 146, 116],
	[3, 58, 36, 2, 59, 37],
	[4, 36, 16, 4, 37, 17],
	[4, 36, 12, 4, 37, 13],
	
	// 10		
	[2, 86, 68, 2, 87, 69],
	[4, 69, 43, 1, 70, 44],
	[6, 43, 19, 2, 44, 20],
	[6, 43, 15, 2, 44, 16],

	// 11
	[4, 101, 81],
	[1, 80, 50, 4, 81, 51],
	[4, 50, 22, 4, 51, 23],
	[3, 36, 12, 8, 37, 13],

	// 12
	[2, 116, 92, 2, 117, 93],
	[6, 58, 36, 2, 59, 37],
	[4, 46, 20, 6, 47, 21],
	[7, 42, 14, 4, 43, 15],

	// 13
	[4, 133, 107],
	[8, 59, 37, 1, 60, 38],
	[8, 44, 20, 4, 45, 21],
	[12, 33, 11, 4, 34, 12],

	// 14
	[3, 145, 115, 1, 146, 116],
	[4, 64, 40, 5, 65, 41],
	[11, 36, 16, 5, 37, 17],
	[11, 36, 12, 5, 37, 13],

	// 15
	[5, 109, 87, 1, 110, 88],
	[5, 65, 41, 5, 66, 42],
	[5, 54, 24, 7, 55, 25],
	[11, 36, 12],

	// 16
	[5, 122, 98, 1, 123, 99],
	[7, 73, 45, 3, 74, 46],
	[15, 43, 19, 2, 44, 20],
	[3, 45, 15, 13, 46, 16],

	// 17
	[1, 135, 107, 5, 136, 108],
	[10, 74, 46, 1, 75, 47],
	[1, 50, 22, 15, 51, 23],
	[2, 42, 14, 17, 43, 15],

	// 18
	[5, 150, 120, 1, 151, 121],
	[9, 69, 43, 4, 70, 44],
	[17, 50, 22, 1, 51, 23],
	[2, 42, 14, 19, 43, 15],

	// 19
	[3, 141, 113, 4, 142, 114],
	[3, 70, 44, 11, 71, 45],
	[17, 47, 21, 4, 48, 22],
	[9, 39, 13, 16, 40, 14],

	// 20
	[3, 135, 107, 5, 136, 108],
	[3, 67, 41, 13, 68, 42],
	[15, 54, 24, 5, 55, 25],
	[15, 43, 15, 10, 44, 16],

	// 21
	[4, 144, 116, 4, 145, 117],
	[17, 68, 42],
	[17, 50, 22, 6, 51, 23],
	[19, 46, 16, 6, 47, 17],

	// 22
	[2, 139, 111, 7, 140, 112],
	[17, 74, 46],
	[7, 54, 24, 16, 55, 25],
	[34, 37, 13],

	// 23
	[4, 151, 121, 5, 152, 122],
	[4, 75, 47, 14, 76, 48],
	[11, 54, 24, 14, 55, 25],
	[16, 45, 15, 14, 46, 16],

	// 24
	[6, 147, 117, 4, 148, 118],
	[6, 73, 45, 14, 74, 46],
	[11, 54, 24, 16, 55, 25],
	[30, 46, 16, 2, 47, 17],

	// 25
	[8, 132, 106, 4, 133, 107],
	[8, 75, 47, 13, 76, 48],
	[7, 54, 24, 22, 55, 25],
	[22, 45, 15, 13, 46, 16],

	// 26
	[10, 142, 114, 2, 143, 115],
	[19, 74, 46, 4, 75, 47],
	[28, 50, 22, 6, 51, 23],
	[33, 46, 16, 4, 47, 17],

	// 27
	[8, 152, 122, 4, 153, 123],
	[22, 73, 45, 3, 74, 46],
	[8, 53, 23, 26, 54, 24],
	[12, 45, 15, 28, 46, 16],

	// 28
	[3, 147, 117, 10, 148, 118],
	[3, 73, 45, 23, 74, 46],
	[4, 54, 24, 31, 55, 25],
	[11, 45, 15, 31, 46, 16],

	// 29
	[7, 146, 116, 7, 147, 117],
	[21, 73, 45, 7, 74, 46],
	[1, 53, 23, 37, 54, 24],
	[19, 45, 15, 26, 46, 16],

	// 30
	[5, 145, 115, 10, 146, 116],
	[19, 75, 47, 10, 76, 48],
	[15, 54, 24, 25, 55, 25],
	[23, 45, 15, 25, 46, 16],

	// 31
	[13, 145, 115, 3, 146, 116],
	[2, 74, 46, 29, 75, 47],
	[42, 54, 24, 1, 55, 25],
	[23, 45, 15, 28, 46, 16],

	// 32
	[17, 145, 115],
	[10, 74, 46, 23, 75, 47],
	[10, 54, 24, 35, 55, 25],
	[19, 45, 15, 35, 46, 16],

	// 33
	[17, 145, 115, 1, 146, 116],
	[14, 74, 46, 21, 75, 47],
	[29, 54, 24, 19, 55, 25],
	[11, 45, 15, 46, 46, 16],

	// 34
	[13, 145, 115, 6, 146, 116],
	[14, 74, 46, 23, 75, 47],
	[44, 54, 24, 7, 55, 25],
	[59, 46, 16, 1, 47, 17],

	// 35
	[12, 151, 121, 7, 152, 122],
	[12, 75, 47, 26, 76, 48],
	[39, 54, 24, 14, 55, 25],
	[22, 45, 15, 41, 46, 16],

	// 36
	[6, 151, 121, 14, 152, 122],
	[6, 75, 47, 34, 76, 48],
	[46, 54, 24, 10, 55, 25],
	[2, 45, 15, 64, 46, 16],

	// 37
	[17, 152, 122, 4, 153, 123],
	[29, 74, 46, 14, 75, 47],
	[49, 54, 24, 10, 55, 25],
	[24, 45, 15, 46, 46, 16],

	// 38
	[4, 152, 122, 18, 153, 123],
	[13, 74, 46, 32, 75, 47],
	[48, 54, 24, 14, 55, 25],
	[42, 45, 15, 32, 46, 16],

	// 39
	[20, 147, 117, 4, 148, 118],
	[40, 75, 47, 7, 76, 48],
	[43, 54, 24, 22, 55, 25],
	[10, 45, 15, 67, 46, 16],

	// 40
	[19, 148, 118, 6, 149, 119],
	[18, 75, 47, 31, 76, 48],
	[34, 54, 24, 34, 55, 25],
	[20, 45, 15, 61, 46, 16]
];

QRRSBlock.getRSBlocks = function(typeNumber, errorCorrectLevel) {
	
	var rsBlock = QRRSBlock.getRsBlockTable(typeNumber, errorCorrectLevel);
	
	if (rsBlock === undefined) {
		throw new Error("bad rs block @ typeNumber:" + typeNumber + "/errorCorrectLevel:" + errorCorrectLevel);
	}

	var length = rsBlock.length / 3;
	
	var list = [];
	
	for (var i = 0; i < length; i++) {

		var count = rsBlock[i * 3 + 0];
		var totalCount = rsBlock[i * 3 + 1];
		var dataCount  = rsBlock[i * 3 + 2];

		for (var j = 0; j < count; j++) {
			list.push(new QRRSBlock(totalCount, dataCount) );	
		}
	}
	
	return list;
};

QRRSBlock.getRsBlockTable = function(typeNumber, errorCorrectLevel) {

	switch(errorCorrectLevel) {
	case QRErrorCorrectLevel.L :
		return QRRSBlock.RS_BLOCK_TABLE[(typeNumber - 1) * 4 + 0];
	case QRErrorCorrectLevel.M :
		return QRRSBlock.RS_BLOCK_TABLE[(typeNumber - 1) * 4 + 1];
	case QRErrorCorrectLevel.Q :
		return QRRSBlock.RS_BLOCK_TABLE[(typeNumber - 1) * 4 + 2];
	case QRErrorCorrectLevel.H :
		return QRRSBlock.RS_BLOCK_TABLE[(typeNumber - 1) * 4 + 3];
	default :
		return undefined;
	}
};

module.exports = QRRSBlock;

};
modules["QRBitBuffer"]=function(module,exports,require){
function QRBitBuffer() {
	this.buffer = [];
	this.length = 0;
}

QRBitBuffer.prototype = {

	get : function(index) {
		var bufIndex = Math.floor(index / 8);
		return ( (this.buffer[bufIndex] >>> (7 - index % 8) ) & 1) == 1;
	},
	
	put : function(num, length) {
		for (var i = 0; i < length; i++) {
			this.putBit( ( (num >>> (length - i - 1) ) & 1) == 1);
		}
	},
	
	getLengthInBits : function() {
		return this.length;
	},
	
	putBit : function(bit) {
	
		var bufIndex = Math.floor(this.length / 8);
		if (this.buffer.length <= bufIndex) {
			this.buffer.push(0);
		}
	
		if (bit) {
			this.buffer[bufIndex] |= (0x80 >>> (this.length % 8) );
		}
	
		this.length++;
	}
};

module.exports = QRBitBuffer;

};
modules["QR8bitByte"]=function(module,exports,require){
var QRMode = require('./QRMode');

function QR8bitByte(data) {
	this.mode = QRMode.MODE_8BIT_BYTE;
	this.data = data;
}

QR8bitByte.prototype = {

	getLength : function() {
		return this.data.length;
	},
	
	write : function(buffer) {
		for (var i = 0; i < this.data.length; i++) {
			// not JIS ...
			buffer.put(this.data.charCodeAt(i), 8);
		}
	}
};

module.exports = QR8bitByte;

};
modules["QRUtil"]=function(module,exports,require){
var QRMode = require('./QRMode');
var QRPolynomial = require('./QRPolynomial');
var QRMath = require('./QRMath');
var QRMaskPattern = require('./QRMaskPattern');

var QRUtil = {

    PATTERN_POSITION_TABLE : [
        [],
        [6, 18],
        [6, 22],
        [6, 26],
        [6, 30],
        [6, 34],
        [6, 22, 38],
        [6, 24, 42],
        [6, 26, 46],
        [6, 28, 50],
        [6, 30, 54],        
        [6, 32, 58],
        [6, 34, 62],
        [6, 26, 46, 66],
        [6, 26, 48, 70],
        [6, 26, 50, 74],
        [6, 30, 54, 78],
        [6, 30, 56, 82],
        [6, 30, 58, 86],
        [6, 34, 62, 90],
        [6, 28, 50, 72, 94],
        [6, 26, 50, 74, 98],
        [6, 30, 54, 78, 102],
        [6, 28, 54, 80, 106],
        [6, 32, 58, 84, 110],
        [6, 30, 58, 86, 114],
        [6, 34, 62, 90, 118],
        [6, 26, 50, 74, 98, 122],
        [6, 30, 54, 78, 102, 126],
        [6, 26, 52, 78, 104, 130],
        [6, 30, 56, 82, 108, 134],
        [6, 34, 60, 86, 112, 138],
        [6, 30, 58, 86, 114, 142],
        [6, 34, 62, 90, 118, 146],
        [6, 30, 54, 78, 102, 126, 150],
        [6, 24, 50, 76, 102, 128, 154],
        [6, 28, 54, 80, 106, 132, 158],
        [6, 32, 58, 84, 110, 136, 162],
        [6, 26, 54, 82, 110, 138, 166],
        [6, 30, 58, 86, 114, 142, 170]
    ],

    G15 : (1 << 10) | (1 << 8) | (1 << 5) | (1 << 4) | (1 << 2) | (1 << 1) | (1 << 0),
    G18 : (1 << 12) | (1 << 11) | (1 << 10) | (1 << 9) | (1 << 8) | (1 << 5) | (1 << 2) | (1 << 0),
    G15_MASK : (1 << 14) | (1 << 12) | (1 << 10)    | (1 << 4) | (1 << 1),

    getBCHTypeInfo : function(data) {
        var d = data << 10;
        while (QRUtil.getBCHDigit(d) - QRUtil.getBCHDigit(QRUtil.G15) >= 0) {
            d ^= (QRUtil.G15 << (QRUtil.getBCHDigit(d) - QRUtil.getBCHDigit(QRUtil.G15) ) );    
        }
        return ( (data << 10) | d) ^ QRUtil.G15_MASK;
    },

    getBCHTypeNumber : function(data) {
        var d = data << 12;
        while (QRUtil.getBCHDigit(d) - QRUtil.getBCHDigit(QRUtil.G18) >= 0) {
            d ^= (QRUtil.G18 << (QRUtil.getBCHDigit(d) - QRUtil.getBCHDigit(QRUtil.G18) ) );    
        }
        return (data << 12) | d;
    },

    getBCHDigit : function(data) {

        var digit = 0;

        while (data !== 0) {
            digit++;
            data >>>= 1;
        }

        return digit;
    },

    getPatternPosition : function(typeNumber) {
        return QRUtil.PATTERN_POSITION_TABLE[typeNumber - 1];
    },

    getMask : function(maskPattern, i, j) {
        
        switch (maskPattern) {
            
        case QRMaskPattern.PATTERN000 : return (i + j) % 2 === 0;
        case QRMaskPattern.PATTERN001 : return i % 2 === 0;
        case QRMaskPattern.PATTERN010 : return j % 3 === 0;
        case QRMaskPattern.PATTERN011 : return (i + j) % 3 === 0;
        case QRMaskPattern.PATTERN100 : return (Math.floor(i / 2) + Math.floor(j / 3) ) % 2 === 0;
        case QRMaskPattern.PATTERN101 : return (i * j) % 2 + (i * j) % 3 === 0;
        case QRMaskPattern.PATTERN110 : return ( (i * j) % 2 + (i * j) % 3) % 2 === 0;
        case QRMaskPattern.PATTERN111 : return ( (i * j) % 3 + (i + j) % 2) % 2 === 0;

        default :
            throw new Error("bad maskPattern:" + maskPattern);
        }
    },

    getErrorCorrectPolynomial : function(errorCorrectLength) {

        var a = new QRPolynomial([1], 0);

        for (var i = 0; i < errorCorrectLength; i++) {
            a = a.multiply(new QRPolynomial([1, QRMath.gexp(i)], 0) );
        }

        return a;
    },

    getLengthInBits : function(mode, type) {

        if (1 <= type && type < 10) {

            // 1 - 9

            switch(mode) {
            case QRMode.MODE_NUMBER     : return 10;
            case QRMode.MODE_ALPHA_NUM  : return 9;
            case QRMode.MODE_8BIT_BYTE  : return 8;
            case QRMode.MODE_KANJI      : return 8;
            default :
                throw new Error("mode:" + mode);
            }

        } else if (type < 27) {

            // 10 - 26

            switch(mode) {
            case QRMode.MODE_NUMBER     : return 12;
            case QRMode.MODE_ALPHA_NUM  : return 11;
            case QRMode.MODE_8BIT_BYTE  : return 16;
            case QRMode.MODE_KANJI      : return 10;
            default :
                throw new Error("mode:" + mode);
            }

        } else if (type < 41) {

            // 27 - 40

            switch(mode) {
            case QRMode.MODE_NUMBER     : return 14;
            case QRMode.MODE_ALPHA_NUM  : return 13;
            case QRMode.MODE_8BIT_BYTE  : return 16;
            case QRMode.MODE_KANJI      : return 12;
            default :
                throw new Error("mode:" + mode);
            }

        } else {
            throw new Error("type:" + type);
        }
    },

    getLostPoint : function(qrCode) {
        
        var moduleCount = qrCode.getModuleCount();
        var lostPoint = 0;
        var row = 0; 
        var col = 0;

        
        // LEVEL1
        
        for (row = 0; row < moduleCount; row++) {

            for (col = 0; col < moduleCount; col++) {

                var sameCount = 0;
                var dark = qrCode.isDark(row, col);

                for (var r = -1; r <= 1; r++) {

                    if (row + r < 0 || moduleCount <= row + r) {
                        continue;
                    }

                    for (var c = -1; c <= 1; c++) {

                        if (col + c < 0 || moduleCount <= col + c) {
                            continue;
                        }

                        if (r === 0 && c === 0) {
                            continue;
                        }

                        if (dark === qrCode.isDark(row + r, col + c) ) {
                            sameCount++;
                        }
                    }
                }

                if (sameCount > 5) {
                    lostPoint += (3 + sameCount - 5);
                }
            }
        }

        // LEVEL2

        for (row = 0; row < moduleCount - 1; row++) {
            for (col = 0; col < moduleCount - 1; col++) {
                var count = 0;
                if (qrCode.isDark(row,     col    ) ) count++;
                if (qrCode.isDark(row + 1, col    ) ) count++;
                if (qrCode.isDark(row,     col + 1) ) count++;
                if (qrCode.isDark(row + 1, col + 1) ) count++;
                if (count === 0 || count === 4) {
                    lostPoint += 3;
                }
            }
        }

        // LEVEL3

        for (row = 0; row < moduleCount; row++) {
            for (col = 0; col < moduleCount - 6; col++) {
                if (qrCode.isDark(row, col) && 
                        !qrCode.isDark(row, col + 1) && 
                         qrCode.isDark(row, col + 2) && 
                         qrCode.isDark(row, col + 3) && 
                         qrCode.isDark(row, col + 4) && 
                        !qrCode.isDark(row, col + 5) && 
                         qrCode.isDark(row, col + 6) ) {
                    lostPoint += 40;
                }
            }
        }

        for (col = 0; col < moduleCount; col++) {
            for (row = 0; row < moduleCount - 6; row++) {
                if (qrCode.isDark(row, col) &&
                        !qrCode.isDark(row + 1, col) &&
                         qrCode.isDark(row + 2, col) &&
                         qrCode.isDark(row + 3, col) &&
                         qrCode.isDark(row + 4, col) &&
                        !qrCode.isDark(row + 5, col) &&
                         qrCode.isDark(row + 6, col) ) {
                    lostPoint += 40;
                }
            }
        }

        // LEVEL4
        
        var darkCount = 0;

        for (col = 0; col < moduleCount; col++) {
            for (row = 0; row < moduleCount; row++) {
                if (qrCode.isDark(row, col) ) {
                    darkCount++;
                }
            }
        }
        
        var ratio = Math.abs(100 * darkCount / moduleCount / moduleCount - 50) / 5;
        lostPoint += ratio * 10;

        return lostPoint;       
    }

};

module.exports = QRUtil;

};
modules["index"]=function(module,exports,require){
//---------------------------------------------------------------------
// QRCode for JavaScript
//
// Copyright (c) 2009 Kazuhiko Arase
//
// URL: http://www.d-project.com/
//
// Licensed under the MIT license:
//   http://www.opensource.org/licenses/mit-license.php
//
// The word "QR Code" is registered trademark of 
// DENSO WAVE INCORPORATED
//   http://www.denso-wave.com/qrcode/faqpatent-e.html
//
//---------------------------------------------------------------------
// Modified to work in node for this project (and some refactoring)
//---------------------------------------------------------------------

var QR8bitByte = require('./QR8bitByte');
var QRUtil = require('./QRUtil');
var QRPolynomial = require('./QRPolynomial');
var QRRSBlock = require('./QRRSBlock');
var QRBitBuffer = require('./QRBitBuffer');

function QRCode(typeNumber, errorCorrectLevel) {
	this.typeNumber = typeNumber;
	this.errorCorrectLevel = errorCorrectLevel;
	this.modules = null;
	this.moduleCount = 0;
	this.dataCache = null;
	this.dataList = [];
}

QRCode.prototype = {
	
	addData : function(data) {
		var newData = new QR8bitByte(data);
		this.dataList.push(newData);
		this.dataCache = null;
	},
	
	isDark : function(row, col) {
		if (row < 0 || this.moduleCount <= row || col < 0 || this.moduleCount <= col) {
			throw new Error(row + "," + col);
		}
		return this.modules[row][col];
	},

	getModuleCount : function() {
		return this.moduleCount;
	},
	
	make : function() {
		// Calculate automatically typeNumber if provided is < 1
		if (this.typeNumber < 1 ){
			var typeNumber = 1;
			for (typeNumber = 1; typeNumber < 40; typeNumber++) {
				var rsBlocks = QRRSBlock.getRSBlocks(typeNumber, this.errorCorrectLevel);

				var buffer = new QRBitBuffer();
				var totalDataCount = 0;
				for (var i = 0; i < rsBlocks.length; i++) {
					totalDataCount += rsBlocks[i].dataCount;
				}

				for (var x = 0; x < this.dataList.length; x++) {
					var data = this.dataList[x];
					buffer.put(data.mode, 4);
					buffer.put(data.getLength(), QRUtil.getLengthInBits(data.mode, typeNumber) );
					data.write(buffer);
				}
				if (buffer.getLengthInBits() <= totalDataCount * 8)
					break;
			}
			this.typeNumber = typeNumber;
		}
		this.makeImpl(false, this.getBestMaskPattern() );
	},
	
	makeImpl : function(test, maskPattern) {
		
		this.moduleCount = this.typeNumber * 4 + 17;
		this.modules = new Array(this.moduleCount);
		
		for (var row = 0; row < this.moduleCount; row++) {
			
			this.modules[row] = new Array(this.moduleCount);
			
			for (var col = 0; col < this.moduleCount; col++) {
				this.modules[row][col] = null;//(col + row) % 3;
			}
		}
	
		this.setupPositionProbePattern(0, 0);
		this.setupPositionProbePattern(this.moduleCount - 7, 0);
		this.setupPositionProbePattern(0, this.moduleCount - 7);
		this.setupPositionAdjustPattern();
		this.setupTimingPattern();
		this.setupTypeInfo(test, maskPattern);
		
		if (this.typeNumber >= 7) {
			this.setupTypeNumber(test);
		}
	
		if (this.dataCache === null) {
			this.dataCache = QRCode.createData(this.typeNumber, this.errorCorrectLevel, this.dataList);
		}
	
		this.mapData(this.dataCache, maskPattern);
	},

	setupPositionProbePattern : function(row, col)  {
		
		for (var r = -1; r <= 7; r++) {
			
			if (row + r <= -1 || this.moduleCount <= row + r) continue;
			
			for (var c = -1; c <= 7; c++) {
				
				if (col + c <= -1 || this.moduleCount <= col + c) continue;
				
				if ( (0 <= r && r <= 6 && (c === 0 || c === 6) ) || 
                     (0 <= c && c <= 6 && (r === 0 || r === 6) ) || 
                     (2 <= r && r <= 4 && 2 <= c && c <= 4) ) {
					this.modules[row + r][col + c] = true;
				} else {
					this.modules[row + r][col + c] = false;
				}
			}		
		}		
	},
	
	getBestMaskPattern : function() {
	
		var minLostPoint = 0;
		var pattern = 0;
	
		for (var i = 0; i < 8; i++) {
			
			this.makeImpl(true, i);
	
			var lostPoint = QRUtil.getLostPoint(this);
	
			if (i === 0 || minLostPoint >  lostPoint) {
				minLostPoint = lostPoint;
				pattern = i;
			}
		}
	
		return pattern;
	},
	
	createMovieClip : function(target_mc, instance_name, depth) {
	
		var qr_mc = target_mc.createEmptyMovieClip(instance_name, depth);
		var cs = 1;
	
		this.make();

		for (var row = 0; row < this.modules.length; row++) {
			
			var y = row * cs;
			
			for (var col = 0; col < this.modules[row].length; col++) {
	
				var x = col * cs;
				var dark = this.modules[row][col];
			
				if (dark) {
					qr_mc.beginFill(0, 100);
					qr_mc.moveTo(x, y);
					qr_mc.lineTo(x + cs, y);
					qr_mc.lineTo(x + cs, y + cs);
					qr_mc.lineTo(x, y + cs);
					qr_mc.endFill();
				}
			}
		}
		
		return qr_mc;
	},

	setupTimingPattern : function() {
		
		for (var r = 8; r < this.moduleCount - 8; r++) {
			if (this.modules[r][6] !== null) {
				continue;
			}
			this.modules[r][6] = (r % 2 === 0);
		}
	
		for (var c = 8; c < this.moduleCount - 8; c++) {
			if (this.modules[6][c] !== null) {
				continue;
			}
			this.modules[6][c] = (c % 2 === 0);
		}
	},
	
	setupPositionAdjustPattern : function() {
	
		var pos = QRUtil.getPatternPosition(this.typeNumber);
		
		for (var i = 0; i < pos.length; i++) {
		
			for (var j = 0; j < pos.length; j++) {
			
				var row = pos[i];
				var col = pos[j];
				
				if (this.modules[row][col] !== null) {
					continue;
				}
				
				for (var r = -2; r <= 2; r++) {
				
					for (var c = -2; c <= 2; c++) {
					
						if (Math.abs(r) === 2 || 
                            Math.abs(c) === 2 ||
                            (r === 0 && c === 0) ) {
							this.modules[row + r][col + c] = true;
						} else {
							this.modules[row + r][col + c] = false;
						}
					}
				}
			}
		}
	},
	
	setupTypeNumber : function(test) {
	
		var bits = QRUtil.getBCHTypeNumber(this.typeNumber);
        var mod;
	
		for (var i = 0; i < 18; i++) {
			mod = (!test && ( (bits >> i) & 1) === 1);
			this.modules[Math.floor(i / 3)][i % 3 + this.moduleCount - 8 - 3] = mod;
		}
	
		for (var x = 0; x < 18; x++) {
			mod = (!test && ( (bits >> x) & 1) === 1);
			this.modules[x % 3 + this.moduleCount - 8 - 3][Math.floor(x / 3)] = mod;
		}
	},
	
	setupTypeInfo : function(test, maskPattern) {
	
		var data = (this.errorCorrectLevel << 3) | maskPattern;
		var bits = QRUtil.getBCHTypeInfo(data);
        var mod;
	
		// vertical		
		for (var v = 0; v < 15; v++) {
	
			mod = (!test && ( (bits >> v) & 1) === 1);
	
			if (v < 6) {
				this.modules[v][8] = mod;
			} else if (v < 8) {
				this.modules[v + 1][8] = mod;
			} else {
				this.modules[this.moduleCount - 15 + v][8] = mod;
			}
		}
	
		// horizontal
		for (var h = 0; h < 15; h++) {
	
			mod = (!test && ( (bits >> h) & 1) === 1);
			
			if (h < 8) {
				this.modules[8][this.moduleCount - h - 1] = mod;
			} else if (h < 9) {
				this.modules[8][15 - h - 1 + 1] = mod;
			} else {
				this.modules[8][15 - h - 1] = mod;
			}
		}
	
		// fixed module
		this.modules[this.moduleCount - 8][8] = (!test);
	
	},
	
	mapData : function(data, maskPattern) {
		
		var inc = -1;
		var row = this.moduleCount - 1;
		var bitIndex = 7;
		var byteIndex = 0;
		
		for (var col = this.moduleCount - 1; col > 0; col -= 2) {
	
			if (col === 6) col--;
	
			while (true) {
	
				for (var c = 0; c < 2; c++) {
					
					if (this.modules[row][col - c] === null) {
						
						var dark = false;
	
						if (byteIndex < data.length) {
							dark = ( ( (data[byteIndex] >>> bitIndex) & 1) === 1);
						}
	
						var mask = QRUtil.getMask(maskPattern, row, col - c);
	
						if (mask) {
							dark = !dark;
						}
						
						this.modules[row][col - c] = dark;
						bitIndex--;
	
						if (bitIndex === -1) {
							byteIndex++;
							bitIndex = 7;
						}
					}
				}
								
				row += inc;
	
				if (row < 0 || this.moduleCount <= row) {
					row -= inc;
					inc = -inc;
					break;
				}
			}
		}
		
	}

};

QRCode.PAD0 = 0xEC;
QRCode.PAD1 = 0x11;

QRCode.createData = function(typeNumber, errorCorrectLevel, dataList) {
	
	var rsBlocks = QRRSBlock.getRSBlocks(typeNumber, errorCorrectLevel);
	
	var buffer = new QRBitBuffer();
	
	for (var i = 0; i < dataList.length; i++) {
		var data = dataList[i];
		buffer.put(data.mode, 4);
		buffer.put(data.getLength(), QRUtil.getLengthInBits(data.mode, typeNumber) );
		data.write(buffer);
	}

	// calc num max data.
	var totalDataCount = 0;
	for (var x = 0; x < rsBlocks.length; x++) {
		totalDataCount += rsBlocks[x].dataCount;
	}

	if (buffer.getLengthInBits() > totalDataCount * 8) {
		throw new Error("code length overflow. (" + 
            buffer.getLengthInBits() + 
            ">" +  
            totalDataCount * 8 + 
            ")");
	}

	// end code
	if (buffer.getLengthInBits() + 4 <= totalDataCount * 8) {
		buffer.put(0, 4);
	}

	// padding
	while (buffer.getLengthInBits() % 8 !== 0) {
		buffer.putBit(false);
	}

	// padding
	while (true) {
		
		if (buffer.getLengthInBits() >= totalDataCount * 8) {
			break;
		}
		buffer.put(QRCode.PAD0, 8);
		
		if (buffer.getLengthInBits() >= totalDataCount * 8) {
			break;
		}
		buffer.put(QRCode.PAD1, 8);
	}

	return QRCode.createBytes(buffer, rsBlocks);
};

QRCode.createBytes = function(buffer, rsBlocks) {

	var offset = 0;
	
	var maxDcCount = 0;
	var maxEcCount = 0;
	
	var dcdata = new Array(rsBlocks.length);
	var ecdata = new Array(rsBlocks.length);
	
	for (var r = 0; r < rsBlocks.length; r++) {

		var dcCount = rsBlocks[r].dataCount;
		var ecCount = rsBlocks[r].totalCount - dcCount;

		maxDcCount = Math.max(maxDcCount, dcCount);
		maxEcCount = Math.max(maxEcCount, ecCount);
		
		dcdata[r] = new Array(dcCount);
		
		for (var i = 0; i < dcdata[r].length; i++) {
			dcdata[r][i] = 0xff & buffer.buffer[i + offset];
		}
		offset += dcCount;
		
		var rsPoly = QRUtil.getErrorCorrectPolynomial(ecCount);
		var rawPoly = new QRPolynomial(dcdata[r], rsPoly.getLength() - 1);

		var modPoly = rawPoly.mod(rsPoly);
		ecdata[r] = new Array(rsPoly.getLength() - 1);
		for (var x = 0; x < ecdata[r].length; x++) {
            var modIndex = x + modPoly.getLength() - ecdata[r].length;
			ecdata[r][x] = (modIndex >= 0)? modPoly.get(modIndex) : 0;
		}

	}
	
	var totalCodeCount = 0;
	for (var y = 0; y < rsBlocks.length; y++) {
		totalCodeCount += rsBlocks[y].totalCount;
	}

	var data = new Array(totalCodeCount);
	var index = 0;

	for (var z = 0; z < maxDcCount; z++) {
		for (var s = 0; s < rsBlocks.length; s++) {
			if (z < dcdata[s].length) {
				data[index++] = dcdata[s][z];
			}
		}
	}

	for (var xx = 0; xx < maxEcCount; xx++) {
		for (var t = 0; t < rsBlocks.length; t++) {
			if (xx < ecdata[t].length) {
				data[index++] = ecdata[t][xx];
			}
		}
	}

	return data;

};

module.exports = QRCode;

};
function make(svgElement,url){if(!svgElement||!url)return;var QR=req("index"),Level=req("QRErrorCorrectLevel");var qr=new QR(0,Level.M);qr.addData(url);qr.make();var n=qr.getModuleCount(),ns="http://www.w3.org/2000/svg", svg=document.createElementNS(ns,"svg");svg.setAttribute("viewBox","0 0 "+(n+8)+" "+(n+8));svg.setAttribute("width","220");svg.setAttribute("height","220");svg.setAttribute("shape-rendering","crispEdges");svg.setAttribute("role","img");svg.setAttribute("aria-label","QR code pengesahan manajer");var bg=document.createElementNS(ns,"rect");bg.setAttribute("width",n+8);bg.setAttribute("height",n+8);bg.setAttribute("fill","#fff");svg.appendChild(bg);var path=[];for(var y=0;y<n;y++){for(var x=0;x<n;x++){if(qr.isDark(y,x))path.push("M"+(x+4)+" "+(y+4)+"h1v1h-1z");}}var p=document.createElementNS(ns,"path");p.setAttribute("d",path.join(""));p.setAttribute("fill","#111");svg.appendChild(p);svgElement.innerHTML="";svgElement.appendChild(svg);}global.QRMatrixMaker={create:make,QR:req("index"),levels:req("QRErrorCorrectLevel")};if(typeof document!=="undefined"){function go(){var el=document.getElementById("qr-code");if(el)make(el,el.dataset.url||"");document.querySelectorAll(".signature-qr-code[data-qr-payload]").forEach(function(q){make(q,q.dataset.qrPayload||"");});}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",go);else go();}
})(typeof window!=="undefined"?window:this);
</script>
<?php }
    rb_page_end();
}
elseif($page==='rekap'){
    rb_page_start('Rekap Semua Registrasi');
    $rekapRows=[];$jumlahKontingenBelumLunas=0;$jumlahAtletChecklist=0;$jumlahAtletTidakBoleh=0;
    foreach($teams as $k){
        $s=rb_state((int)$k['id']);$teamId=(int)$k['id'];$teamName=(string)$k['nama_kontingen'];
        if(!(int)$s['fee']['iuran_lunas']){
            $jumlahKontingenBelumLunas++;
            $rekapRows[]=['jenis'=>'KONTINGEN','kontingen'=>$teamName,'team_id'=>$teamId,'nama'=>$teamName,'masalah'=>'Iuran Kontingen Belum Lunas','iuran'=>'BELUM LUNAS','keputusan'=>'-'];
        }
        foreach($s['players'] as $p){
            $missingFields=[];foreach(RB_FIELDS as $field=>$label)if((int)($p[$field]??0)!==1)$missingFields[]=$label;
            $dec=rb_decision($p,$s);
            if($missingFields || $dec==='TIDAK BOLEH MAIN'){
                if($missingFields)$jumlahAtletChecklist++;if($dec==='TIDAK BOLEH MAIN')$jumlahAtletTidakBoleh++;
                $parts=[];if($missingFields)$parts[]='Checklist: '.implode(', ',$missingFields);if($dec==='TIDAK BOLEH MAIN')$parts[]='Keputusan: TIDAK BOLEH MAIN';
                $rekapRows[]=['jenis'=>'ATLET','kontingen'=>$teamName,'team_id'=>$teamId,'nama'=>(string)$p['nama_lengkap'],'masalah'=>implode(' • ',$parts),'iuran'=>(int)$s['fee']['iuran_lunas']?'LUNAS':'BELUM LUNAS','keputusan'=>$dec];
            }
        }
    }
    echo '<div class="toolbar hide-print"><a class="btn soft" href="registrasi_berkas.php">← Kembali ke Registrasi</a><button type="button" class="btn green" onclick="window.print()">🖨️ Cetak Rekap</button></div>';
    echo '<div class="cards"><div class="metric"><b>'.count($rekapRows).'</b><span>Total Baris Masalah</span></div><div class="metric"><b>'.$jumlahKontingenBelumLunas.'</b><span>Kontingen Belum Lunas</span></div><div class="metric"><b>'.$jumlahAtletChecklist.'</b><span>Atlet Checklist Belum Lengkap</span></div><div class="metric"><b>'.$jumlahAtletTidakBoleh.'</b><span>Atlet Tidak Boleh Main</span></div></div>';
    echo '<div class="card"><div class="toolbar"><div><h2>Rekap Semua Kekurangan Registrasi</h2><div class="muted">Gabungan seluruh kontingen yang belum lunas dan seluruh atlet yang checklist-nya belum lengkap atau diputuskan TIDAK BOLEH MAIN.</div></div><input class="hide-print" type="search" id="rekapSearch" placeholder="Cari kontingen / atlet / kekurangan..." oninput="filterRecap()"></div>';
    echo '<div class="scroll athlete-scroll"><table id="rekapTable" class="checkgrid compact"><thead><tr><th>No</th><th>Jenis</th><th>Kontingen</th><th>Nama / Objek</th><th>Kekurangan / Belum Terpenuhi</th><th>Iuran Kontingen</th><th>Keputusan</th><th class="hide-print">Aksi</th></tr></thead><tbody>';
    if($rekapRows){$no=0;foreach($rekapRows as $r){$no++;$isTeam=$r['jenis']==='KONTINGEN';$iuranOk=$r['iuran']==='LUNAS';$decisionClass=$r['keputusan']==='TIDAK BOLEH MAIN'?'danger':($r['keputusan']==='BOLEH MAIN'?'ok':'neutral');echo '<tr><td class="center">'.$no.'</td><td><span class="pill '.($isTeam?'warn':'neutral').'">'.rb_e($r['jenis']).'</span></td><td>'.rb_e($r['kontingen']).'</td><td><strong>'.rb_e($r['nama']).'</strong></td><td>'.rb_e($r['masalah']).'</td><td><span class="pill '.($iuranOk?'ok':'danger').'">'.rb_e($r['iuran']).'</span></td><td><span class="pill '.$decisionClass.'">'.rb_e($r['keputusan']).'</span></td><td class="hide-print"><a class="btn small" href="?page=team&id='.(int)$r['team_id'].'">Periksa</a></td></tr>';}}
    else echo '<tr><td colspan="8" class="center">Semua checklist atlet lengkap dan seluruh kontingen tercatat lunas.</td></tr>';
    echo '</tbody></table></div></div><script>function filterRecap(){const q=document.getElementById("rekapSearch").value.toLowerCase().trim();document.querySelectorAll("#rekapTable tbody tr").forEach(r=>r.style.display=r.innerText.toLowerCase().includes(q)?"":"none")}</script>';
    rb_page_end();
}
else{
    rb_page_start('Dashboard Registrasi MASSKENSHI');
    $nTeam=count($teams);$nPlayers=0;$nPaid=0;$nReady=0;$nAllowed=0;$states=[];
    foreach($teams as $t){$s=rb_state((int)$t['id']);$states[]=['t'=>$t,'s'=>$s];$nPlayers+=count($s['players']);$nPaid+=(int)$s['fee']['iuran_lunas'];$nReady+=$s['ready'];$nAllowed+=count(array_filter($s['players'],fn($p)=>rb_decision($p,$s)==='BOLEH MAIN'));}
    echo '<div class="cards"><div class="metric"><b>'.$nTeam.'</b><span>Total Kontingen</span></div><div class="metric"><b>'.($nTeam-$nPaid).'</b><span>Kontingen Belum Bayar</span></div><div class="metric"><b>'.($nPlayers-$nReady).'</b><span>Atlet Belum Lengkap</span></div><div class="metric"><b>'.$nAllowed.' / '.$nPlayers.'</b><span>BOLEH MAIN</span></div></div>';
    echo '<div class="card"><div class="toolbar"><div><h2>Monitoring Per Kontingen</h2><div class="muted">Periksa administrasi per kontingen. Status SUDAH PERIKSA muncul setelah QR pengesahan telah disahkan oleh perwakilan kontingen.</div></div><div class="row"><input type="search" id="teamSearch" placeholder="Cari kontingen..." oninput="filterTeams()"><a class="btn" href="?page=rekap">Lihat Rekap Semua</a></div></div><div class="scroll"><table id="teamTable"><thead><tr><th>Kontingen</th><th>Atlet</th><th>Iuran Kontingen</th><th>Atlet Lengkap</th><th>QR Manajer</th><th>Boleh Main</th><th>Aksi</th></tr></thead><tbody>';
    foreach($states as $item){$t=$item['t'];$s=$item['s'];$n=count($s['players']);$allowed=count(array_filter($s['players'],fn($p)=>rb_decision($p,$s)==='BOLEH MAIN'));
        $aksiLabel=$s['sign']?'SUDAH PERIKSA':'Periksa';
        $aksiClass=$s['sign']?'btn green small':'btn small';
        echo '<tr><td><strong>'.rb_e($t['nama_kontingen']).'</strong></td><td>'.$n.'</td><td><span class="pill '.((int)$s['fee']['iuran_lunas']?'ok':'danger').'">'.((int)$s['fee']['iuran_lunas']?'LUNAS':'BELUM LUNAS').'</span></td><td>'.$s['ready'].' / '.$n.'</td><td><span class="pill '.($s['sign']?'ok':'warn').'">'.($s['sign']?'SAH':'BELUM').'</span></td><td>'.$allowed.'</td><td><a class="'.$aksiClass.'" href="?page=team&id='.(int)$t['id'].'">'.$aksiLabel.'</a></td></tr>';
    }
    echo '</tbody></table></div></div></div><script>function filterTeams(){const q=document.getElementById("teamSearch").value.toLowerCase();document.querySelectorAll("#teamTable tbody tr").forEach(tr=>tr.style.display=tr.innerText.toLowerCase().includes(q)?"":"none")}</script>';
    rb_page_end();
}
