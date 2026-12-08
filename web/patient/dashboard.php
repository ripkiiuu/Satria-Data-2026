<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
require_patient();

$user      = current_user();
$pid       = (string) $user['patient_id'];
$apiStatus = api_status();

$data       = api_get('/patient/' . rawurlencode($pid) . '/glucose?split=testing&limit=288', 15);
$loadError  = isset($data['error']) ? (string) $data['error'] : null;

$values     = [];
$timestamps = [];
$stats      = [];
$features   = [];
$insulin    = null;
if (!$loadError) {
    $values     = array_map('floatval', $data['values'] ?? []);
    $timestamps = $data['timestamps'] ?? [];
    $stats      = $data['stats'] ?? [];
    $features   = $data['features'] ?? [];
    $insulin    = $data['insulin_type'] ?? null;
}

$latest    = $values ? (float) end($values) : null;
$latestTs  = $timestamps ? (string) end($timestamps) : null;
$latestFeatures = [];
foreach (['carbs', 'bolus_dose', 'basal_rate', 'heart_rate', 'steps'] as $featureName) {
    $series = $features[$featureName] ?? [];
    $latestFeatures[$featureName] = $series ? (float) end($series) : 0.0;
}
$status    = $latest !== null ? glucose_status($latest) : null;

$prediction = latest_prediction_for($pid);
$predictionMatchesLatest = $prediction && $latestTs !== null
    && (string) ($prediction['last_ts'] ?? '') === $latestTs;

$chartPrediction = null;
if ($predictionMatchesLatest) {
    $chartPrediction = [
        'value'      => (float) $prediction['predicted_mgdl'],
        'ts'         => $prediction['prediction_ts'] ?? null,
        'risk_class' => (string) ($prediction['risk_class'] ?? 'normal'),
        'label'      => 'Perkiraan 30 menit',
    ];
}

// Pasien hanya melihat 6 jam terakhir (72 × 5 menit) agar grafik tidak padat.
// Riwayat 24 jam lengkap tetap tersedia untuk admin.
const PATIENT_CHART_POINTS = 72;
$chartValues = array_slice($values, -PATIENT_CHART_POINTS);
$chartTs     = array_slice($timestamps, -PATIENT_CHART_POINTS);

$chart = chart_payload(
    $chartValues,
    $chartTs,
    $chartPrediction,
    'Grafik glukosa 6 jam terakhir' . ($latestTs ? ' hingga ' . format_ts($latestTs) : '')
        . ($chartPrediction ? ', dengan satu titik perkiraan ' . format_glucose((float) $prediction['predicted_mgdl'], 1) . ' mg/dL' : '') . '.'
);

$riskMeta = $prediction ? risk_meta($prediction['risk_level'] ?? null) : null;
$predictionIsCurrent = $prediction && ($prediction['model_version'] ?? '') === ($apiStatus['model_version'] ?? null);

// Arah 30 menit terakhir, memakai pembacaan nyata (interval 5 menit).
$trendPrev = count($values) >= 7 ? (float) $values[count($values) - 7] : null;
$trendDelta = ($latest !== null && $trendPrev !== null) ? $latest - $trendPrev : null;
$trendText = '';
if ($trendDelta !== null) {
    if (abs($trendDelta) < 0.5) {
        $trendText = 'Relatif sama dengan 30 menit sebelumnya (' . format_glucose($trendPrev) . ' mg/dL).';
    } else {
        $trendText = ucfirst($trendDelta > 0 ? 'naik' : 'turun') . ' ' . format_glucose(abs($trendDelta))
            . ' mg/dL dibanding 30 menit sebelumnya (' . format_glucose($trendPrev) . ' mg/dL).';
    }
}

$headline = match ($status['key'] ?? '') {
    'critical-low'  => 'Pembacaan terakhir jauh di bawah target.',
    'low'           => 'Pembacaan terakhir di bawah target.',
    'high'          => 'Pembacaan terakhir di atas target.',
    'critical-high' => 'Pembacaan terakhir jauh di atas target.',
    default         => 'Pembacaan terakhir masih di rentang target.',
};

$statusNote = match ($status['key'] ?? '') {
    'critical-low'  => 'Nilai ini berada di bawah 54 mg/dL.',
    'low'           => 'Nilai ini berada di 54–69 mg/dL.',
    'high'          => 'Nilai ini berada di 181–250 mg/dL.',
    'critical-high' => 'Nilai ini berada di atas 250 mg/dL.',
    default         => 'Masih di dalam rentang target 70–180 mg/dL.',
};

$predictionDelta = ($prediction && $latest !== null)
    ? (float) $prediction['predicted_mgdl'] - $latest
    : null;
$predictionText = '';
if ($predictionDelta !== null) {
    if (abs($predictionDelta) < 0.05) {
        $predictionText = 'Hampir sama dengan pembacaan terakhir.';
    } else {
        $predictionText = 'Model memperkirakan ' . ($predictionDelta > 0 ? 'naik ' : 'turun ')
            . format_glucose(abs($predictionDelta), 1) . ' mg/dL dari pembacaan terakhir.';
    }
}

$topShap = $prediction ? top_contributions($prediction, 3) : [];
$topShapAll = $prediction ? top_contributions($prediction, 12) : [];

ui_start('Ringkasan saya', 'dashboard', 'patient-dashboard-page', $apiStatus);
ui_api_alert($apiStatus);
ui_page_header(
    'Gula darah Anda',
    'Pembacaan terakhir dan perkiraan 30 menit setelahnya untuk akun Pasien ' . $pid . '.',
    '<a class="btn btn-secondary" href="/patient/history.php">' . icon('clock', 15) . ' Riwayat prediksi</a>'
    . '<a class="btn btn-primary" href="/predict.php">' . icon('pulse', 15) . ' Prediksi baru</a>'
);
?>

<?php if ($loadError): ?>
    <?php ui_empty('Data glukosa belum dapat dimuat', $loadError, '<a class="btn btn-secondary btn-sm" href="/patient/dashboard.php">Muat ulang</a>', 'alert'); ?>
<?php else: ?>

<section class="reading-board" aria-labelledby="reading-board-title">
    <div class="reading-board-top">
        <div>
            <p class="eyebrow">Pembacaan terakhir</p>
            <h2 id="reading-board-title"><?= h($headline) ?></h2>
        </div>
        <span class="reading-board-time"><?= h(format_ts($latestTs)) ?></span>
    </div>

    <div class="reading-pair">
        <div class="reading-cell">
            <span class="reading-cell-label">Tercatat</span>
            <div class="reading-number metric-value--<?= h($status['class'] ?? 'neutral') ?>">
                <?= h(format_glucose($latest)) ?><small>mg/dL</small>
            </div>
            <div class="reading-cell-badges">
                <?= $status ? status_badge($status['class'], $status['label']) : '' ?>
                <span class="tag"><?= h($status['criteria'] ?? '') ?></span>
            </div>
            <p class="reading-cell-note"><?= h($statusNote) ?><?= $trendText !== '' ? ' ' . h($trendText) : '' ?></p>
        </div>

        <div class="reading-sep" aria-hidden="true">
            <span class="reading-sep-arrow">→</span>
            <span class="reading-sep-label">30 menit</span>
        </div>

        <div class="reading-cell reading-cell--prediction">
            <?php if ($prediction): ?>
                <span class="reading-cell-label">Perkiraan model</span>
                <div class="reading-number metric-value--<?= h($riskMeta['class'] ?? 'neutral') ?>">
                    <?= h(format_glucose((float) $prediction['predicted_mgdl'], 1)) ?><small>mg/dL</small>
                </div>
                <div class="reading-cell-badges">
                    <?= risk_badge($prediction['risk_level'] ?? null) ?>
                    <?php if (!empty($prediction['prediction_ts'])): ?>
                    <span class="tag"><?= h(format_ts($prediction['prediction_ts'])) ?></span>
                    <?php endif; ?>
                </div>
                <p class="reading-cell-note">
                    <?= h($predictionText) ?>
                    <?php if (!empty($prediction['risk_message'])): ?>
                    <span class="reading-cell-soft"><?= h($prediction['risk_message']) ?></span>
                    <?php endif; ?>
                </p>
                <?php if (!$predictionMatchesLatest): ?>
                <p class="reading-cell-warning">Perkiraan ini dibuat dari jendela pembacaan yang berbeda dari data terbaru, jadi tidak digambar pada grafik.</p>
                <?php endif; ?>
                <a class="link-arrow" href="/predict.php?prediction=<?= rawurlencode((string) ($prediction['id'] ?? '')) ?>">Lihat hasil lengkap <?= icon('arrow', 14) ?></a>
            <?php else: ?>
                <span class="reading-cell-label">Perkiraan model</span>
                <div class="reading-number reading-number--empty">—</div>
                <p class="reading-cell-note">Belum ada perkiraan untuk pembacaan ini. Model membutuhkan 48 langkah data terakhir, setara empat jam.</p>
                <a class="btn btn-primary btn-sm" href="/predict.php"><?= icon('pulse', 14) ?> Buat perkiraan</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="reading-board-foot">
        <p><?= icon('info', 14) ?> <strong>Perkiraan bukan pengukuran.</strong> Konfirmasi dengan glukometer atau CGM sebelum mengambil keputusan perawatan.</p>
        <span class="reading-board-demo">Data demo OhioT1DM</span>
    </div>
</section>

<div class="grid grid--sidebar">
    <section class="panel" aria-labelledby="my-chart-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="my-chart-title">6 jam terakhir</h2>
                <p class="panel-sub">Gula darah Anda beberapa jam terakhir<?= $chartPrediction ? ', dengan titik perkiraan 30 menit di ujung kanan' : '' ?>.</p>
            </div>
            <div class="chart-legend">
                <span class="legend-item"><span class="legend-line"></span>Tercatat</span>
                <?php if ($chartPrediction): ?><span class="legend-item"><span class="legend-line legend-line--dashed"></span>Perkiraan</span><?php endif; ?>
                <span class="legend-item"><span class="legend-band"></span>Target</span>
            </div>
        </div>
        <div class="panel-body">
            <?php if (count($chartValues) < 2): ?>
                <div class="chart-empty">Riwayat belum cukup untuk digambar.</div>
            <?php else: ?>
                <div class="chart-shell chart-shell--lg">
                    <canvas data-chart-source="chart-patient-dashboard" aria-label="Grafik glukosa 6 jam terakhir"></canvas>
                </div>
                <script type="application/json" id="chart-patient-dashboard"><?= chart_json($chart) ?></script>
                <div class="chart-meta">
                    <span><?= icon('info', 13) ?> Waktu mengikuti timestamp dataset, bukan waktu nyata.</span>
                    <span>Pita hijau adalah rentang target 70–180 mg/dL.</span>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <div class="stack">
        <?php if ($prediction && $topShap): ?>
        <section class="panel" aria-labelledby="why-title">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title" id="why-title">Kenapa perkiraannya begitu?</h2>
                    <p class="panel-sub">Hal yang paling diperhatikan model untuk perkiraan terakhir.</p>
                </div>
            </div>
            <div class="panel-body">
                <?= render_shap_plain($topShapAll, 3, false) ?>
                <p class="why-note">Ini bukan penyebab medis. Stres, sakit, atau makanan yang tidak tercatat belum dihitung.</p>
                <a class="link-arrow" href="/predict.php?prediction=<?= rawurlencode((string) ($prediction['id'] ?? '')) ?>">Lihat hasil lengkap <?= icon('arrow', 14) ?></a>
            </div>
        </section>
        <?php else: ?>
        <section class="panel" aria-labelledby="how-title">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title" id="how-title">Cara kerja perkiraan</h2>
                    <p class="panel-sub">Tiga hal yang perlu diketahui sebelum memakai hasilnya.</p>
                </div>
            </div>
            <div class="panel-body">
                <div class="how-list">
                    <div class="how-item">
                        <span class="how-num">1</span>
                        <div><strong>48 langkah × 6 fitur</strong><p>Setara 4 jam dengan interval 5 menit: glukosa, karbohidrat, insulin, detak jantung, dan langkah.</p></div>
                    </div>
                    <div class="how-item">
                        <span class="how-num">2</span>
                        <div><strong>Satu angka untuk 30 menit</strong><p>Model tidak menggambar kurva masa depan; hasilnya satu nilai perkiraan.</p></div>
                    </div>
                    <div class="how-item">
                        <span class="how-num">3</span>
                        <div><strong>Enam jenis data</strong><p>Glukosa, karbohidrat, bolus, basal, detak jantung, dan langkah dari 4 jam terakhir.</p></div>
                    </div>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <section class="panel panel--muted" aria-labelledby="context-title">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title" id="context-title">Data akun demo</h2>
                </div>
            </div>
            <div class="panel-body">
                <div class="kv-list kv-list--single">
                    <div class="kv-item"><span class="kv-key">ID pasien</span><span class="kv-val">Pasien <?= h($pid) ?></span></div>
                    <div class="kv-item"><span class="kv-key">Jenis insulin</span><span class="kv-val"><?= h($insulin ?? 'tidak tercatat') ?></span></div>
                    <div class="kv-item"><span class="kv-key">Karbohidrat terakhir</span><span class="kv-val"><?= h(number_format($latestFeatures['carbs'], 1, ',', '.')) ?> g</span></div>
                    <div class="kv-item"><span class="kv-key">Insulin bolus terakhir</span><span class="kv-val"><?= h(number_format($latestFeatures['bolus_dose'], 2, ',', '.')) ?> U</span></div>
                </div>
                <p class="why-note">Data berasal dari dataset riset OhioT1DM yang dianonimkan. Akun ini tidak terhubung ke rekam medis nyata.</p>
            </div>
        </section>
    </div>
</div>

<?php endif; ?>

<?php ui_end(); ?>
