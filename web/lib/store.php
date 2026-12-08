<?php
/**
 * Penyimpanan riwayat prediksi demo.
 *
 * File JSON berada di luar document root (storage/) sehingga tidak dapat
 * diunduh langsung dari browser. Penulisan memakai flock agar tidak korup.
 * Batas 300 record terbaru untuk prototipe.
 */

declare(strict_types=1);

const PREDICTION_STORE_LIMIT = 300;

function prediction_store_path(): string
{
    // Di Railway: GLUCAST_STORAGE_DIR=/data/storage (volume) agar riwayat tidak hilang saat redeploy.
    $dir = getenv('GLUCAST_STORAGE_DIR') ?: dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage';
    return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'predictions.json';
}

function prediction_store_ensure(): void
{
    $dir = dirname(prediction_store_path());
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
}

function prediction_records_read(): array
{
    $path = prediction_store_path();
    if (!is_file($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data['predictions'] ?? null) ? $data['predictions'] : [];
}

function prediction_record_save(array $record): array
{
    prediction_store_ensure();
    $path = prediction_store_path();
    $fh   = fopen($path, 'c+');
    if ($fh === false) {
        return $record;
    }

    if (flock($fh, LOCK_EX)) {
        $raw   = stream_get_contents($fh);
        $data  = json_decode((string) $raw, true);
        $items = is_array($data['predictions'] ?? null) ? $data['predictions'] : [];

        $record['id']         = $record['id'] ?? ('prd_' . bin2hex(random_bytes(6)));
        $record['created_at'] = $record['created_at'] ?? gmdate('c');

        array_unshift($items, $record);
        $items = array_slice($items, 0, PREDICTION_STORE_LIMIT);

        $payload = json_encode(
            ['updated_at' => gmdate('c'), 'predictions' => $items],
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        );
        rewind($fh);
        ftruncate($fh, 0);
        fwrite($fh, (string) $payload);
        fflush($fh);
        flock($fh, LOCK_UN);
    }
    fclose($fh);

    return $record;
}

/**
 * @return array<int, array>
 */
function prediction_records_for(?string $patientId, int $limit = 50): array
{
    $items = prediction_records_read();
    $items = array_values(array_filter(
        $items,
        static fn ($r): bool => is_array($r)
            && is_array($r['input_features'] ?? null)
            && count($r['input_features']) === 6
            && count(array_filter(
                $r['input_features'],
                static fn ($values): bool => is_array($values) && count($values) === 48
            )) === 6
            && is_array($r['input_window'] ?? null)
            && count($r['input_window']) === 48
            && is_array($r['shap']['contributions'] ?? null)
            && count($r['shap']['contributions']) === 288
    ));
    if ($patientId !== null) {
        $items = array_values(array_filter(
            $items,
            static fn ($r) => (string) ($r['patient_id'] ?? '') === $patientId
        ));
    }
    return array_slice($items, 0, $limit);
}

function latest_prediction_for(?string $patientId): ?array
{
    $items = prediction_records_for($patientId, 1);
    return $items[0] ?? null;
}

function prediction_for_id(string $id): ?array
{
    foreach (prediction_records_for(null, PREDICTION_STORE_LIMIT) as $record) {
        if (($record['id'] ?? '') === $id) {
            return $record;
        }
    }
    return null;
}

/** Normalize SHAP labels for active multifeature records. */
function normalize_shap_contributions(array $record, array $contributions): array
{
    return $contributions;
}

/**
 * Jumlahkan kontribusi per jenis fitur (semua lag dalam jendela).
 * Ini yang dibaca pengguna: "glukosa", "karbohidrat", dst. Rincian per lag
 * tetap disimpan di record untuk tabel teknis.
 */
function aggregate_shap_contributions(array $contributions): array
{
    $labels = [
        'glucose' => 'Glukosa',
        'carbs' => 'Karbohidrat',
        'bolus_dose' => 'Bolus insulin',
        'basal_rate' => 'Basal insulin',
        'heart_rate' => 'Detak jantung',
        'steps' => 'Aktivitas langkah',
    ];
    $aggregated = [];
    foreach ($contributions as $c) {
        $key = (string) ($c['feature'] ?? 'glucose');
        if (!isset($aggregated[$key])) {
            $aggregated[$key] = [
                'feature' => $key,
                'label' => $labels[$key] ?? (string) ($c['label'] ?? $key),
                'shap_mgdl' => 0.0,
                'value' => $c['value'] ?? 0,
                'value_mgdl' => $c['value_mgdl'] ?? $c['value'] ?? 0,
                'unit' => $c['unit'] ?? 'mg/dL',
                'lag_minutes' => 9999,
                'lags' => 0,
            ];
        }
        $aggregated[$key]['shap_mgdl'] += (float) ($c['shap_mgdl'] ?? 0);
        $aggregated[$key]['lags']++;
        if ((int) ($c['lag_minutes'] ?? 9999) <= (int) $aggregated[$key]['lag_minutes']) {
            $aggregated[$key]['lag_minutes'] = (int) ($c['lag_minutes'] ?? 9999);
            $aggregated[$key]['value'] = $c['value'] ?? 0;
            $aggregated[$key]['value_mgdl'] = $c['value_mgdl'] ?? $c['value'] ?? 0;
            $aggregated[$key]['unit'] = $c['unit'] ?? 'mg/dL';
        }
    }
    $aggregated = array_values($aggregated);
    usort($aggregated, static fn ($a, $b) => abs((float) $b['shap_mgdl']) <=> abs((float) $a['shap_mgdl']));
    return $aggregated;
}

/** Ringkasan top-N kontribusi SHAP untuk daftar/tabel. */
function top_contributions(array $record, int $limit = 3): array
{
    $contribs = $record['shap']['contributions'] ?? [];
    $contribs = normalize_shap_contributions($record, $contribs);
    $contribs = aggregate_shap_contributions($contribs);
    $contribs = array_values(array_filter($contribs, static fn ($c) => abs((float) ($c['shap_mgdl'] ?? 0)) >= 0.1));
    return array_slice($contribs, 0, $limit);
}
