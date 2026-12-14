<?php
// checking_peserta.php
// MASSKENSHI V84 - AUTHORITATIVE SOURCE + MULTI TEAM EMBU SAFE
// Modul checking kelengkapan peserta tanpa mengubah struktur tabel yang sudah ada.

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

// V83: produksi aman - detail error hanya ke server log.

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: same-origin');

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function xe($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function norm($value): string {
    return strtolower(trim((string)$value));
}

function isFilled($value): bool {
    $v = trim((string)$value);
    if ($v === '') return false;
    $n = strtolower($v);
    return !in_array($n, ['-', 'null', 'none', 'tidak ada', 'belum', 'belum diisi'], true);
}

function pathInside(string $path, string $base): bool {
    $rp = realpath($path);
    $rb = realpath($base);
    if ($rp === false || $rb === false) return false;
    $rp = rtrim(str_replace('\\', '/', $rp), '/');
    $rb = rtrim(str_replace('\\', '/', $rb), '/');
    return $rp === $rb || str_starts_with($rp . '/', $rb . '/');
}

function localFileState($value): string {
    if (!isFilled($value)) return 'missing';
    $v = trim((string)$value);

    // URL/data URI tercatat tetapi tidak dinyatakan READY tanpa verifikasi fisik lokal.
    if (preg_match('~^https?://~i', $v) || str_starts_with(strtolower($v), 'data:')) {
        return 'recorded';
    }

    $clean = ltrim(str_replace('\\', '/', $v), '/');
    $candidates = [
        __DIR__ . '/' . $clean,
        __DIR__ . '/uploads/' . basename($clean),
    ];
    foreach ($candidates as $path) {
        if (!is_file($path)) continue;
        if (pathInside($path, __DIR__) || pathInside($path, __DIR__ . '/uploads')) return 'ok';
    }
    // Nilai ada di DB tetapi file lokal tidak ditemukan dari lokasi aplikasi yang diizinkan.
    return 'recorded';
}

function detectedColumns(array $columns, array $candidates): array {
    $lookup = [];
    foreach ($columns as $c) $lookup[norm($c)] = $c;
    $out = [];
    foreach ($candidates as $candidate) {
        $key = norm($candidate);
        if (isset($lookup[$key])) $out[] = $lookup[$key];
    }
    return array_values(array_unique($out));
}

function spreadsheetSafe($value): string {
    $v = (string)$value;
    if ($v !== '' && preg_match('/^[=+\-@\t\r]/u', $v)) return "'" . $v;
    return $v;
}

function detectColumn(array $columns, array $candidates): ?string {
    $lookup = [];
    foreach ($columns as $c) $lookup[norm($c)] = $c;
    foreach ($candidates as $candidate) {
        $key = norm($candidate);
        if (isset($lookup[$key])) return $lookup[$key];
    }
    return null;
}

function isRandori(array $row): bool {
    $jenis = norm($row['jenis_lomba'] ?? '');
    $kat = norm($row['kategori_tanding'] ?? '');
    return $jenis === 'randori' || str_contains($kat, 'randori');
}


$errors = [];
$warnings = [];

// ============================================================
// 1. DETEKSI STRUKTUR TABEL ATLET & PEMETAAN
// ============================================================
$atletColumns = [];
try {
    $st = $pdo->query("SHOW COLUMNS FROM atlet");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $col) {
        if (!empty($col['Field'])) $atletColumns[] = $col['Field'];
    }
} catch (Throwable $e) {
    error_log('V83 checking_peserta atlet columns: ' . $e->getMessage());
    $errors[] = 'Tidak dapat membaca struktur tabel atlet. Periksa log server.';
}

$pbnColumns = [];
try {
    $st = $pdo->query("SHOW COLUMNS FROM pemetaan_by_name");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $col) {
        if (!empty($col['Field'])) $pbnColumns[] = $col['Field'];
    }
} catch (Throwable $e) {
    error_log('V83 checking_peserta pbn columns: ' . $e->getMessage());
    $errors[] = 'Tidak dapat membaca struktur tabel pemetaan peserta. Periksa log server.';
}

$paColumns = [];
try {
    $st = $pdo->query("SHOW COLUMNS FROM pendaftaran_atlet");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $col) {
        if (!empty($col['Field'])) $paColumns[] = $col['Field'];
    }
} catch (Throwable $e) {
    error_log('V84 checking_peserta pendaftaran_atlet columns: ' . $e->getMessage());
    $errors[] = 'Tidak dapat membaca struktur tabel pendaftaran_atlet. Periksa log server.';
}

// V83 - Ketentuan berkas:
// - Identitas WAJIB, tetapi cukup SALAH SATU: KTP/KIA/Akta/KK.
// - Surat Kesehatan = CEK FISIK, tidak menggagalkan READY.
// - Berkas wajib lain tetap harus tersedia.
$docRequirements = [
    'foto_atlet' => [
        'label' => 'Pas Foto',
        'required' => true,
        'candidates' => ['foto_atlet', 'foto'],
    ],
    'identitas' => [
        'label' => 'Identitas (KTP/KIA/Akta/KK)',
        'required' => true,
        'any_of' => true,
        'candidates' => [
            'berkas_ktp', 'file_identitas', 'file_ktp', 'foto_ktp', 'ktp',
            'file_kia', 'foto_kia', 'kia',
            'file_akta', 'akta_kelahiran', 'file_akta_kelahiran', 'akta',
            'file_kk', 'foto_kk', 'dokumen_kk', 'kartu_keluarga', 'kk'
        ],
    ],
    'surat_sehat' => [
        'label' => 'Surat Kesehatan',
        'required' => false,
        'candidates' => ['surat_ket_sehat', 'file_surat_sehat'],
    ],
    'bpjs' => [
        'label' => 'BPJS',
        'required' => true,
        'candidates' => ['scan_bpjs', 'file_bpjs'],
    ],
    'simperkemi' => [
        'label' => 'SIMPERKEMI',
        'required' => true,
        'candidates' => ['simperkemi', 'file_simperkemi'],
    ],
    'surat_pembebasan' => [
        'label' => 'Surat Pembebasan',
        'required' => true,
        'candidates' => ['surat_pembebasan', 'file_surat_pembebasan'],
    ],
];

$detectedDocs = [];
$undetectedDocs = [];
$undetectedRequiredDocs = [];
foreach ($docRequirements as $key => $def) {
    $columns = detectedColumns($atletColumns, $def['candidates']);
    $detectedDocs[$key] = [
        'label' => $def['label'],
        'columns' => $columns,
        'column' => $columns[0] ?? null, // kompatibilitas tampilan lama
        'required' => (bool)($def['required'] ?? false),
        'any_of' => (bool)($def['any_of'] ?? false),
    ];
    if (!$columns) {
        $undetectedDocs[] = $def['label'];
        if (!empty($def['required'])) $undetectedRequiredDocs[] = $def['label'];
    }
}

if ($undetectedDocs) {
    $warnings[] = 'Kolom sumber belum ditemukan untuk: ' . implode(', ', $undetectedDocs) . '. Persyaratan WAJIB yang tidak punya sumber data akan dianggap PERLU TELAAH, bukan otomatis READY.';
}

$warnings[] = 'V83: Identitas WAJIB cukup salah satu KTP/KIA/Akta/KK. Surat Kesehatan hanya CEK FISIK dan tidak menggagalkan READY. Semua persyaratan wajib lain harus terverifikasi.';

$wazaColumns = [];
for ($i = 1; $i <= 6; $i++) {
    $wazaColumns[$i] = detectColumn($pbnColumns, ["waza_$i", "komposisi_waza_$i", "susunan_waza_$i"]);
}

// ============================================================
// 2. AMBIL PESERTA RESMI
//    V84:
//    - SUMBER UTAMA  : pendaftaran_atlet
//    - FALLBACK LAMA : pemetaan_by_name
//    - DISTINCT atlet agar tidak dihitung ganda.
// ============================================================
$athletes = [];
try {
    $sql = "
        SELECT DISTINCT a.*, k.nama_kontingen
        FROM atlet a
        INNER JOIN (
            SELECT pa.atlet_id
            FROM pendaftaran_atlet pa
            WHERE pa.atlet_id IS NOT NULL AND pa.atlet_id > 0

            UNION

            SELECT pbn.atlet_id
            FROM pemetaan_by_name pbn
            WHERE pbn.atlet_id IS NOT NULL AND pbn.atlet_id > 0
        ) src ON src.atlet_id = a.id
        LEFT JOIN kontingen k ON k.id = a.kontingen_id
        ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC
    ";
    $athletes = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('V84 checking_peserta athletes: ' . $e->getMessage());
    $errors[] = 'Gagal mengambil data peserta. Periksa log server.';
}

// ============================================================
// 3. AMBIL PEMETAAN KELAS + WAZA/KOMPOSISI
//    V84 authoritative:
//    - pendaftaran_atlet menjadi sumber kelas utama.
//    - pemetaan_by_name dipakai sebagai fallback dan sumber Waza.
//    - deduplikasi dilakukan berdasarkan atlet + kelas/kategori.
// ============================================================
$mappings = [];
try {
    $wazaSelects = [];
    for ($i = 1; $i <= 6; $i++) {
        $col = $wazaColumns[$i] ?? null;
        $wazaSelects[] = $col ? "pbnw.`{$col}` AS waza_{$i}" : "NULL AS waza_{$i}";
    }

    $sql = "
        SELECT
            src.mapping_id AS id,
            src.atlet_id,
            a.kontingen_id,
            src.kategori_tanding,
            " . implode(', ', $wazaSelects) . ",
            a.nama_lengkap,
            k.nama_kontingen,
            mk.id AS kelas_id,
            mk.jenis_lomba,
            mk.jumlah_atlet

        FROM (
            /* SUMBER UTAMA */
            SELECT
                pa.id AS mapping_id,
                pa.atlet_id,
                COALESCE(pa.kelas_id,0) AS kelas_id_raw,
                COALESCE(pa.nama_kategori,'') AS kategori_tanding,
                1 AS source_priority
            FROM pendaftaran_atlet pa
            WHERE pa.atlet_id IS NOT NULL
              AND pa.atlet_id > 0

            UNION ALL

            /* FALLBACK LEGACY */
            SELECT
                pbn.id AS mapping_id,
                pbn.atlet_id,
                COALESCE(pbn.kelas_id,0) AS kelas_id_raw,
                COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,
                2 AS source_priority
            FROM pemetaan_by_name pbn
            WHERE pbn.atlet_id IS NOT NULL
              AND pbn.atlet_id > 0
              AND NOT EXISTS (
                    SELECT 1
                    FROM pendaftaran_atlet pa2
                    WHERE pa2.atlet_id = pbn.atlet_id
                      AND (
                            (
                                COALESCE(pa2.kelas_id,0) > 0
                                AND COALESCE(pbn.kelas_id,0) > 0
                                AND pa2.kelas_id = pbn.kelas_id
                            )
                            OR
                            (
                                TRIM(COALESCE(pa2.nama_kategori,'')) <> ''
                                AND TRIM(COALESCE(pbn.kategori_tanding,'')) <> ''
                                AND LOWER(TRIM(pa2.nama_kategori))
                                    = LOWER(TRIM(pbn.kategori_tanding))
                            )
                          )
              )
        ) src

        INNER JOIN atlet a
            ON a.id = src.atlet_id

        LEFT JOIN kontingen k
            ON k.id = a.kontingen_id

        LEFT JOIN master_kelas mk
            ON mk.id = COALESCE(
                NULLIF(src.kelas_id_raw, 0),
                (
                    SELECT mk2.id
                    FROM master_kelas mk2
                    WHERE LOWER(TRIM(mk2.nama_kategori)) = LOWER(TRIM(src.kategori_tanding))
                    ORDER BY mk2.id ASC
                    LIMIT 1
                )
            )

        /* Waza tetap dibaca dari pemetaan_by_name bila tersedia */
        LEFT JOIN pemetaan_by_name pbnw
            ON pbnw.atlet_id = src.atlet_id
           AND (
                (
                    COALESCE(src.kelas_id_raw,0) > 0
                    AND COALESCE(pbnw.kelas_id,0) = COALESCE(src.kelas_id_raw,0)
                )
                OR
                (
                    TRIM(COALESCE(src.kategori_tanding,'')) <> ''
                    AND LOWER(TRIM(COALESCE(pbnw.kategori_tanding,'')))
                        = LOWER(TRIM(COALESCE(src.kategori_tanding,'')))
                )
           )

        ORDER BY
            k.nama_kontingen ASC,
            src.kategori_tanding ASC,
            src.source_priority ASC,
            src.mapping_id ASC
    ";

    $mappings = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('V84 checking_peserta mappings: ' . $e->getMessage());
    $errors[] = 'Gagal mengambil pemetaan kelas/Waza. Periksa log server.';
}

// ============================================================
// 4. HITUNG STATUS BERKAS PER ATLET
// ============================================================
$athleteRows = [];
$athleteById = [];
foreach ($athletes as $a) {
    $missing = [];
    $recordedOnly = [];
    $missingRequired = [];
    $recordedRequired = [];
    $missingConditional = [];
    $recordedConditional = [];
    $docStates = [];

    foreach ($detectedDocs as $key => $doc) {
        $columns = $doc['columns'] ?? [];
        if (!$columns) {
            $docStates[$key] = [
                'state' => 'na', 'label' => $doc['label'], 'column' => null, 'columns' => [],
                'value' => null, 'required' => $doc['required'] ?? false
            ];
            if (!empty($doc['required'])) $missingRequired[] = $doc['label'] . ' (sumber data belum tersedia)';
            continue;
        }

        $states = [];
        $values = [];
        foreach ($columns as $column) {
            $value = $a[$column] ?? null;
            $values[$column] = $value;
            $states[$column] = localFileState($value);
        }

        // Untuk identitas alternatif, cukup satu sumber yang benar-benar tersedia.
        // Untuk dokumen lain yang punya kolom legacy+baru, logika yang sama mencegah false-negative migrasi.
        $state = in_array('ok', $states, true)
            ? 'ok'
            : (in_array('recorded', $states, true) ? 'recorded' : 'missing');

        $docStates[$key] = [
            'state' => $state,
            'label' => $doc['label'],
            'column' => $doc['column'] ?? null,
            'columns' => $columns,
            'value' => $values,
            'required' => $doc['required'] ?? false,
        ];

        if ($state === 'missing') {
            $missing[] = $doc['label'];
            if (!empty($doc['required'])) $missingRequired[] = $doc['label']; else $missingConditional[] = $doc['label'];
        }
        if ($state === 'recorded') {
            $recordedOnly[] = $doc['label'];
            if (!empty($doc['required'])) $recordedRequired[] = $doc['label']; else $recordedConditional[] = $doc['label'];
        }
    }

    $docsComplete = empty($missingRequired) && empty($recordedRequired);
    $id = (int)($a['id'] ?? 0);
    $athleteRows[$id] = [
        'id' => $id,
        'nama' => $a['nama_lengkap'] ?? '-',
        'kontingen_id' => (int)($a['kontingen_id'] ?? 0),
        'kontingen' => $a['nama_kontingen'] ?? '-',
        'doc_states' => $docStates,
        'missing' => $missing,
        'recorded_only' => $recordedOnly,
        'missing_required' => $missingRequired,
        'recorded_required' => $recordedRequired,
        'missing_conditional' => $missingConditional,
        'recorded_conditional' => $recordedConditional,
        'docs_complete' => $docsComplete,
        'classes' => [],
        'embu_issue' => false,
        'embu_issues' => [],
        'waza_issue' => false,
        'health_issue' => in_array(($docStates['surat_sehat']['state'] ?? 'na'), ['missing', 'recorded'], true),
        'conditional_issue' => in_array(($docStates['surat_sehat']['state'] ?? 'na'), ['missing', 'recorded'], true),
        'ready' => false,
    ];
    $athleteById[$id] = $a;
}

// ============================================================
// 5. GROUP EMBU PER KONTINGEN + KELAS (V83 SAFE READINESS)
//    - kelas_id authoritative; nama kategori hanya fallback legacy pada query di atas.
//    - jumlah anggota harus sama dengan master_kelas.jumlah_atlet.
//    - bila anggota > master, checker TIDAK menebak pembagian tim/pasangan.
//    - Waza 1-6 wajib terisi pada setiap anggota dan konsisten antaranggota.
// ============================================================
$groups = [];
foreach ($mappings as $m) {
    $athleteId = (int)($m['atlet_id'] ?? 0);
    if ($athleteId && isset($athleteRows[$athleteId])) {
        $athleteRows[$athleteId]['classes'][] = $m['kategori_tanding'] ?? '-';
    }

    if (isRandori($m)) continue;

    $kontingenId = (int)($m['kontingen_id'] ?? 0);
    $kategori = trim((string)($m['kategori_tanding'] ?? ''));
    if ($kategori === '') continue;

    $kelasId = (int)($m['kelas_id'] ?? 0);
    $classKey = $kelasId > 0 ? 'kelas:' . $kelasId : 'legacy:' . norm($kategori);
    $gk = $kontingenId . '|' . $classKey;

    if (!isset($groups[$gk])) {
        $groups[$gk] = [
            'kontingen_id' => $kontingenId,
            'kontingen' => $m['nama_kontingen'] ?? '-',
            'kategori' => $kategori,
            'kelas_id' => $kelasId,
            'jenis_lomba' => $m['jenis_lomba'] ?? 'Embu',
            'jumlah_atlet_master' => (int)($m['jumlah_atlet'] ?? 0),
            'athlete_ids' => [],
            'athlete_names' => [],
            'waza_by_athlete' => [],
        ];
    }

    if ($athleteId) {
        $groups[$gk]['athlete_ids'][$athleteId] = true;
        $name = trim((string)($m['nama_lengkap'] ?? ''));
        if ($name !== '') $groups[$gk]['athlete_names'][$athleteId] = $name;
        if (!isset($groups[$gk]['waza_by_athlete'][$athleteId])) {
            $groups[$gk]['waza_by_athlete'][$athleteId] = [];
        }
        for ($i = 1; $i <= 6; $i++) {
            $groups[$gk]['waza_by_athlete'][$athleteId][$i] = trim((string)($m['waza_' . $i] ?? ''));
        }
    }
}

$embuGroups = [];
foreach ($groups as $gk => $g) {
    $issues = [];
    $missingWaza = [];
    $wazaMismatch = [];
    $wazaCompleteCount = 0;
    $athleteIds = array_map('intval', array_keys($g['athlete_ids']));
    $actualCount = count($athleteIds);
    $expectedCount = (int)($g['jumlah_atlet_master'] ?? 0);

    if (($g['kelas_id'] ?? 0) <= 0) {
        $issues[] = 'Mapping kelas belum memiliki kelas_id yang valid; memakai fallback nama kategori.';
    }

    if ($expectedCount <= 0) {
        $issues[] = 'Jumlah anggota master kelas belum valid.';
    } elseif ($actualCount < $expectedCount) {
        $issues[] = 'Jumlah anggota kurang: ' . $actualCount . ' dari ' . $expectedCount . ' yang diwajibkan master kelas.';
    } elseif ($actualCount > $expectedCount) {
        // V84:
        // Lebih dari satu pasangan/regu dalam kontingen + kelas yang sama bukan otomatis salah.
        // Selama jumlah anggota merupakan kelipatan ukuran tim master, status jumlah anggota valid.
        // Contoh: master 2, actual 4 => 2 pasangan; master 6, actual 12 => 2 regu.
        if ($actualCount % $expectedCount !== 0) {
            $issues[] = 'Jumlah anggota ' . $actualCount . ' tidak habis dibagi ukuran tim master ' . $expectedCount . '. Perlu telaah pembagian pasangan/regu.';
        }
    }

    for ($i = 1; $i <= 6; $i++) {
        $values = [];
        $slotOk = true;
        foreach ($athleteIds as $aid) {
            $raw = trim((string)($g['waza_by_athlete'][$aid][$i] ?? ''));
            if (!isFilled($raw)) {
                $slotOk = false;
                $name = $g['athlete_names'][$aid] ?? ('Atlet #' . $aid);
                $missingWaza[] = 'Waza ' . $i . ' belum diisi untuk ' . $name;
                continue;
            }
            $values[norm($raw)] = $raw;
        }
        if (count($values) > 1) {
            $slotOk = false;
            $wazaMismatch[] = 'Waza ' . $i . ' berbeda antaranggota';
        }
        if ($slotOk && count($athleteIds) > 0) $wazaCompleteCount++;
    }

    if ($missingWaza) $issues = array_merge($issues, array_values(array_unique($missingWaza)));
    if ($wazaMismatch) $issues = array_merge($issues, array_values(array_unique($wazaMismatch)));

    $ready = empty($issues);
    $g['missing_waza'] = array_values(array_unique($missingWaza));
    $g['waza_mismatch'] = array_values(array_unique($wazaMismatch));
    $g['actual_count'] = $actualCount;
    $g['team_count_estimate'] = ($expectedCount > 0 && $actualCount >= $expectedCount && $actualCount % $expectedCount === 0)
        ? (int)($actualCount / $expectedCount)
        : null;
    $g['waza_complete_count'] = $wazaCompleteCount;
    $g['ready'] = $ready;
    $g['issues'] = $issues;
    $g['athlete_ids'] = $athleteIds;
    $g['athlete_names'] = array_values($g['athlete_names']);
    $embuGroups[$gk] = $g;

    if (!$ready) {
        foreach ($athleteIds as $aid) {
            if (!isset($athleteRows[$aid])) continue;
            $athleteRows[$aid]['embu_issue'] = true;
            if ($missingWaza || $wazaMismatch) $athleteRows[$aid]['waza_issue'] = true;
            $athleteRows[$aid]['embu_issues'][] = $g['kategori'] . ': ' . implode(', ', $issues);
        }
    }
}

foreach ($athleteRows as &$row) {
    $row['classes'] = array_values(array_unique(array_filter($row['classes'])));
    $row['ready'] = $row['docs_complete'] && !$row['embu_issue'];
}
unset($row);

// ============================================================
// 6. RINGKASAN PER KONTINGEN
// ============================================================
$kontingenSummary = [];
foreach ($athleteRows as $a) {
    $kid = $a['kontingen_id'];
    if (!isset($kontingenSummary[$kid])) {
        $kontingenSummary[$kid] = [
            'kontingen_id' => $kid,
            'kontingen' => $a['kontingen'],
            'total' => 0,
            'ready' => 0,
            'not_ready' => 0,
            'docs_issue' => 0,
            'embu_issue' => 0,
            'waza_issue' => 0,
            'conditional_issue' => 0,
            'doc_missing' => [],
            'doc_recorded' => [],
        ];
    }
    $kontingenSummary[$kid]['total']++;
    if ($a['ready']) $kontingenSummary[$kid]['ready']++;
    else $kontingenSummary[$kid]['not_ready']++;
    if (!$a['docs_complete']) $kontingenSummary[$kid]['docs_issue']++;
    if ($a['embu_issue']) $kontingenSummary[$kid]['embu_issue']++;
    if ($a['waza_issue']) $kontingenSummary[$kid]['waza_issue']++;
    if ($a['conditional_issue']) $kontingenSummary[$kid]['conditional_issue']++;

    // Rinci jumlah berkas yang benar-benar belum diupload per jenis berkas.
    foreach ($a['doc_states'] as $docState) {
        $label = trim((string)($docState['label'] ?? ''));
        $state = (string)($docState['state'] ?? 'na');
        if ($label === '') continue;
        if ($state === 'missing') {
            if (!isset($kontingenSummary[$kid]['doc_missing'][$label])) $kontingenSummary[$kid]['doc_missing'][$label] = 0;
            $kontingenSummary[$kid]['doc_missing'][$label]++;
        } elseif ($state === 'recorded') {
            if (!isset($kontingenSummary[$kid]['doc_recorded'][$label])) $kontingenSummary[$kid]['doc_recorded'][$label] = 0;
            $kontingenSummary[$kid]['doc_recorded'][$label]++;
        }
    }
}
ksort($kontingenSummary);

$problemKontingen = array_values(array_filter($kontingenSummary, fn($k) => $k['not_ready'] > 0));
usort($problemKontingen, fn($a, $b) => ($b['not_ready'] <=> $a['not_ready']) ?: strcasecmp($a['kontingen'], $b['kontingen']));

// ============================================================
// 7. EXPORT DATA BERMASALAH KE EXCEL / CSV
// ============================================================
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $exportRows = [];
    $no = 1;
    foreach ($athleteRows as $a) {
        if ($a['ready']) continue;
        $healthState = $a['doc_states']['surat_sehat']['state'] ?? 'na';
        $healthText = match ($healthState) {
            'ok' => 'Lengkap',
            'recorded' => 'Tercatat, file/path perlu dicek',
            'missing' => 'Belum upload',
            default => 'N/A',
        };
        $required = array_merge(
            array_map(fn($x) => $x . ' belum tersedia', $a['missing_required']),
            array_map(fn($x) => $x . ' perlu cek file/path', $a['recorded_required'])
        );
        $status = !$a['docs_complete'] ? 'BERKAS WAJIB KURANG' : ($a['embu_issue'] ? 'PERLU TELAAH EMBU' : 'READY');
        $exportRows[] = [
            $no++, $a['kontingen'], $a['nama'], implode(' | ', $a['classes']),
            implode(' | ', $required), $healthText, implode(' | ', $a['embu_issues']), $status
        ];
    }

    $headers = ['No','Kontingen','Nama Atlet','Kelas','Berkas Wajib Kurang','Surat Kesehatan (Cek Fisik)','Waza','Status'];
    $filename = 'checking_peserta_belum_lengkap_' . date('Ymd_His') . '.xlsx';

    if (class_exists('ZipArchive')) {
        $tmp = tempnam(sys_get_temp_dir(), 'kempo_xlsx_');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>';
            $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>';
            $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Belum Lengkap" sheetId="1" r:id="rId1"/></sheets></workbook>';
            $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '</Relationships>';

            $allRows = array_merge([$headers], $exportRows);
            $sheetRows = '';
            foreach ($allRows as $ri => $row) {
                $sheetRows .= '<row r="' . ($ri + 1) . '">';
                foreach (array_values($row) as $ci => $value) {
                    $n = $ci + 1; $letters = '';
                    while ($n > 0) { $n--; $letters = chr(65 + ($n % 26)) . $letters; $n = intdiv($n, 26); }
                    $ref = $letters . ($ri + 1);
                    if (is_int($value) || is_float($value)) {
                        $sheetRows .= '<c r="' . $ref . '" t="n"><v>' . $value . '</v></c>';
                    } else {
                        $sheetRows .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . xe(spreadsheetSafe($value)) . '</t></is></c>';
                    }
                }
                $sheetRows .= '</row>';
            }
            $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<sheetData>' . $sheetRows . '</sheetData></worksheet>';

            $zip->addFromString('[Content_Types].xml', $contentTypes);
            $zip->addFromString('_rels/.rels', $rels);
            $zip->addFromString('xl/workbook.xml', $workbook);
            $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
            $zip->close();

            if (ob_get_length()) @ob_clean();
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($tmp));
            readfile($tmp);
            @unlink($tmp);
            exit;
        }
    }

    // Fallback bila ekstensi ZipArchive hosting tidak aktif: Excel-compatible .xls.
    if (ob_get_length()) @ob_clean();
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . str_replace('.xlsx', '.xls', $filename) . '"');
    echo '<html><head><meta charset="UTF-8"></head><body><table border="1"><tr>';
    foreach ($headers as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr>';
    foreach ($exportRows as $r) { echo '<tr>'; foreach ($r as $v) echo '<td>' . e(spreadsheetSafe($v)) . '</td>'; echo '</tr>'; }
    echo '</table></body></html>';
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (ob_get_length()) @ob_clean();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="checking_peserta_belum_lengkap_' . date('Ymd_His') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No', 'Kontingen', 'Nama Atlet', 'Kelas', 'Kekurangan Berkas', 'Masalah Waza', 'Status']);
    $no = 1;
    foreach ($athleteRows as $a) {
        if ($a['ready']) continue;
        $docIssues = array_merge(array_map(fn($x) => '[WAJIB] ' . $x, $a['missing_required']), array_map(fn($x) => '[WAJIB] ' . $x . ' (file tidak ditemukan)', $a['recorded_required']), array_map(fn($x) => '[CEK FISIK] ' . $x, $a['missing_conditional']), array_map(fn($x) => '[CEK FISIK] ' . $x . ' (file tidak ditemukan)', $a['recorded_conditional']));
        fputcsv($out, [$no++, spreadsheetSafe($a['kontingen']), spreadsheetSafe($a['nama']), spreadsheetSafe(implode(' | ', $a['classes'])), spreadsheetSafe(implode(' | ', $docIssues)), spreadsheetSafe(implode(' | ', $a['embu_issues'])), 'BELUM SIAP']);
    }
    fclose($out);
    exit;
}

$totalPeserta = count($athleteRows);
$totalReady = count(array_filter($athleteRows, fn($a) => $a['ready']));
$totalNotReady = $totalPeserta - $totalReady;
$totalDocsIssue = count(array_filter($athleteRows, fn($a) => !$a['docs_complete']));
$totalEmbuIssue = count(array_filter($embuGroups, fn($g) => !$g['ready']));

$kontingenNames = array_values(array_unique(array_map(fn($a) => $a['kontingen'], $athleteRows)));
sort($kontingenNames, SORT_NATURAL | SORT_FLAG_CASE);
$classNames = [];
foreach ($athleteRows as $a) foreach ($a['classes'] as $c) $classNames[$c] = true;
$classNames = array_keys($classNames);
sort($classNames, SORT_NATURAL | SORT_FLAG_CASE);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checking Kelengkapan Peserta</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: { pagebg:'#0f172a', cardbg:'#1e293b', bordergray:'#334155', kempo_green:'#16a34a' } } } };
    </script>
    <style>
        body{background:#06101d!important;color:#eef4ff!important}
        .bg-pagebg{background:#06101d!important}
        .bg-cardbg{background:#11233a!important}
        .border-bordergray{border-color:#36506f!important}
        .text-kempo_green{color:#22c55e!important}
        .scrollbar-thin::-webkit-scrollbar{height:8px;width:8px}.scrollbar-thin::-webkit-scrollbar-thumb{background:#475569;border-radius:8px}
        .tab-btn.active{background:#16a34a!important;color:#fff!important;border-color:#22c55e!important;box-shadow:0 0 0 1px rgba(34,197,94,.25) inset}
        .status-dot{width:.55rem;height:.55rem;border-radius:999px;display:inline-block}
        .panel-soft{background:#11233a;border:1px solid #36506f;box-shadow:0 10px 30px rgba(0,0,0,.28)}
        .stat-card{background:#11233a;border:1px solid #36506f;box-shadow:0 8px 22px rgba(0,0,0,.28)}
        .stat-card strong,.stat-card .number{color:#fff}
        input,select{background:#081321!important;border-color:#4c6787!important;color:#fff!important}
        input::placeholder{color:#b8c7dc!important}
        thead th{color:#d5e3f6!important}
        tbody tr:hover{background:rgba(54,80,111,.35)!important}
        .alert-error{background:#4a1111!important;border:2px solid #ef4444!important;color:#ffe0e0!important}
        .alert-warn{background:#4a3210!important;border:2px solid #f59e0b!important;color:#fff2b3!important}
        .section-title{color:#fff!important}.issue-required{color:#ffe4e6!important;font-weight:800}.issue-conditional{color:#fff3b0!important;font-weight:700}.note-soft{color:#d7e4f7!important}
        .quick-btn{background:#18304d!important;border:1px solid #4b6c92!important;color:#f8fbff!important;font-weight:800}
        .quick-btn:hover{background:#234568!important}
        .quick-btn.active{background:#f8fafc!important;color:#0b1726!important;border-color:#fff!important;box-shadow:0 0 0 2px rgba(255,255,255,.18)}
        .problem-card{background:linear-gradient(135deg,#3a1720,#17263c)!important;border:1px solid #ef6574!important}
        .problem-card .muted{color:#f2c8cd!important}
        .bright-label{color:#dbeafe!important;font-size:11px!important}
        .table-main{font-size:13px!important}
        .table-main tbody tr:nth-child(even){background:rgba(18,39,64,.7)}
        .badge-ok{background:#22c55e!important;color:#052e16!important;border-color:#86efac!important}
        .badge-missing{background:#ef4444!important;color:#fff!important;border-color:#fecaca!important}
        .badge-recorded{background:#fbbf24!important;color:#271700!important;border-color:#fde68a!important}
        .badge-na{background:#64748b!important;color:#fff!important;border-color:#cbd5e1!important}

        .section-title{color:#fff!important}.issue-required{color:#ffd4d4!important;font-weight:700}.issue-conditional{color:#fde68a!important;font-weight:600}.note-soft{color:#d7e4f7!important}
        .summary-card{background:#142a45!important;border:2px solid #46627f!important;box-shadow:0 10px 28px rgba(0,0,0,.28)}
        .summary-card.problem{border-color:#b45309!important}
        .summary-card.ready{border-color:#059669!important}
        .summary-title{font-size:18px;line-height:1.25;font-weight:900;color:#fff;letter-spacing:.01em}
        .summary-sub{font-size:13px;line-height:1.45;font-weight:700;color:#cbd5e1}
        .summary-pct{font-size:32px;line-height:1;font-weight:950}
        .summary-metric{background:#07111f;border:1px solid #38516f;border-radius:14px;padding:14px 15px;min-height:92px}
        .summary-metric-label{font-size:14px;line-height:1.3;font-weight:800;color:#e5edf7}
        .summary-metric-value{font-size:27px;line-height:1.1;font-weight:950;margin-top:8px}
        .doc-breakdown{background:#0a1728;border:1px solid #526b88;border-radius:14px;padding:14px 15px}
        .doc-breakdown-title{font-size:14px;line-height:1.3;font-weight:900;color:#fff;margin-bottom:10px}
        .doc-chip{display:flex;align-items:center;justify-content:space-between;gap:10px;border:1px solid #536b87;background:#132238;border-radius:10px;padding:9px 11px;font-size:13px;font-weight:800;color:#f8fafc}
        .doc-chip.required{border-color:#ef4444;background:#3b1418;color:#fff1f2}
        .doc-chip.conditional{border-color:#d97706;background:#352513;color:#fff7ed}
        .doc-count{display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:28px;border-radius:999px;background:#fff;color:#0f172a;font-size:14px;font-weight:950;padding:0 9px}
        .doc-empty{font-size:13px;font-weight:800;color:#86efac;background:#0b2f27;border:1px solid #059669;border-radius:10px;padding:10px 12px}
        .record-note{font-size:12px;line-height:1.45;font-weight:700;color:#fcd34d;margin-top:9px}
    </style>
</head>
<body class="bg-pagebg text-slate-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">
    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 p-1.5 rounded-lg bg-slate-900 border border-bordergray">☰</button>
            <span class="font-bold text-white text-sm">CHECKING PESERTA</span>
        </div>
        <span class="text-[10px] font-bold px-2.5 py-1 rounded-full bg-emerald-950 text-emerald-300 border border-emerald-800">PANITIA</span>
    </header>

    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 md:static">
        <?php include __DIR__ . '/sidebar.php'; ?>
    </div>
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden"></div>

    <main class="flex-1 p-4 sm:p-6 lg:p-8 min-w-0">
        <div class="max-w-[1600px] mx-auto space-y-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-bordergray pb-5">
                <div>
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        <span class="text-[10px] font-extrabold tracking-[0.18em] uppercase text-emerald-400">Administrasi Kejuaraan</span>
                        <span class="text-[10px] px-2 py-1 rounded-full border border-slate-700 bg-slate-900">Realtime DB</span><span class="text-[10px] px-2 py-1 rounded-full border border-emerald-800 bg-emerald-950 text-emerald-300">V84 SOURCE SAFE</span>
                    </div>
                    <h1 class="text-xl sm:text-2xl font-black text-white">CHECKING KELENGKAPAN PESERTA</h1>
                    <p class="text-xs sm:text-sm text-slate-400 mt-1">Checking berkas atlet dan kesiapan data pertandingan. <strong class='text-sky-200'>Identitas</strong> cukup salah satu <strong class='text-sky-200'>KTP/KIA/Akta/KK</strong>. <strong class='text-amber-200'>Surat Kesehatan</strong> hanya <strong class='text-amber-200'>CEK FISIK</strong> dan tidak menggagalkan READY.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="?export=xlsx" class="px-4 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-xs font-black shadow-lg shadow-emerald-900/30">⬇ DOWNLOAD EXCEL</a>
                    <a href="?export=csv" class="px-3 py-2.5 rounded-xl bg-slate-700 hover:bg-slate-600 text-white text-[11px] font-bold">CSV</a>
                    <button onclick="location.reload()" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white text-xs font-bold">↻ REFRESH</button>
                </div>
            </div>

            <?php foreach ($errors as $msg): ?>
                <div class="alert-error p-4 rounded-xl text-sm font-semibold"><?= e($msg) ?></div>
            <?php endforeach; ?>
            <?php foreach ($warnings as $msg): ?>
                <div class="alert-warn p-4 rounded-xl text-xs leading-relaxed">
                    <strong>Catatan deteksi berkas:</strong> <?= e($msg) ?>
                </div>
            <?php endforeach; ?>

            <section class="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
                <div class="stat-card bg-cardbg border border-bordergray rounded-2xl p-4"><p class="text-[10px] uppercase tracking-widest text-slate-500 font-bold">Peserta Terdaftar</p><p class="text-3xl font-black text-white mt-2"><?= number_format($totalPeserta) ?></p></div>
                <div class="stat-card bg-cardbg border border-emerald-900/70 rounded-2xl p-4"><p class="text-[10px] uppercase tracking-widest text-emerald-400 font-bold">Ready to Compete</p><p class="text-3xl font-black text-emerald-400 mt-2"><?= number_format($totalReady) ?></p></div>
                <div class="stat-card bg-cardbg border border-red-900/70 rounded-2xl p-4"><p class="text-[10px] uppercase tracking-widest text-red-400 font-bold">Belum Siap</p><p class="text-3xl font-black text-red-400 mt-2"><?= number_format($totalNotReady) ?></p></div>
                <div class="stat-card bg-cardbg border border-amber-900/70 rounded-2xl p-4"><p class="text-[10px] uppercase tracking-widest text-amber-400 font-bold">Berkas Wajib</p><p class="text-3xl font-black text-amber-300 mt-2"><?= number_format($totalDocsIssue) ?></p></div>
                <div class="stat-card bg-cardbg border border-sky-900/70 rounded-2xl p-4 col-span-2 lg:col-span-1"><p class="text-[10px] uppercase tracking-widest text-sky-400 font-bold">Embu Bermasalah</p><p class="text-3xl font-black text-sky-300 mt-2"><?= number_format($totalEmbuIssue) ?></p></div>
            </section>

            <?php if ($problemKontingen): ?>
            <section class="panel-soft rounded-2xl p-4 sm:p-5">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
                    <div>
                        <h2 class="text-sm font-black text-white">KONTINGEN PERLU TINDAK LANJUT</h2>
                        <p class="text-xs text-slate-200 mt-1">Kontingen yang masih mempunyai peserta belum siap. Klik detail untuk langsung memfilter peserta kontingen tersebut.</p>
                    </div>
                    <span class="px-3 py-1.5 rounded-full bg-red-500 text-white text-xs font-black"><?= count($problemKontingen) ?> KONTINGEN</span>
                </div>
                <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
                    <?php foreach ($problemKontingen as $k): ?>
                    <div class="problem-card rounded-2xl p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="font-black text-white text-sm"><?= e($k['kontingen']) ?></div>
                                <div class="muted text-[11px] mt-1"><?= $k['not_ready'] ?> dari <?= $k['total'] ?> peserta belum siap</div>
                            </div>
                            <div class="text-2xl font-black text-red-200"><?= $k['not_ready'] ?></div>
                        </div>
                        <div class="grid grid-cols-3 gap-2 mt-3 text-center">
                            <div class="rounded-xl bg-red-950/70 border border-red-400/70 p-2"><div class="text-[10px] text-red-100 font-bold">Berkas Wajib</div><div class="text-lg font-black text-white"><?= $k['docs_issue'] ?></div></div>
                            <div class="rounded-xl bg-amber-950/70 border border-amber-400/70 p-2"><div class="text-[10px] text-amber-100 font-bold">Surat Sehat Fisik</div><div class="text-lg font-black text-white"><?= $k['conditional_issue'] ?></div></div>
                            <div class="rounded-xl bg-sky-950/70 border border-sky-400/70 p-2"><div class="text-[10px] text-sky-100 font-bold">Waza</div><div class="text-lg font-black text-white"><?= $k['waza_issue'] ?></div></div>
                        </div>
                        <button type="button" onclick='openKontingenDetail(<?= json_encode(norm($k['kontingen']), JSON_HEX_APOS|JSON_HEX_QUOT) ?>)' class="mt-3 w-full rounded-xl bg-white hover:bg-slate-100 text-slate-900 py-2.5 text-xs font-black">LIHAT DETAIL PESERTA</button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <section class="panel-soft bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-5">
                <div class="flex flex-col lg:flex-row gap-3 lg:items-end">
                    <div class="flex-1">
                        <label class="text-[10px] uppercase font-bold tracking-widest text-slate-500">Cari</label>
                        <input id="searchInput" type="text" placeholder="Nama atlet / kontingen / kelas..." class="mt-1.5 w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2.5 text-sm text-white outline-none focus:border-emerald-600">
                    </div>
                    <div class="min-w-56">
                        <label class="text-[10px] uppercase font-bold tracking-widest text-slate-500">Kontingen</label>
                        <select id="filterKontingen" class="mt-1.5 w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2.5 text-sm text-white">
                            <option value="">Semua Kontingen</option>
                            <?php foreach ($kontingenNames as $n): ?><option value="<?= e(norm($n)) ?>"><?= e($n) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="min-w-56">
                        <label class="text-[10px] uppercase font-bold tracking-widest text-slate-500">Kelas</label>
                        <select id="filterKelas" class="mt-1.5 w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2.5 text-sm text-white">
                            <option value="">Semua Kelas</option>
                            <?php foreach ($classNames as $n): ?><option value="<?= e(norm($n)) ?>"><?= e($n) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="min-w-44">
                        <label class="text-[10px] uppercase font-bold tracking-widest text-slate-500">Status</label>
                        <select id="filterStatus" class="mt-1.5 w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2.5 text-sm text-white">
                            <option value="">Semua</option>
                            <option value="notready">Hanya Bermasalah</option>
                            <option value="ready">Hanya Siap</option>
                        </select>
                    </div>
                </div>
            </section>

            <section class="panel-soft rounded-2xl p-4">
                <div class="flex flex-col xl:flex-row xl:items-center gap-3">
                    <div class="shrink-0">
                        <div class="text-[11px] uppercase tracking-widest font-black text-white">FILTER CEPAT</div>
                        <div class="text-[11px] text-slate-300 mt-0.5">Pilih jenis kekurangan yang ingin dicek.</div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="quick-btn active px-3.5 py-2 rounded-xl text-xs" data-quick="all">SEMUA</button>
                        <button type="button" class="quick-btn px-3.5 py-2 rounded-xl text-xs" data-quick="required">📄 BERKAS WAJIB KURANG</button>
                        <button type="button" class="quick-btn px-3.5 py-2 rounded-xl text-xs" data-quick="health">🩺 SURAT SEHAT / CEK FISIK</button>
                        <button type="button" class="quick-btn px-3.5 py-2 rounded-xl text-xs" data-quick="waza">🥋 KURANG WAZA</button>
                        
                    </div>
                </div>
            </section>

            <div class="flex gap-2 overflow-x-auto pb-1 scrollbar-thin">
                <button class="tab-btn active px-4 py-2 rounded-xl border border-slate-700 bg-slate-800 text-xs font-bold whitespace-nowrap" data-tab="atlet">Kelengkapan Atlet</button>
                <button class="tab-btn px-4 py-2 rounded-xl border border-slate-700 bg-slate-800 text-xs font-bold whitespace-nowrap" data-tab="embu">Waza Embu</button>
                <button class="tab-btn px-4 py-2 rounded-xl border border-slate-700 bg-slate-800 text-xs font-bold whitespace-nowrap" data-tab="kontingen">Ringkasan Kontingen</button>
                <button class="tab-btn px-4 py-2 rounded-xl border border-slate-700 bg-slate-800 text-xs font-bold whitespace-nowrap" data-tab="deteksi">Deteksi Persyaratan</button>
            </div>

            <section id="tab-atlet" class="tab-panel panel-soft bg-cardbg border border-bordergray rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-bordergray flex justify-between items-center gap-3">
                    <div><h2 class="section-title text-sm font-black text-white">KELENGKAPAN ATLET</h2><p class="text-xs text-slate-500 mt-1">Peserta memakai pendaftaran_atlet sebagai sumber utama dan pemetaan_by_name sebagai fallback. Identitas cukup salah satu KTP/KIA/Akta/KK; Surat Kesehatan hanya cek fisik. Berkas wajib, struktur anggota Embu, dan konsistensi Waza menentukan READY.</p></div>
                    <span id="athleteVisibleCount" class="text-xs font-bold text-slate-400"></span>
                </div>
                <div class="overflow-x-auto scrollbar-thin">
                    <table class="table-main min-w-[1280px] w-full">
                        <thead class="bg-slate-950/70 text-slate-400 uppercase text-[10px] tracking-wider">
                            <tr>
                                <th class="px-4 py-3 text-left">No</th>
                                <th class="px-4 py-3 text-left">Kontingen / Atlet</th>
                                <th class="px-4 py-3 text-left">Kelas</th>
                                <?php foreach ($detectedDocs as $doc): ?><th class="px-3 py-3 text-center"><?= e($doc['label']) ?></th><?php endforeach; ?>
                                <th class="px-4 py-3 text-left">Kekurangan</th>
                                <th class="px-4 py-3 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody id="athleteTable" class="divide-y divide-slate-700/60">
                        <?php $no=1; foreach ($athleteRows as $a):
                            $requiredIssues = array_merge(
                                array_map(fn($x) => '[WAJIB] ' . $x, $a['missing_required']),
                                array_map(fn($x) => '[WAJIB] ' . $x . ' (path/file)', $a['recorded_required'])
                            );
                            $conditionalIssues = array_merge(
                                array_map(fn($x) => '[Kondisional] ' . $x, $a['missing_conditional']),
                                array_map(fn($x) => '[Kondisional] ' . $x . ' (path/file)', $a['recorded_conditional'])
                            );
                            $allIssues = array_merge($requiredIssues, $conditionalIssues, $a['embu_issues']);
                            $search = norm($a['nama'].' '.$a['kontingen'].' '.implode(' ', $a['classes']).' '.implode(' ', $allIssues));
                        ?>
                            <tr class="athlete-row hover:bg-slate-900/40" data-search="<?= e($search) ?>" data-kontingen="<?= e(norm($a['kontingen'])) ?>" data-classes="<?= e(norm(implode('|', $a['classes']))) ?>" data-status="<?= $a['ready'] ? 'ready' : 'notready' ?>" data-required-issue="<?= !$a['docs_complete'] ? '1' : '0' ?>" data-health-issue="<?= $a['health_issue'] ? '1' : '0' ?>" data-waza-issue="<?= $a['waza_issue'] ? '1' : '0' ?>" data-conditional-issue="<?= $a['conditional_issue'] ? '1' : '0' ?>">
                                <td class="px-4 py-3 text-slate-500 font-bold row-no"><?= $no++ ?></td>
                                <td class="px-4 py-3">
                                    <div class="font-extrabold text-white"><?= e($a['nama']) ?></div>
                                    <div class="text-[10px] text-slate-500 uppercase mt-0.5"><?= e($a['kontingen']) ?></div>
                                </td>
                                <td class="px-4 py-3 max-w-[300px]">
                                    <div class="flex flex-wrap gap-1">
                                        <?php foreach ($a['classes'] as $c): ?><span class="px-2 py-1 rounded-md bg-slate-900 border border-slate-700 text-[10px]"><?= e($c) ?></span><?php endforeach; ?>
                                    </div>
                                </td>
                                <?php foreach ($detectedDocs as $key => $doc): $st=$a['doc_states'][$key]['state'] ?? 'na'; ?>
                                    <td class="px-3 py-3 text-center">
                                        <?php if ($st==='ok'): ?><span title="File terdeteksi" class="badge-ok inline-flex items-center justify-center w-8 h-8 rounded-full border font-black">✓</span>
                                        <?php elseif ($st==='recorded'): ?><span title="Nilai ada di database, tetapi file tidak ditemukan pada path umum" class="badge-recorded inline-flex items-center justify-center w-8 h-8 rounded-full border font-black">!</span>
                                        <?php elseif ($st==='missing'): ?><span title="Belum diupload" class="badge-missing inline-flex items-center justify-center w-8 h-8 rounded-full border font-black">×</span>
                                        <?php else: ?><span title="Kolom belum terdeteksi" class="badge-na inline-flex items-center justify-center min-w-10 h-8 px-1 rounded-full border font-black text-[10px]">N/A</span><?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                                <td class="px-4 py-3 max-w-[360px] text-[12px] leading-relaxed">
                                    <?php if (!$allIssues): ?>
                                        <span class="text-emerald-300 font-bold">Tidak ada kekurangan terdeteksi</span>
                                    <?php else: ?>
                                        <div class="space-y-2">
                                            <?php if ($requiredIssues): ?>
                                                <div>
                                                    <div class="text-[11px] font-black text-red-200 mb-1">WAJIB:</div>
                                                    <ul class="space-y-1"><?php foreach ($requiredIssues as $issue): ?><li class="issue-required bg-red-500/20 border border-red-400/60 rounded-lg px-2 py-1">• <?= e(str_replace('[WAJIB] ', '', $issue)) ?></li><?php endforeach; ?></ul>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($conditionalIssues): ?>
                                                <div>
                                                    <div class="text-[11px] font-black text-amber-200 mb-1">CEK FISIK (TIDAK MENGGAGALKAN READY):</div>
                                                    <ul class="space-y-1"><?php foreach ($conditionalIssues as $issue): ?><li class="issue-conditional bg-amber-400/15 border border-amber-300/50 rounded-lg px-2 py-1">• <?= e(str_replace('[Kondisional] ', '', $issue)) ?></li><?php endforeach; ?></ul>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($a['embu_issues']): ?>
                                                <div>
                                                    <div class="text-[11px] font-black text-sky-200 mb-1">DATA EMBU:</div>
                                                    <ul class="space-y-1"><?php foreach ($a['embu_issues'] as $issue): ?><li class="text-sky-100 font-bold bg-sky-500/15 border border-sky-300/50 rounded-lg px-2 py-1">• <?= e($issue) ?></li><?php endforeach; ?></ul>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <?php if ($a['ready']): ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full bg-emerald-950 text-emerald-200 border border-emerald-500 font-black text-[10px]"><span class="status-dot bg-emerald-300"></span> READY</span>
                                    <?php elseif (!$a['docs_complete']): ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full bg-red-950 text-red-100 border border-red-500 font-black text-[10px]"><span class="status-dot bg-red-300"></span> WAJIB KURANG</span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full bg-sky-950 text-sky-100 border border-sky-500 font-black text-[10px]"><span class="status-dot bg-sky-300"></span> PERLU TELAAH</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section id="tab-embu" class="tab-panel hidden panel-soft bg-cardbg border border-bordergray rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-bordergray"><h2 class="section-title text-sm font-black text-white">WAZA EMBU</h2><p class="text-xs text-slate-500 mt-1">Kelengkapan dan konsistensi Waza 1–6 per kontingen/kelas Embu. Beberapa pasangan/regu dalam kelas yang sama diperbolehkan bila jumlah anggota merupakan kelipatan ukuran tim master.</p></div>
                <div class="overflow-x-auto scrollbar-thin">
                    <table class="min-w-[1000px] w-full text-xs">
                        <thead class="bg-slate-950/70 text-slate-400 uppercase text-[10px]"><tr><th class="px-4 py-3 text-left">Kontingen</th><th class="px-4 py-3 text-left">Kelas</th><th class="px-4 py-3 text-left">Atlet</th><th class="px-4 py-3 text-center">Waza</th><th class="px-4 py-3 text-left">Kekurangan</th><th class="px-4 py-3 text-center">Status</th></tr></thead>
                        <tbody class="divide-y divide-slate-700/60">
                        <?php if (!$embuGroups): ?>
                            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500 italic">Belum ada data Embu.</td></tr>
                        <?php else: foreach ($embuGroups as $g): ?>
                            <tr class="hover:bg-slate-900/40">
                                <td class="px-4 py-3 font-bold text-white"><?= e($g['kontingen']) ?></td>
                                <td class="px-4 py-3"><span class="font-bold text-sky-300"><?= e($g['kategori']) ?></span></td>
                                <td class="px-4 py-3 text-slate-400"><?= e(implode(', ', $g['athlete_names'])) ?></td>
                                <td class="px-4 py-3 text-center"><span class="<?= empty($g['missing_waza']) ? 'text-emerald-400' : 'text-amber-300' ?> font-black"><?= (int)($g['waza_complete_count'] ?? 0) ?>/6</span></td>
                                <td class="px-4 py-3 text-[12px]"><?php if (!$g['issues']): ?><span class="text-emerald-300 font-semibold">-</span><?php else: ?><span class="text-red-200 font-semibold"><?= e(implode(', ', $g['issues'])) ?></span><?php endif; ?></td>
                                <td class="px-4 py-3 text-center"><?= $g['ready'] ? '<span class="text-emerald-400 font-black">READY</span>' : '<span class="text-amber-300 font-black">PERLU TELAAH</span>' ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section id="tab-kontingen" class="tab-panel hidden grid sm:grid-cols-2 xl:grid-cols-3 gap-5">
                <?php foreach ($kontingenSummary as $k):
                    $pct = $k['total'] > 0 ? round(($k['ready'] / $k['total']) * 100) : 0;
                    $missingDocs = array_filter($k['doc_missing'] ?? [], fn($v) => (int)$v > 0);
                    $recordedDocs = array_filter($k['doc_recorded'] ?? [], fn($v) => (int)$v > 0);
                    $requiredLabels = [];
                    foreach ($detectedDocs as $docDef) {
                        if (!empty($docDef['required'])) $requiredLabels[$docDef['label']] = true;
                    }
                ?>
                    <div class="summary-card <?= $k['not_ready'] ? 'problem' : 'ready' ?> rounded-2xl p-5 sm:p-6">
                        <div class="flex justify-between items-start gap-4">
                            <div class="min-w-0">
                                <h3 class="summary-title break-words"><?= e($k['kontingen']) ?></h3>
                                <p class="summary-sub mt-2"><?= number_format($k['total']) ?> PESERTA TERDAFTAR</p>
                            </div>
                            <div class="summary-pct shrink-0 <?= $pct===100?'text-emerald-300':'text-amber-300' ?>"><?= $pct ?>%</div>
                        </div>

                        <div class="h-3 rounded-full bg-slate-950 overflow-hidden mt-5 border border-slate-700">
                            <div class="h-full <?= $pct===100?'bg-emerald-400':'bg-amber-400' ?>" style="width:<?= $pct ?>%"></div>
                        </div>

                        <div class="grid grid-cols-3 gap-2.5 mt-5">
                            <div class="summary-metric">
                                <div class="summary-metric-label">Siap</div>
                                <div class="summary-metric-value text-emerald-300"><?= number_format($k['ready']) ?></div>
                            </div>
                            <div class="summary-metric">
                                <div class="summary-metric-label">Belum Siap</div>
                                <div class="summary-metric-value text-red-300"><?= number_format($k['not_ready']) ?></div>
                            </div>
                            <div class="summary-metric">
                                <div class="summary-metric-label">Peserta Masalah Waza</div>
                                <div class="summary-metric-value text-sky-300"><?= number_format($k['waza_issue']) ?></div>
                            </div>
                        </div>

                        <div class="doc-breakdown mt-3">
                            <div class="doc-breakdown-title">BERKAS BELUM DIUPLOAD</div>
                            <?php if (!$missingDocs): ?>
                                <div class="doc-empty">✓ Tidak ada berkas yang terdeteksi belum diupload.</div>
                            <?php else: ?>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <?php foreach ($missingDocs as $label => $jumlah):
                                        $isRequired = isset($requiredLabels[$label]);
                                    ?>
                                        <div class="doc-chip <?= $isRequired ? 'required' : 'conditional' ?>">
                                            <div>
                                                <div><?= e($label) ?></div>
                                                <div class="text-[11px] mt-0.5 opacity-90"><?= $isRequired ? 'WAJIB' : 'CEK FISIK' ?></div>
                                            </div>
                                            <span class="doc-count"><?= number_format($jumlah) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($recordedDocs): ?>
                                <div class="record-note">
                                    ⚠ Ada file yang tercatat di database tetapi path/file fisiknya perlu dicek:
                                    <?php
                                        $notes = [];
                                        foreach ($recordedDocs as $label => $jumlah) $notes[] = $label . ' ' . $jumlah;
                                        echo e(implode(' • ', $notes));
                                    ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </section>

            <section id="tab-deteksi" class="tab-panel hidden panel-soft bg-cardbg border border-bordergray rounded-2xl p-5">
                <h2 class="section-title text-sm font-black text-white">DETEKSI KOLOM PERSYARATAN</h2>
                <p class="text-xs text-slate-500 mt-1 mb-4">Ini membantu memastikan modul membaca kolom upload yang benar dari tabel <code class="text-sky-300">atlet</code>.</p>
                <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
                    <?php foreach ($detectedDocs as $doc): ?>
                        <div class="rounded-xl bg-slate-950 border border-slate-700 p-4">
                            <div class="text-xs font-bold text-white"><?= e($doc['label']) ?></div>
                            <?php if (!empty($doc['columns'])): ?><div class="mt-2 text-[11px] text-emerald-400 font-mono">✓ <?= e(implode(' / ', $doc['columns'])) ?></div>
                            <?php else: ?><div class="mt-2 text-[11px] text-amber-300 font-mono">Belum ditemukan</div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="mt-5 text-[11px] text-slate-500 leading-relaxed">V83 membaca beberapa nama kolom legacy/baru sekaligus. Identitas dinyatakan lengkap bila minimal satu sumber KTP/KIA/Akta/KK tersedia. Surat Kesehatan hanya untuk cek fisik dan tidak menentukan READY; persyaratan WAJIB yang sumber datanya tidak tersedia akan membuat status perlu telaah.</div>
            </section>
        </div>
    </main>

<script>
const menuBtn=document.getElementById('mobile-menu-btn');
const sidebar=document.getElementById('sidebar-container');
const backdrop=document.getElementById('sidebar-backdrop');
function toggleSidebar(){sidebar?.classList.toggle('-translate-x-full');backdrop?.classList.toggle('hidden');}
menuBtn?.addEventListener('click',toggleSidebar);backdrop?.addEventListener('click',toggleSidebar);

document.querySelectorAll('.tab-btn').forEach(btn=>btn.addEventListener('click',()=>setActiveTab(btn.dataset.tab)));

const search=document.getElementById('searchInput');
const fk=document.getElementById('filterKontingen');
const fc=document.getElementById('filterKelas');
const fs=document.getElementById('filterStatus');
let quickFilter='all';

function setActiveTab(tabName){
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.toggle('active', b.dataset.tab===tabName));
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+tabName)?.classList.remove('hidden');
}

function openKontingenDetail(kontingenValue){
    setActiveTab('atlet');
    fk.value=kontingenValue;
    quickFilter='all';
    document.querySelectorAll('.quick-btn').forEach(b=>b.classList.toggle('active', b.dataset.quick==='all'));
    applyFilters();
    document.getElementById('tab-atlet')?.scrollIntoView({behavior:'smooth',block:'start'});
}

document.querySelectorAll('.quick-btn').forEach(btn=>btn.addEventListener('click',()=>{
    quickFilter=btn.dataset.quick||'all';
    document.querySelectorAll('.quick-btn').forEach(b=>b.classList.toggle('active',b===btn));
    setActiveTab('atlet');
    applyFilters();
}));

function applyFilters(){
    const q=(search.value||'').toLowerCase().trim();
    const k=fk.value; const c=fc.value; const s=fs.value;
    let visible=0;
    document.querySelectorAll('.athlete-row').forEach(row=>{
        const okQ=!q || row.dataset.search.includes(q);
        const okK=!k || row.dataset.kontingen===k;
        const okC=!c || row.dataset.classes.includes(c);
        const okS=!s || row.dataset.status===s;
        let okQuick=true;
        if(quickFilter==='required') okQuick=row.dataset.requiredIssue==='1';
        else if(quickFilter==='health') okQuick=row.dataset.healthIssue==='1';
        else if(quickFilter==='waza') okQuick=row.dataset.wazaIssue==='1';
        const show=okQ&&okK&&okC&&okS&&okQuick;
        row.classList.toggle('hidden',!show);
        if(show){visible++; row.querySelector('.row-no').textContent=visible;}
    });
    document.getElementById('athleteVisibleCount').textContent=visible+' peserta ditampilkan';
}
[search,fk,fc,fs].forEach(el=>{el.addEventListener('input',applyFilters);el.addEventListener('change',applyFilters)});applyFilters();
</script>
</body>
</html>
