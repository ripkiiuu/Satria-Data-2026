<?php
declare(strict_types=1);

function signed_value(float $value, int $decimals = 1): string
{
    $abs = abs($value);
    $sign = $value > 0 ? '+' : ($value < 0 ? '−' : '±');
    return $sign . number_format($abs, $decimals, ',', '.');
}

/** Nilai fitur dengan satuan yang sesuai (mg/dL, g, U, bpm, langkah). */
function feature_value_display(array $c): string
{
    $unit = (string) ($c['unit'] ?? 'mg/dL');
    $raw = $c['value'] ?? $c['value_mgdl'] ?? 0;
    $decimals = in_array($unit, ['bpm', 'langkah'], true) ? 0 : 1;
    return format_glucose((float) $raw, $decimals) . ' ' . $unit;
}

/**
 * Merender penjelasan SHAP lokal dari record prediksi yang tersimpan.
 * Semua angka berasal dari respons /explain, bukan dibuat di tampilan.
 */
function render_shap_block(array $record, string $audience = 'patient', string $heading = 'Mengapa model memprediksi nilai ini?'): string
{
    $shap = $record['shap'] ?? [];
    $contributions = $shap['contributions'] ?? [];
    $baseline = (float) ($shap['baseline_mgdl'] ?? 0);
    $prediction = (float) ($record['predicted_mgdl'] ?? 0);
    $technical = $audience === 'admin';

    if (!$contributions) {
        return '<div class="empty-state"><span class="empty-icon">' . icon('info', 20) . '</span>'
            . '<div><strong>Penjelasan SHAP belum tersedia</strong>'
            . '<p>Record prediksi ini tidak memiliki atribusi SHAP. Jalankan prediksi baru untuk menghasilkan penjelasan.</p></div></div>';
    }

    $contributions = normalize_shap_contributions($record, $contributions);
    $window = $record['input_window'] ?? [];

    // Ringkasan utama dijumlahkan per jenis fitur (48 lag), bukan per lag.
    // Rincian 288 nilai tetap tersedia di bagian teknis di bawah.
    $featureContributions = aggregate_shap_contributions($contributions);

    $top = $featureContributions[0];
    $topAbs = abs((float) $top['shap_mgdl']);
    $maxAbs = max(1.0, ...array_map(static fn ($c) => abs((float) $c['shap_mgdl']), $featureContributions));
    $limit = $technical ? count($featureContributions) : min(6, count($featureContributions));
    $shown = array_slice($featureContributions, 0, $limit);
    $brief = array_slice($featureContributions, 0, 3);

    $lastValue = $window ? (float) $window[count($window) - 1] : null;
    $delta = $lastValue !== null ? $prediction - $lastValue : null;

    // Ringkasan yang bisa dibaca tanpa memahami istilah SHAP.
    $headline = 'Model memperkirakan <strong>' . h(format_glucose($prediction, 1)) . ' mg/dL</strong>'
        . ' pada 30 menit setelah pembacaan terakhir';
    if ($lastValue !== null && $delta !== null) {
        $headline .= '. Dibanding pembacaan terakhir <strong>' . h(format_glucose($lastValue, 1)) . ' mg/dL</strong>, '
            . 'perkiraan ini ' . ($delta > 0 ? 'lebih tinggi' : ($delta < 0 ? 'lebih rendah' : 'sama'))
            . ($delta != 0 ? ' <strong>' . h(format_glucose(abs($delta), 1)) . ' mg/dL</strong>' : '');
    }
    $headline .= '.';

    $driverItems = '';
    foreach ($brief as $c) {
        $v = (float) $c['shap_mgdl'];
        $driverItems .= '<li class="why-item">'
            . '<span class="why-name">' . h($c['label'])
            . '<small>' . h(feature_value_display($c)) . '</small></span>'
            . '<span class="why-effect why-effect--' . ($v >= 0 ? 'up' : 'down') . '">'
            . h(signed_value($v)) . ' mg/dL</span>'
            . '</li>';
    }

    $nonGlucose = array_slice(array_values(array_filter(
        $featureContributions,
        static fn (array $c): bool => ($c['feature'] ?? 'glucose') !== 'glucose'
    )), 0, 2);
    $extraFactorText = implode(', ', array_map(
        static fn (array $c): string => h((string) ($c['label'] ?? ''))
            . ' (' . h(signed_value((float) ($c['shap_mgdl'] ?? 0))) . ' mg/dL)',
        $nonGlucose
    ));

    $html = '<div class="shap-brief">'
        . '<p class="shap-brief-kicker">Ringkasan</p>'
        . '<p class="shap-brief-text">' . $headline . '</p>'
        . '</div>';

    // Pasien: penjelasan bahasa sehari-hari tanpa angka SHAP dan grafik teknis.
    if (!$technical) {
        return $html . render_shap_plain($featureContributions)
            . '<p class="shap-note shap-note--limit">Penjelasan ini menunjukkan data mana yang paling diperhatikan model, '
            . 'bukan penyebab medis. Faktor seperti stres, sakit, atau makanan yang tidak tercatat belum dihitung.</p>';
    }

    $html .= '<div class="shap-factors">'
        . '<h3 class="shap-factors-title">Faktor yang paling memengaruhi perkiraan ini</h3>'
        . '<ol class="why-list">' . $driverItems . '</ol>'
        . ($nonGlucose ? '<p class="shap-factors-note shap-factors-note--extra"><strong>Faktor non-glukosa teratas:</strong> ' . $extraFactorText . '.</p>' : '')
        . '<p class="shap-factors-note">Kontribusi tiap faktor menjumlahkan seluruh lag dalam jendela input; nilai fitur yang ditampilkan adalah pembacaan terbaru. '
        . 'Angka di kanan adalah selisih keluaran model dari <strong>pola acuan '
        . h(format_glucose($baseline, 1)) . ' mg/dL</strong>, bukan perubahan gula darah Anda. '
        . 'Faktor-faktor bisa saling meniadakan, sehingga perubahan akhir lebih kecil daripada angka masing-masing. '
        . 'Tanda minus berarti model terdorong ke nilai yang lebih rendah dari pola acuan, bukan berarti gula darah sedang turun.</p>'
        . '</div>';

    $html .= '<p class="shap-note shap-note--limit"><strong>Apakah karena makanan, insulin, atau aktivitas?</strong> '
        . 'Model sekarang menerima karbohidrat, bolus insulin, basal insulin, detak jantung, dan langkah '
        . 'selama 4 jam terakhir. Kontribusi faktor-faktor itu terlihat pada rincian di bawah. '
        . 'Yang belum dihitung: makanan yang tidak tercatat, stres, penyakit, dan faktor klinis lain. '
        . 'Kontribusi model bukan bukti sebab-akibat.</p>';

    // Skala baseline → prediksi
    $scaleLo = min($baseline, $prediction) - 25;
    $scaleHi = max($baseline, $prediction) + 25;
    $scaleLo = max(40, $scaleLo);
    $scaleHi = min(400, $scaleHi);
    $span = max(1, $scaleHi - $scaleLo);
    $bPct = max(0, min(100, ($baseline - $scaleLo) / $span * 100));
    $pPct = max(0, min(100, ($prediction - $scaleLo) / $span * 100));

    // Rincian teknis: tersedia untuk semua, terbuka untuk admin.
    $html .= '<details class="disclosure shap-details">'
        . '<summary>Lihat rincian perhitungan SHAP (' . count($contributions) . ' kontribusi)</summary>'
        . '<div class="disclosure-body">';

    $html .= '<p class="shap-intro">SHAP membandingkan keluaran model dengan <strong>baseline</strong> — '
        . 'rata-rata pola dari ' . h((string) ($shap['background_samples'] ?? '—')) . ' jendela data testing. '
        . 'Semakin jauh batang dari garis nol, semakin besar pengaruh nilai fitur itu pada perkiraan. '
        . 'Kontribusi model bukan bukti sebab-akibat.</p>';

    $html .= '<div class="grid grid--2" style="margin:16px 0;">';
    foreach ([1 => 'Membuat perkiraan lebih tinggi', -1 => 'Membuat perkiraan lebih rendah'] as $sign => $title) {
        $drivers = array_values(array_filter($featureContributions, static fn ($c) => (float) $c['shap_mgdl'] * $sign > 0));
        $html .= '<div class="panel panel--muted"><div class="panel-body"><h3 class="section-title">' . h($title) . '</h3>';
        if (!$drivers) {
            $html .= '<p class="field-hint">Tidak ada kontribusi pada arah ini.</p>';
        } else {
            $html .= '<ul class="shap-driver-list">';
            foreach (array_slice($drivers, 0, 3) as $driver) {
                $html .= '<li><span>' . h($driver['label']) . ' <small>' . h(feature_value_display($driver))
                    . '</small></span><strong>' . h(signed_value((float) $driver['shap_mgdl'])) . ' mg/dL</strong></li>';
            }
            $html .= '</ul>';
        }
        $html .= '</div></div>';
    }
    $html .= '</div>';

    $html .= '<div class="shap-scale" aria-label="Baseline ' . h(format_glucose($baseline, 1)) . ' mg/dL, prediksi ' . h(format_glucose($prediction, 1)) . ' mg/dL">'
        . '<span class="shap-scale-value">' . h(format_glucose($baseline, 1)) . '<span>Baseline</span></span>'
        . '<span class="shap-scale-track">'
        . '<span class="shap-scale-fill" style="left:' . h((string) min($bPct, $pPct)) . '%; width:' . h((string) abs($pPct - $bPct)) . '%"></span>'
        . '<span class="shap-scale-mark shap-scale-mark--baseline" style="left:' . h((string) $bPct) . '%"></span>'
        . '<span class="shap-scale-mark shap-scale-mark--pred" style="left:' . h((string) $pPct) . '%"></span>'
        . '</span>'
        . '<span class="shap-scale-value">' . h(format_glucose($prediction, 1)) . '<span>Prediksi</span></span>'
        . '</div>';

    $html .= '<div class="shap-list" role="list" aria-label="Kontribusi fitur terhadap prediksi">';
    foreach ($shown as $c) {
        $v = (float) $c['shap_mgdl'];
        $width = $v == 0 ? 0 : min(48, max(1.6, abs($v) / $maxAbs * 48));
        $isPos = $v >= 0;
        $style = $isPos
            ? 'left:50%;width:' . number_format($width, 2, '.', '') . '%'
            : 'left:' . number_format(50 - $width, 2, '.', '') . '%;width:' . number_format($width, 2, '.', '') . '%';
        $html .= '<div class="shap-row" role="listitem" title="' . h($c['label']) . ' pada ' . h(feature_value_display($c)) . '">'
            . '<div class="shap-feature">' . h($c['label']) . '<span>' . h(feature_value_display($c)) . '</span></div>'
            . '<div class="shap-value">' . ($v == 0 ? 'netral' : ($isPos ? 'lebih tinggi' : 'lebih rendah')) . '</div>'
            . '<div class="shap-track"><span class="shap-axis"></span><span class="shap-fill shap-fill--' . ($isPos ? 'pos' : 'neg') . '" style="' . $style . '"></span></div>'
            . '<div class="shap-contrib shap-contrib--' . ($isPos ? 'pos' : 'neg') . '">' . h(signed_value($v)) . '<span>mg/dL</span></div>'
            . '</div>';
    }
    $html .= '</div>';

    $html .= '<div class="shap-legend">'
        . '<span class="shap-legend-item"><span class="shap-swatch shap-swatch--neg"></span>Mendorong perkiraan lebih rendah</span>'
        . '<span class="shap-legend-item"><span class="shap-swatch shap-swatch--pos"></span>Mendorong perkiraan lebih tinggi</span>'
        . '<span class="shap-legend-item">' . icon('info', 13) . 'Batang diukur dari garis nol (baseline)</span>'
        . '</div>';

    $html .= '<div class="table-wrap" style="margin-top:16px;"><table class="table table--compact">'
        . '<thead><tr><th scope="col">Fitur</th><th scope="col">Nilai fitur</th><th scope="col">Kontribusi SHAP</th><th scope="col">Arah</th></tr></thead><tbody>';
    foreach ($contributions as $c) {
        $v = (float) $c['shap_mgdl'];
        $html .= '<tr><td>' . h($c['label']) . '</td>'
            . '<td class="cell-num">' . h(feature_value_display($c)) . '</td>'
            . '<td class="cell-num">' . h(signed_value($v)) . ' mg/dL</td>'
            . '<td>' . ($v >= 0 ? 'Lebih tinggi' : 'Lebih rendah') . '</td></tr>';
    }
    $html .= '</tbody></table></div>'
        . '<p class="shap-note">Baseline penjelasan: <strong>' . h(format_glucose($baseline, 1)) . ' mg/dL</strong>. '
        . 'Baseline + jumlah seluruh kontribusi = prediksi model ('
        . h(format_glucose($prediction, 1)) . ' mg/dL). Selisih pembulatan: '
        . h(number_format((float) ($shap['additivity_residual_mgdl'] ?? 0), 3, ',', '.')) . ' mg/dL.</p>'
        . '<div class="kv-list" style="margin-top:10px;">'
        . '<div class="kv-item"><span class="kv-key">Metode</span><span class="kv-val">' . h((string) ($shap['method_name'] ?? ($shap['method']['name'] ?? 'Kernel SHAP'))) . '</span></div>'
        . '<div class="kv-item"><span class="kv-key">Jumlah sampel koalisi</span><span class="kv-val">' . h((string) ($shap['nsamples'] ?? '—')) . '</span></div>'
        . '<div class="kv-item"><span class="kv-key">Baseline</span><span class="kv-val">' . h((string) ($shap['background_source'] ?? '—')) . '</span></div>'
        . '<div class="kv-item"><span class="kv-key">Ruang keluaran</span><span class="kv-val">' . h((string) ($shap['output_space'] ?? 'mg/dL')) . '</span></div>'
        . '</div>'
        . '</div></details>';

    return $html;
}

/**
 * Kalimat sederhana untuk pasien: faktor teratas + arah pengaruhnya, tanpa angka.
 * @param array $featureContributions hasil aggregate_shap_contributions()
 */
function render_shap_plain(array $featureContributions, int $limit = 3, bool $withTitle = true): string
{
    $plain = [
        'glucose'    => 'Pola gula darah Anda 4 jam terakhir',
        'carbs'      => 'Asupan karbohidrat (makanan) yang tercatat',
        'bolus_dose' => 'Insulin bolus (sebelum makan)',
        'basal_rate' => 'Insulin basal (latar)',
        'heart_rate' => 'Detak jantung',
        'steps'      => 'Aktivitas fisik (jumlah langkah)',
    ];
    $items = '';
    foreach (array_slice($featureContributions, 0, $limit) as $c) {
        $v = (float) ($c['shap_mgdl'] ?? 0);
        $name = $plain[$c['feature'] ?? ''] ?? (string) ($c['label'] ?? '');
        $dir = $v >= 0 ? 'up' : 'down';
        $items .= '<li class="why-item"><span class="why-name">' . h($name) . '</span>'
            . '<span class="why-effect why-effect--' . $dir . '">'
            . ($v >= 0 ? '↑ cenderung menaikkan' : '↓ cenderung menurunkan') . '</span></li>';
    }
    return '<div class="shap-factors"' . ($withTitle ? '' : ' style="margin-top:0"') . '>'
        . ($withTitle ? '<h3 class="shap-factors-title">Hal yang paling diperhatikan model</h3>' : '')
        . '<ol class="why-list">' . $items . '</ol></div>';
}

/** @return string HTML daftar rekomendasi konservatif. */
function render_recommendations(array $record, string $audience = 'patient'): string
{
    $recs = build_recommendations($record, $audience);
    $html = '<div class="rec-list">';
    foreach ($recs as $rec) {
        $iconName = $rec['tone'] === 'danger' ? 'alert' : ($rec['tone'] === 'warning' ? 'alert' : ($rec['tone'] === 'normal' ? 'check' : 'info'));
        $html .= '<div class="rec rec--' . h($rec['tone']) . '">'
            . '<span class="rec-icon">' . icon($iconName, 15) . '</span>'
            . '<div><div class="rec-title">' . h($rec['title']) . '</div>'
            . '<div class="rec-body">' . h($rec['body']) . '</div></div>'
            . '</div>';
    }
    $html .= '</div>';
    return $html;
}

/** Ringkasan kontribusi untuk tooltip/daftar ringkas. */
function shap_brief(array $record): string
{
    $top = top_contributions($record, 1);
    if (!$top) {
        return 'Tanpa kontribusi dominan';
    }
    $c = $top[0];
    return $c['label'] . ' (' . signed_value((float) $c['shap_mgdl']) . ' mg/dL)';
}
