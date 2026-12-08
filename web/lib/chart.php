<?php
declare(strict_types=1);

/**
 * Menyusun payload chart dari data nyata.
 * Nilai terukur dan prediksi selalu dipisahkan menjadi dua dataset.
 *
 * @param float[]  $values     pembacaan terukur (mg/dL)
 * @param string[] $timestamps timestamp dataset 'd-m-Y H:i:s' (boleh kosong)
 * @param array|null $prediction ['value'=>float,'ts'=>?string,'risk_class'=>string,'label'=>?string]
 */
function chart_payload(array $values, array $timestamps, ?array $prediction = null, string $summary = ''): array
{
    $values = array_values($values);
    $timestamps = array_values($timestamps);
    $n = count($values);

    $labels = [];
    $tooltips = [];
    $observed = [];
    $lastDate = null;
    $prevTs = null;
    $gaps = 0;

    for ($i = 0; $i < $n; $i++) {
        $dt = parse_dataset_ts($timestamps[$i] ?? null);

        // Putuskan garis pada celah waktu nyata (lebih dari 5,5 menit),
        // agar tidak tampak seperti rangkaian pengukuran yang kontinu.
        if ($dt && $prevTs instanceof DateTimeInterface) {
            $gap = $dt->getTimestamp() - $prevTs->getTimestamp();
            if ($gap > 330) {
                $minutes = max(1, (int) round($gap / 60));
                $gapText = $minutes >= 60
                    ? intdiv($minutes, 60) . ' jam' . ($minutes % 60 ? ' ' . ($minutes % 60) . ' menit' : '')
                    : $minutes . ' menit';
                $labels[]   = '';
                $tooltips[] = 'Celah data ' . $gapText . ' — garis diputus';
                $observed[] = null;
                $gaps++;
            }
        }

        if ($dt) {
            $date = $dt->format('Y-m-d');
            $labels[] = ($date === $lastDate ? $dt->format('H:i') : $dt->format('d/m H:i'));
            $lastDate = $date;
            $tooltips[] = format_ts($timestamps[$i]);
            $prevTs = $dt;
        } else {
            $minutesBack = ($n - 1 - $i) * 5;
            $labels[] = $minutesBack === 0 ? 'Sekarang' : '-' . $minutesBack . ' m';
            $tooltips[] = $minutesBack === 0 ? 'Pembacaan terakhir' : $minutesBack . ' menit lalu';
        }

        $observed[] = $values[$i];
    }

    // Titik prediksi 30 menit setelah pembacaan terakhir (jika ada).
    $predValue  = $prediction['value'] ?? null;
    $predTs     = $prediction['ts'] ?? null;
    $pointCount = count($observed);
    $predicted  = [];

    if ($predValue !== null) {
        $dtPred = parse_dataset_ts($predTs);
        if ($dtPred) {
            $labels[]   = $dtPred->format('H:i');
            $tooltips[] = format_ts($predTs) . ' (prediksi)';
        } else {
            $labels[]   = '+30 m';
            $tooltips[] = '30 menit setelah pembacaan terakhir (prediksi)';
        }

        $observed[] = null;
        $predicted  = array_fill(0, max(0, $pointCount - 1), null);
        $predicted[] = $pointCount > 0 ? $values[$n - 1] : null;
        $predicted[] = (float) $predValue;
    }

    // Ringkasan teks untuk pembaca layar bila pemanggil tidak menyediakan.
    if ($summary === '') {
        $parts = [count($values) . ' pembacaan glukosa terukur'];
        if ($n > 0) {
            $parts[] = 'rentang ' . format_glucose(min($values), 0)
                . ' sampai ' . format_glucose(max($values), 0) . ' mg/dL';
        }
        if ($n > 0 && !empty($timestamps)) {
            $parts[] = 'dari ' . format_ts($timestamps[0] ?? null)
                . ' hingga ' . format_ts($timestamps[$n - 1] ?? null);
        }
        if ($predValue !== null) {
            $parts[] = 'prediksi ' . format_glucose((float) $predValue, 1) . ' mg/dL';
        }
        if ($gaps > 0) {
            $parts[] = $gaps . ' celah waktu diputus';
        }
        $summary = 'Grafik ' . implode('. ', $parts) . '.';
    }

    return [
        'labels'     => $labels,
        'tooltips'   => $tooltips,
        'observed'   => $observed,
        'predicted'  => $predicted,
        'prediction' => $predValue === null ? null : [
            'value'     => (float) $predValue,
            'riskClass' => $prediction['risk_class'] ?? 'normal',
            'label'     => $prediction['label'] ?? 'Prediksi 30 menit',
        ],
        'bands'   => true,
        'gaps'    => $gaps,
        'summary' => $summary,
    ];
}

/** Payload untuk halaman prediksi: 48 input + satu titik prediksi. */
function chart_payload_prediction(array $inputValues, array $inputTimestamps, float $predicted, string $riskClass): array
{
    $lastTs = end($inputTimestamps) ?: null;
    $predTs = $lastTs ? ts_plus_minutes($lastTs, 30) : null;
    $summary = count($inputValues) . ' pembacaan terukur'
        . ($lastTs ? ' hingga ' . format_ts($lastTs) : '')
        . ', prediksi ' . format_glucose($predicted, 1) . ' mg/dL pada 30 menit berikutnya.';

    return chart_payload(
        $inputValues,
        $inputTimestamps,
        [
            'value'     => $predicted,
            'ts'        => $predTs,
            'risk_class'=> $riskClass,
            'label'     => 'Prediksi 30 menit',
        ],
        $summary
    );
}

/** JSON siap tempel di <script type="application/json">. */
function chart_json(array $payload): string
{
    return json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?: '{}';
}
