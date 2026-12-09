<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
require_admin();

$pid = trim((string) ($_GET['id'] ?? ''));
if ($pid === '') {
    redirect('/admin/patients.php');
}

$apiStatus = api_status();
$rangeParam = $_GET['range'] ?? '24h';
$rangeMap   = ['6h' => 72, '24h' => 288];
$rangeKey   = array_key_exists($rangeParam, $rangeMap) ? $rangeParam : '24h';
$limit      = $rangeMap[$rangeKey];
$rangeLabel = $rangeKey === '6h' ? '6 jam' : '24 jam';

$data     = api_get('/patient/' . rawurlencode($pid) . '/glucose?split=testing&limit=' . $limit, 15);
$loadError = isset($data['error']) ? (string) $data['error'] : null;

$values     = [];
$timestamps = [];
$stats      = [];
$insulin    = null;
$name       = 'Pasien ' . $pid;

if (!$loadError) {
    $values     = array_map('floatval', $data['values'] ?? []);
    $timestamps = $data['timestamps'] ?? [];
    $stats      = $data['stats'] ?? [];
    $insulin    = $data['insulin_type'] ?? null;
}

$latest      = $values ? (float) end($values) : null;
$latestTs    = $timestamps ? (string) end($timestamps) : null;
$latestStatus = $latest !== null ? glucose_status($latest) : null;

/* Prediksi tersimpan untuk pasien ini */
$predictionRecords = prediction_records_for($pid, 48);
$selectedPrediction = null;
$predictionNotice = null;
if (isset($_GET['prediction'])) {
    $candidate = prediction_for_id((string) $_GET['prediction']);
    if ($candidate && (string) ($candidate['patient_id'] ?? '') === $pid) {
        $selectedPrediction = $candidate;
    } else {
        $selectedPrediction = $predictionRecords[0] ?? null;
        $predictionNotice = $candidate
            ? 'Prediksi yang diminta bukan milik pasien ini. Menampilkan prediksi terbaru pasien.'
            : 'Prediksi yang diminta tidak ditemukan. Menampilkan prediksi terbaru pasien.';
    }
} else {
    $selectedPrediction = $predictionRecords[0] ?? null;
}

/* Jalankan prediksi + SHAP untuk jendela terbaru */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'explain') {
    verify_csrf();
    $window = patient_window($pid);
    if (isset($window['error'])) {
        flash('patient_error', (string) $window['error']);
        redirect('/admin/patient.php?id=' . rawurlencode($pid));
    }
    $winValues = array_map('floatval', array_slice($window['values'] ?? [], -48));
    $winTs     = array_slice($window['timestamps'] ?? [], -48);
    if (count($winValues) < 48) {
        flash('patient_error', 'Data pasien belum memiliki 48 langkah terakhir.');
        redirect('/admin/patient.php?id=' . rawurlencode($pid));
    }

    $resp = api_post('/explain', ['glucose_history' => $winValues, 'patient_id' => $pid], 60);
    if (isset($resp['error'])) {
        flash('patient_error', (string) $resp['error']);
        redirect('/admin/patient.php?id=' . rawurlencode($pid));
    }

    $rm = risk_meta($resp['risk']['level'] ?? null);
    $record = [
        'patient_id'       => $pid,
        'actor'            => current_user()['username'],
        'actor_role'       => 'admin',
        'source'           => 'dataset',
        'predicted_mgdl'   => (float) $resp['prediction_30min'],
        'baseline_mgdl'    => (float) $resp['baseline_mgdl'],
        'horizon_minutes'  => (int) ($resp['horizon_minutes'] ?? 30),
        'risk_level'       => (string) ($resp['risk']['level'] ?? ''),
        'risk_class'       => $rm['class'],
        'risk_label'       => $rm['label'],
        'risk_criteria'    => $rm['criteria'],
        'risk_message'     => (string) ($resp['risk']['message'] ?? ''),
        'model_version'    => (string) ($resp['model_version'] ?? ''),
        'generated_at'     => (string) ($resp['generated_at'] ?? gmdate('c')),
        'input_window'     => array_map('floatval', $resp['input_window'] ?? $winValues),
        'input_features'   => $resp['input_features'] ?? [],
        'input_timestamps' => $winTs,
        'last_ts'          => $winTs ? end($winTs) : null,
        'prediction_ts'    => ts_plus_minutes($winTs ? end($winTs) : null, 30),
        'warnings'         => $resp['warnings'] ?? [],
        'shap'             => [
            'method_name'       => (string) ($resp['method']['name'] ?? 'Kernel SHAP'),
            'nsamples'          => (int) ($resp['method']['nsamples'] ?? 0),
            'background_samples'=> (int) ($resp['method']['background_samples'] ?? 0),
            'background_source' => (string) ($resp['method']['background_source'] ?? ''),
            'output_space'      => (string) ($resp['method']['output_space'] ?? ''),
            'additivity_residual_mgdl' => (float) ($resp['method']['additivity_residual_mgdl'] ?? 0),
            'baseline_mgdl'     => (float) $resp['baseline_mgdl'],
            'contributions'     => $resp['contributions'] ?? [],
        ],
    ];
    $saved = prediction_record_save($record);
    flash('patient_ok', 'Prediksi dan penjelasan SHAP berhasil dihitung.');
    redirect('/admin/patient.php?id=' . rawurlencode($pid) . '&prediction=' . rawurlencode($saved['id']));
}

$errorMsg = flash('patient_error');
$okMsg    = flash('patient_ok');

$qualityWindow = $selectedPrediction['input_window']
    ?? ($values ? array_slice($values, -48) : []);
$quality = data_quality_notes(
    array_map('floatval', $qualityWindow),
    $selectedPrediction['warnings'] ?? []
);

/* Overlay prediksi pada chart hanya jika dibuat dari jendela terakhir. */
$chartPrediction = null;
if ($selectedPrediction && $latestTs !== null
    && (string) ($selectedPrediction['last_ts'] ?? '') === $latestTs) {
    $chartPrediction = [
        'value'      => (float) $selectedPrediction['predicted_mgdl'],
        'ts'         => $selectedPrediction['prediction_ts'] ?? null,
        'risk_class' => (string) ($selectedPrediction['risk_class'] ?? 'normal'),
        'label'      => 'Prediksi 30 menit',
    ];
}

$chart = chart_payload(
    $values,
    $timestamps,
    $chartPrediction,
    'Grafik ' . count($values) . ' pembacaan pada rentang ' . $rangeLabel
        . ($latestTs ? ' hingga ' . format_ts($latestTs) : '') . '.'
);

ui_start('Pasien ' . $pid, 'patients', 'patient-detail-page', $apiStatus);
ui_api_alert($apiStatus);
?>

<div class="breadcrumbs">
    <a href="/admin/dashboard.php">Ringkasan</a>
    <span aria-hidden="true"><?= icon('chevron', 12) ?></span>
    <a href="/admin/patients.php">Pasien</a>
    <span aria-hidden="true"><?= icon('chevron', 12) ?></span>
    <span>Pasien <?= h($pid) ?></span>
</div>

<?php if ($loadError): ?>
    <?php ui_empty('Data pasien tidak dapat dimuat', $loadError, '<a class="btn btn-secondary btn-sm" href="/admin/patients.php">Kembali ke daftar</a>', 'alert'); ?>
<?php else: ?>

<header class="patient-hero" style="margin-bottom:18px;">
    <span class="patient-hero-avatar" aria-hidden="true"><?= h(substr($pid, -2)) ?></span>
    <div>
        <h1><?= h($name) ?></h1>
        <div class="patient-hero-meta">
            <span>Insulin: <strong><?= h($insulin ?? 'tidak tercatat') ?></strong></span>
            <span>Data testing · interval 5 menit</span>
            <span><?= h(format_ts($latestTs)) ?></span>
        </div>
    </div>
    <div class="patient-hero-actions">
        <a class="btn btn-secondary" href="/admin/patients.php"><?= icon('chevron', 14) ?> Daftar pasien</a>
        <form method="post" action="/admin/patient.php?id=<?= rawurlencode($pid) ?>" data-loading-form>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="explain">
            <button type="submit" class="btn btn-primary"><?= icon('pulse', 15) ?> Hitung prediksi + SHAP</button>
        </form>
    </div>
</header>

<?php if ($errorMsg): ?>
<div class="notice notice--danger" role="alert" style="margin-bottom:16px;"><?= icon('alert', 16) ?><div><strong>Gagal</strong><p><?= h($errorMsg) ?></p></div></div>
<?php endif; ?>
<?php if ($okMsg): ?>
<div class="notice notice--info" role="status" style="margin-bottom:16px;"><?= icon('check', 16) ?><div><strong>Berhasil</strong><p><?= h($okMsg) ?></p></div></div>
<?php endif; ?>

<section class="metrics" aria-label="Ringkasan pasien">
    <div class="metric">
        <span class="metric-label">Pembacaan terakhir</span>
        <div class="metric-value metric-value--<?= h($latestStatus['class'] ?? 'neutral') ?>"><?= h(format_glucose($latest)) ?><small>mg/dL</small></div>
        <span class="metric-foot"><?= h($latestStatus['label'] ?? '—') ?> · <?= h(format_ts($latestTs)) ?></span>
    </div>
    <div class="metric">
        <span class="metric-label">Rata-rata <?= h($rangeLabel) ?></span>
        <div class="metric-value"><?= h(format_glucose((float) ($stats['mean'] ?? 0))) ?><small>mg/dL</small></div>
        <span class="metric-foot">Rentang <?= h(format_glucose((float) ($stats['min'] ?? 0))) ?>–<?= h(format_glucose((float) ($stats['max'] ?? 0))) ?></span>
    </div>
    <div class="metric">
        <span class="metric-label">Waktu dalam target</span>
        <div class="metric-value metric-value--normal"><?= h(number_format((float) ($stats['normal_pct'] ?? 0), 1, ',', '.')) ?><small>%</small></div>
        <span class="metric-foot">70–180 mg/dL</span>
    </div>
    <div class="metric">
        <span class="metric-label">Waktu hipo / hiper</span>
        <div class="metric-value" style="font-size:22px;"><?= h(number_format((float) ($stats['hypo_pct'] ?? 0), 1, ',', '.')) ?><small>% / <?= h(number_format((float) ($stats['hyper_pct'] ?? 0), 1, ',', '.')) ?>%</small></div>
        <span class="metric-foot">&lt; 70 / &gt; 180 mg/dL</span>
    </div>
</section>

<section class="panel" style="margin-top:18px;" aria-labelledby="patient-chart-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="patient-chart-title">Riwayat glukosa</h2>
            <p class="panel-sub">Observasi dari record data testing<?= $chartPrediction ? ' dan titik prediksi terbaru' : '' ?>.</p>
        </div>
        <div class="toolbar">
            <div class="chart-legend">
                <span class="legend-item"><span class="legend-line"></span>Terukur</span>
                <?php if ($chartPrediction): ?><span class="legend-item"><span class="legend-line legend-line--dashed"></span>Prediksi</span><?php endif; ?>
                <span class="legend-item"><span class="legend-band"></span>Target</span>
            </div>
            <div class="segmented" role="group" aria-label="Rentang waktu">
                <a class="btn btn-ghost btn-xs<?= $rangeKey === '6h' ? ' is-active' : '' ?>" style="<?= $rangeKey === '6h' ? 'background:var(--surface);color:var(--text);box-shadow:var(--shadow-xs);' : '' ?>" href="/admin/patient.php?id=<?= rawurlencode($pid) ?>&amp;range=6h<?= $selectedPrediction ? '&amp;prediction=' . rawurlencode($selectedPrediction['id']) : '' ?>">6 jam</a>
                <a class="btn btn-ghost btn-xs<?= $rangeKey === '24h' ? ' is-active' : '' ?>" style="<?= $rangeKey === '24h' ? 'background:var(--surface);color:var(--text);box-shadow:var(--shadow-xs);' : '' ?>" href="/admin/patient.php?id=<?= rawurlencode($pid) ?>&amp;range=24h<?= $selectedPrediction ? '&amp;prediction=' . rawurlencode($selectedPrediction['id']) : '' ?>">24 jam</a>
            </div>
        </div>
    </div>
    <div class="panel-body">
        <?php if (count($values) < 2): ?>
            <div class="chart-empty">Riwayat belum cukup untuk digambar.</div>
        <?php else: ?>
            <div class="chart-shell chart-shell--lg">
                <canvas data-chart-source="chart-patient" aria-label="Riwayat glukosa pasien <?= h($pid) ?>"></canvas>
            </div>
            <script type="application/json" id="chart-patient"><?= chart_json($chart) ?></script>
            <div class="chart-meta">
                <span><?= icon('info', 13) ?> Waktu mengikuti timestamp dataset, bukan waktu nyata.</span>
                <?php if (!empty($chart['gaps'])): ?><span>Garis diputus pada celah waktu lebih dari 5 menit.</span><?php endif; ?>
                <?php if ($selectedPrediction && !$chartPrediction): ?>
                <span>Prediksi tersimpan dibuat dari jendela berbeda sehingga tidak digambar pada grafik ini.</span>
                <?php endif; ?>
                <?php if ($chartPrediction): ?>
                <span>Garis putus-putus menghubungkan pembacaan terakhir dengan satu nilai prediksi.</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<div class="grid grid--sidebar" style="margin-top:18px;">
    <section class="panel" id="shap" aria-labelledby="shap-title">
        <div class="result-section">
            <div class="result-section-head">
                <div class="result-section-heading">
                    <span class="result-section-num">1</span>
                    <div>
                        <h2 class="result-section-title" id="shap-title">Mengapa model memprediksi nilai ini?</h2>
                        <p class="result-section-sub">
                            <?php if ($selectedPrediction): ?>
                                Prediksi <?= h(format_glucose((float) $selectedPrediction['predicted_mgdl'], 1)) ?> mg/dL ·
                                dibuat <?= h(relative_time($selectedPrediction['created_at'] ?? null)) ?> ·
                                input <?= count($selectedPrediction['input_window'] ?? []) ?> <?= !empty($selectedPrediction['input_features']) ? 'langkah × ' . count($selectedPrediction['input_features']) . ' fitur' : 'pembacaan' ?>
                            <?php else: ?>
                                Belum ada prediksi tersimpan untuk pasien ini.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <?php if ($selectedPrediction): ?>
                    <?= risk_badge($selectedPrediction['risk_level'] ?? null) ?>
                <?php else: ?>
                    <span class="tag">SHAP lokal</span>
                <?php endif; ?>
            </div>

            <?php if ($predictionNotice): ?>
                <div class="notice notice--info" style="margin-bottom:14px;">
                    <?= icon('info', 16) ?>
                    <div><strong>Prediksi tidak dapat dibuka</strong><p><?= h($predictionNotice) ?></p></div>
                </div>
            <?php endif; ?>

            <?php if ($selectedPrediction): ?>
                <?= render_shap_block($selectedPrediction, 'admin') ?>

                <div class="kv-list" style="margin-top:16px;">
                    <div class="kv-item"><span class="kv-key">Waktu prediksi</span><span class="kv-val"><?= h($selectedPrediction['prediction_ts'] ? format_ts($selectedPrediction['prediction_ts']) : 'Relatif +30 menit') ?></span></div>
                    <div class="kv-item"><span class="kv-key">Dibuat</span><span class="kv-val"><?= h(format_iso_ts($selectedPrediction['created_at'] ?? null)) ?></span></div>
                    <div class="kv-item"><span class="kv-key">Model</span><span class="kv-val"><?= h($selectedPrediction['model_version'] ?? '—') ?></span></div>
                    <div class="kv-item"><span class="kv-key">Pelaku</span><span class="kv-val"><?= h($selectedPrediction['actor'] ?? '—') ?> (<?= h($selectedPrediction['actor_role'] ?? '—') ?>)</span></div>
                </div>
            <?php else: ?>
                <?php ui_empty(
                    'Penjelasan belum tersedia',
                    'Jalankan prediksi dari 48 langkah data terakhir. Sistem akan menyimpan nilai prediksi beserta atribusi SHAP lokal.',
                    '<form method="post" action="/admin/patient.php?id=' . rawurlencode($pid) . '" data-loading-form>' . csrf_field() . '<input type="hidden" name="action" value="explain"><button type="submit" class="btn btn-primary btn-sm">' . icon('pulse', 15) . ' Hitung prediksi + SHAP</button></form>',
                    'pulse'
                ); ?>
            <?php endif; ?>
        </div>
    </section>

    <div class="stack">
        <section class="panel" aria-labelledby="context-title">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title" id="context-title">Konteks pasien</h2>
                    <p class="panel-sub">Data yang tersedia pada record testing.</p>
                </div>
            </div>
            <div class="panel-body">
                <div class="kv-list" style="grid-template-columns:minmax(0,1fr);">
                    <div class="kv-item"><span class="kv-key">ID dataset</span><span class="kv-val">Pasien <?= h($pid) ?></span></div>
                    <div class="kv-item"><span class="kv-key">Jenis insulin</span><span class="kv-val"><?= h($insulin ?? 'tidak tercatat') ?></span></div>
                    <div class="kv-item"><span class="kv-key">Jumlah observasi</span><span class="kv-val"><?= (int) ($stats['count'] ?? count($values)) ?> pembacaan (<?= h($rangeLabel) ?>)</span></div>
                    <div class="kv-item"><span class="kv-key">Pembacaan terakhir</span><span class="kv-val"><?= h(format_ts($latestTs, true)) ?></span></div>
                    <div class="kv-item"><span class="kv-key">Prediksi tersimpan</span><span class="kv-val"><?= count($predictionRecords) ?> record</span></div>
                </div>

                <hr class="divider" style="margin:16px 0;">

                <div class="section-title" style="margin-bottom:8px;">Rentang referensi</div>
                <div class="inline-list">
                    <?= status_badge('danger', 'Kritis < 54', true) ?>
                    <?= status_badge('warning', 'Hipo 54–69', true) ?>
                    <?= status_badge('normal', 'Target 70–180', true) ?>
                    <?= status_badge('warning', 'Hiper 181–250', true) ?>
                    <?= status_badge('danger', 'Kritis > 250', true) ?>
                </div>
                <p class="field-hint" style="margin-top:8px;">Ambang mengikuti konfigurasi API; bukan target terapi individual.</p>
            </div>
        </section>

        <section class="panel" aria-labelledby="quality-title">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title" id="quality-title">Kualitas data &amp; batasan</h2>
                    <p class="panel-sub">Untuk input prediksi dan interpretasi.</p>
                </div>
            </div>
            <div class="panel-body">
                <?php if ($quality): ?>
                <div class="rec-list">
                    <?php foreach ($quality as $note): ?>
                    <div class="rec rec--<?= h($note['tone']) ?>">
                        <span class="rec-icon"><?= icon('alert', 14) ?></span>
                        <div><div class="rec-title"><?= h($note['title']) ?></div><div class="rec-body"><?= h($note['detail']) ?></div></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <p class="field-hint">Tidak ada peringatan kualitas data pada jendela input ini.</p>
                <?php endif; ?>
                <p class="shap-note">Prediksi memakai glukosa, karbohidrat, insulin, detak jantung, dan langkah dari data testing. Makanan yang tidak tercatat, stres, dan kondisi akut belum menjadi masukan. Nilai aktual tetap acuan utama.</p>
            </div>
        </section>
    </div>
</div>

<section class="panel" style="margin-top:18px;" aria-labelledby="history-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="history-title">Riwayat prediksi</h2>
            <p class="panel-sub">Tersimpan pada prototipe demo (maksimal 300 record global).</p>
        </div>
        <span class="count-badge"><?= count($predictionRecords) ?></span>
    </div>
    <?php if (!$predictionRecords): ?>
        <div class="panel-body">
            <?php ui_empty('Belum ada riwayat', 'Setiap prediksi yang dijalankan akan tercatat di sini beserta atribusi model.', '', 'clock'); ?>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table table--stack">
            <thead>
                <tr>
                    <th scope="col">Waktu dibuat</th>
                    <th scope="col">Prediksi</th>
                    <th scope="col">Status</th>
                    <th scope="col">Jendela input</th>
                    <th scope="col">Kontribusi utama</th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($predictionRecords as $pr):
                $rm = risk_meta($pr['risk_level'] ?? null);
                $rowCurrent = ($pr['model_version'] ?? '') === ($apiStatus['model_version'] ?? null);
            ?>
                <tr>
                    <td data-label="Dibuat">
                        <strong><?= h(relative_time($pr['created_at'] ?? null)) ?></strong>
                        <span class="cell-sub"><?= h(format_iso_ts($pr['created_at'] ?? null)) ?></span>
                    </td>
                    <td data-label="Prediksi"><span class="cell-num"><?= h(format_glucose((float) ($pr['predicted_mgdl'] ?? 0), 1)) ?> <span style="font-weight:450;color:var(--text-3);font-size:11px;">mg/dL</span></span>
                        <span class="cell-sub"><?= h($pr['prediction_ts'] ? format_ts($pr['prediction_ts']) : '+30 menit') ?></span>
                    </td>
                    <td data-label="Status"><?= status_badge($rm['class'], $rm['label'], true) ?></td>
                    <td data-label="Jendela"><?= count($pr['input_window'] ?? []) ?> titik<?= !empty($pr['input_features']) ? ' × ' . count($pr['input_features']) . ' fitur' : '' ?>
                        <span class="cell-sub"><?= h($pr['last_ts'] ? format_ts($pr['last_ts']) : 'data lama') ?></span>
                    </td>
                    <td data-label="Kontribusi"><?= h(shap_brief($pr)) ?></td>
                    <td class="cell-actions" data-label="">
                        <a class="btn btn-ghost btn-sm" href="/admin/patient.php?id=<?= rawurlencode($pid) ?>&amp;prediction=<?= rawurlencode($pr['id']) ?>#shap">Lihat SHAP <?= icon('arrow', 13) ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<?php endif; ?>

<div class="loading-overlay" data-loading-overlay role="status" aria-live="polite">
    <div class="loading-card">
        <div class="spinner" aria-hidden="true"></div>
        <strong>Menghitung prediksi &amp; SHAP…</strong>
        <p>Memakai 48 langkah × 6 fitur dari 4 jam terakhir. Proses 5–15 detik.</p>
    </div>
</div>

<?php ui_end(); ?>
