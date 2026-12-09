<?php
declare(strict_types=1);

/**
 * Parser & validator impor data tabel (CSV) untuk admin.
 *
 * Kolom wajib : waktu, glukosa
 * Kolom opsional: karbohidrat, bolus, basal, detak_jantung, langkah
 * Nama kolom boleh Indonesia/Inggris; pemisah koma atau titik koma;
 * desimal titik atau koma (format Excel Indonesia).
 */

const IMPORT_MAX_BYTES = 5 * 1024 * 1024;
const IMPORT_MAX_ROWS  = 20000;

/** Alias header → nama fitur internal. */
function import_column_aliases(): array
{
    return [
        'ts'         => ['waktu', 'timestamp', 'tanggal_waktu', 'datetime', 'date_time', 'time', 'ts', 'tanggal'],
        'glucose'    => ['glukosa', 'glucose', 'gula_darah', 'glukosa_mg_dl', 'glucose_mg_dl', 'cgm', 'bg'],
        'carbs'      => ['karbohidrat', 'carbs', 'carbohydrate', 'karbo', 'karbohidrat_g', 'carbs_g'],
        'bolus_dose' => ['bolus', 'bolus_dose', 'insulin_bolus', 'bolus_u'],
        'basal_rate' => ['basal', 'basal_rate', 'insulin_basal', 'basal_u_jam'],
        'heart_rate' => ['detak_jantung', 'heart_rate', 'hr', 'bpm', 'denyut_jantung'],
        'steps'      => ['langkah', 'steps', 'jumlah_langkah', 'step'],
    ];
}

function import_feature_labels(): array
{
    return [
        'ts'         => 'Waktu',
        'glucose'    => 'Glukosa (mg/dL)',
        'carbs'      => 'Karbohidrat (g)',
        'bolus_dose' => 'Bolus (U)',
        'basal_rate' => 'Basal (U/jam)',
        'heart_rate' => 'Detak jantung (bpm)',
        'steps'      => 'Langkah',
    ];
}

function import_normalize_header(string $h): string
{
    $h = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h)));
    $h = preg_replace('/[()\[\]\/]+/', ' ', $h);
    $h = preg_replace('/[^a-z0-9]+/', '_', $h);
    return trim($h, '_');
}

/** Angka dengan titik/koma desimal; '' → null. */
function import_parse_number(string $raw): ?float
{
    $v = trim($raw);
    if ($v === '' || $v === '-' || strtolower($v) === 'nan' || strtolower($v) === 'null') {
        return null;
    }
    $v = str_replace(' ', '', $v);
    if (str_contains($v, ',') && str_contains($v, '.')) {
        // 1.234,5 (ID) atau 1,234.5 (EN): pemisah terakhir = desimal
        $v = strrpos($v, ',') > strrpos($v, '.')
            ? str_replace(',', '.', str_replace('.', '', $v))
            : str_replace(',', '', $v);
    } else {
        $v = str_replace(',', '.', $v);
    }
    return is_numeric($v) ? (float) $v : null;
}

/** Waktu dari berbagai format umum → DateTimeImmutable. */
function import_parse_ts(string $raw): ?DateTimeImmutable
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    $formats = [
        'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i',
        'd-m-Y H:i:s', 'd-m-Y H:i', 'd/m/Y H:i:s', 'd/m/Y H:i',
        'Y/m/d H:i:s', 'Y/m/d H:i', 'd.m.Y H:i:s', 'd.m.Y H:i',
    ];
    foreach ($formats as $f) {
        $dt = DateTimeImmutable::createFromFormat('!' . $f, $raw);
        $errors = DateTimeImmutable::getLastErrors();
        if ($dt && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $dt;
        }
    }
    return null;
}

/**
 * @return array{rows: array, columns: array, errors: string[], warnings: string[], stats: array}
 */
function import_parse_csv(string $path): array
{
    $result = ['rows' => [], 'columns' => [], 'errors' => [], 'warnings' => [], 'stats' => []];

    if (filesize($path) > IMPORT_MAX_BYTES) {
        $result['errors'][] = 'Ukuran file melebihi 5 MB.';
        return $result;
    }
    $fh = fopen($path, 'rb');
    if (!$fh) {
        $result['errors'][] = 'File tidak dapat dibaca.';
        return $result;
    }

    $first = (string) fgets($fh);
    $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    if (substr_count($first, "\t") > max(substr_count($first, ';'), substr_count($first, ','))) {
        $delimiter = "\t";
    }
    rewind($fh);

    $header = fgetcsv($fh, 0, $delimiter, '"', '');
    if (!$header) {
        $result['errors'][] = 'File kosong atau header tidak terbaca.';
        fclose($fh);
        return $result;
    }

    $map = [];
    $aliases = import_column_aliases();
    foreach ($header as $index => $name) {
        $norm = import_normalize_header((string) $name);
        foreach ($aliases as $feature => $names) {
            if (!isset($map[$feature]) && in_array($norm, $names, true)) {
                $map[$feature] = $index;
                break;
            }
        }
    }
    $result['columns'] = array_keys($map);

    foreach (['ts', 'glucose'] as $required) {
        if (!isset($map[$required])) {
            $result['errors'][] = 'Kolom wajib "' . import_feature_labels()[$required] . '" tidak ditemukan. '
                . 'Header yang terbaca: ' . implode(', ', array_map('strval', $header)) . '.';
        }
    }
    if ($result['errors']) {
        fclose($fh);
        return $result;
    }

    $line = 1;
    $seen = [];
    $badRows = 0;
    $duplicates = 0;
    while (($cells = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
        $line++;
        if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
            continue;
        }
        if (count($result['rows']) >= IMPORT_MAX_ROWS) {
            $result['errors'][] = 'Lebih dari ' . IMPORT_MAX_ROWS . ' baris. Pecah file menjadi beberapa bagian.';
            break;
        }

        $ts = import_parse_ts((string) ($cells[$map['ts']] ?? ''));
        $glucose = import_parse_number((string) ($cells[$map['glucose']] ?? ''));
        $problem = null;
        if (!$ts) {
            $problem = 'format waktu tidak dikenali ("' . ($cells[$map['ts']] ?? '') . '")';
        } elseif ($glucose === null) {
            $problem = 'glukosa kosong atau bukan angka';
        } elseif ($glucose < 20 || $glucose > 600) {
            $problem = 'glukosa ' . $glucose . ' di luar 20–600 mg/dL';
        }
        if ($problem) {
            $badRows++;
            if ($badRows <= 8) {
                $result['errors'][] = 'Baris ' . $line . ': ' . $problem . '.';
            }
            continue;
        }

        $key = $ts->format('Y-m-d H:i:s');
        if (isset($seen[$key])) {
            $duplicates++;
            continue;
        }
        $seen[$key] = true;

        $row = ['ts' => $ts->format('d-m-Y H:i:s'), 'glucose' => $glucose];
        foreach (['carbs', 'bolus_dose', 'basal_rate', 'heart_rate', 'steps'] as $feature) {
            if (isset($map[$feature])) {
                $value = import_parse_number((string) ($cells[$map[$feature]] ?? ''));
                if ($value !== null && $value < 0) {
                    $value = null;
                }
                $row[$feature] = $value;
            }
        }
        $result['rows'][] = $row;
        $result['_sort'][] = $ts->getTimestamp();
    }
    fclose($fh);

    if ($badRows > 8) {
        $result['errors'][] = '… dan ' . ($badRows - 8) . ' baris bermasalah lainnya.';
    }
    if ($duplicates > 0) {
        $result['warnings'][] = $duplicates . ' baris dengan waktu ganda dilewati (dipakai yang pertama).';
    }

    if ($result['rows']) {
        array_multisort($result['_sort'], SORT_ASC, $result['rows']);
        $stamps = $result['_sort'];
        $values = array_column($result['rows'], 'glucose');
        $intervals = [];
        for ($i = 1; $i < count($stamps); $i++) {
            $intervals[] = ($stamps[$i] - $stamps[$i - 1]) / 60;
        }
        sort($intervals);
        $median = $intervals ? $intervals[intdiv(count($intervals), 2)] : 0;
        $span = (end($stamps) - $stamps[0]) / 60;
        $gaps = count(array_filter($intervals, static fn ($m) => $m > 30));

        $result['stats'] = [
            'count'    => count($values),
            'start'    => $result['rows'][0]['ts'],
            'end'      => $result['rows'][count($result['rows']) - 1]['ts'],
            'span_h'   => round($span / 60, 1),
            'interval' => $median,
            'mean'     => round(array_sum($values) / count($values), 1),
            'min'      => min($values),
            'max'      => max($values),
            'gaps'     => $gaps,
        ];

        if ($span < 235) {
            $result['errors'][] = 'Rentang data hanya ' . round($span) . ' menit. Model butuh minimal 4 jam (48 × 5 menit).';
        }
        if ($median > 0 && ($median < 4 || $median > 6)) {
            $result['warnings'][] = 'Interval data rata-rata ' . $median . ' menit. Data akan diselaraskan ke grid 5 menit; '
                . 'interval jauh dari 5 menit (misal data glukometer 3–4×/hari) membuat prediksi kurang andal.';
        }
        if ($gaps > 0) {
            $result['warnings'][] = $gaps . ' celah lebih dari 30 menit akan diisi interpolasi linear.';
        }
        $missing = array_diff(['carbs', 'bolus_dose', 'basal_rate', 'heart_rate', 'steps'], $result['columns']);
        if ($missing) {
            $labels = import_feature_labels();
            $result['warnings'][] = 'Kolom opsional tidak ada: '
                . implode(', ', array_map(static fn ($f) => $labels[$f], $missing))
                . '. Diisi nilai bawaan (0, detak jantung 70 bpm), sehingga akurasi bisa menurun.';
        }
    } elseif (!$result['errors']) {
        $result['errors'][] = 'Tidak ada baris data yang valid.';
    }
    unset($result['_sort']);

    return $result;
}
