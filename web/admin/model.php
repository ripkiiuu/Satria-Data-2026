<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
require_admin();

$root      = dirname(__DIR__, 2);
$apiStatus = api_status();
$info      = api_get('/model/info', 15);
$loadError = isset($info['error']) ? (string) $info['error'] : null;

/* ── Global SHAP (cache dari API) ──────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'compute_global') {
    verify_csrf();
    set_time_limit(180);
    $resp = api_get('/explain/global?force=1', 180);
    if (isset($resp['error'])) {
        flash('model_error', 'Perhitungan global SHAP gagal: ' . (string) $resp['error']);
    } else {
        flash('model_ok', 'Importance global SHAP berhasil dihitung dari ' . (int) ($resp['sample_size'] ?? 0) . ' jendela data testing.');
    }
    redirect('/admin/model.php');
}

$errorMsg = flash('model_error');
$okMsg    = flash('model_ok');

$global = null;
$globalPath = $root . '/results/global_shap.json';
if (is_file($globalPath)) {
    $decoded = json_decode((string) file_get_contents($globalPath), true);
    $expectedGlobalFeatures = (int) ($info['lookback_steps'] ?? 48) * 6;
    if (is_array($decoded)
        && (int) ($decoded['sample_size'] ?? 0) > 0
        && count($decoded['features'] ?? []) === $expectedGlobalFeatures
        && ($decoded['model_version'] ?? '') === ($info['model_version'] ?? '')) {
        $global = $decoded;
    }
}
$globalStale = is_file($globalPath) && $global === null;

/* ── Perbandingan dengan metode konvensional ───────────────────────────── */
$comparison = null;
$comparisonPath = $root . '/results/evaluasi_pembanding.json';
if (is_file($comparisonPath)) {
    $decoded = json_decode((string) file_get_contents($comparisonPath), true);
    if (is_array($decoded) && !empty($decoded['overall'])) {
        $comparison = $decoded;
    }
}
$cmpMaxRmse = 0.0;
if ($comparison) {
    foreach ($comparison['overall'] as $m) {
        $cmpMaxRmse = max($cmpMaxRmse, (float) ($m['RMSE'] ?? 0));
    }
}
$fmtPct = static fn ($v): string => $v === null ? '—' : number_format((float) $v, 1, ',', '.') . '%';

$featureNames = [
    'glucose' => 'Glukosa',
    'carbs' => 'Karbohidrat',
    'bolus_dose' => 'Bolus insulin',
    'basal_rate' => 'Basal insulin',
    'heart_rate' => 'Detak jantung',
    'steps' => 'Aktivitas langkah',
];

$globalMax = 0.0;
$globalFeatures = [];
$globalTop = [];
if ($global && !empty($global['features'])) {
    $globalFeatures = $global['features'];

    // Ringkasan global dijumlahkan per jenis fitur (48 lag), supaya yang
    // dibaca adalah "glukosa/karbohidrat/..." bukan satu lag tertentu.
    $globalByFeature = [];
    foreach ($globalFeatures as $f) {
        $key = (string) ($f['feature'] ?? '');
        if ($key === '') {
            continue;
        }
        $globalByFeature[$key] ??= [
            'feature' => $key,
            'label' => $featureNames[$key] ?? $key,
            'mean_abs_shap_mgdl' => 0.0,
            'lags' => 0,
        ];
        $globalByFeature[$key]['mean_abs_shap_mgdl'] += (float) ($f['mean_abs_shap_mgdl'] ?? 0);
        $globalByFeature[$key]['lags']++;
    }
    foreach ($globalByFeature as &$f) {
        $f['mean_abs_shap_mgdl'] /= max(1, (int) $f['lags']);
    }
    unset($f);
    uasort($globalByFeature, static fn ($a, $b) => $b['mean_abs_shap_mgdl'] <=> $a['mean_abs_shap_mgdl']);
    $globalTop = array_values($globalByFeature);
    foreach ($globalTop as $f) {
        $globalMax = max($globalMax, (float) $f['mean_abs_shap_mgdl']);
    }

    usort($globalFeatures, static fn ($a, $b) => (float) ($b['mean_abs_shap_mgdl'] ?? 0) <=> (float) ($a['mean_abs_shap_mgdl'] ?? 0));
}

$actions = '<button type="submit" form="globalShapForm" class="btn btn-secondary">' . icon('chart', 15) . ' Hitung ulang global SHAP</button>'
    . '<a class="btn btn-primary" href="/predict.php">' . icon('pulse', 15) . ' Prediksi baru</a>';

ui_start('Model & data', 'model', 'model-page', $apiStatus);
ui_api_alert($apiStatus);
ui_page_header(
    'Model & data',
    'Spesifikasi model yang benar-benar dipakai dan importance global SHAP.',
    $actions
);
?>

<?php if ($errorMsg): ?>
<div class="notice notice--danger" role="alert" style="margin-bottom:16px;"><?= icon('alert', 16) ?><div><strong>Gagal</strong><p><?= h($errorMsg) ?></p></div></div>
<?php endif; ?>
<?php if ($okMsg): ?>
<div class="notice notice--info" role="status" style="margin-bottom:16px;"><?= icon('check', 16) ?><div><strong>Berhasil</strong><p><?= h($okMsg) ?></p></div></div>
<?php endif; ?>

<?php if ($loadError): ?>
    <?php ui_empty('Informasi model tidak dapat dimuat', $loadError, '<a class="btn btn-secondary btn-sm" href="/admin/model.php">Muat ulang</a>', 'alert'); ?>
<?php else: ?>

<section class="metrics" aria-label="Spesifikasi model">
    <div class="metric">
        <span class="metric-label">Arsitektur</span>
        <div class="metric-value" style="font-size:19px;letter-spacing:-.02em;">LSTM</div>
        <span class="metric-foot">6 fitur · single-step</span>
    </div>
    <div class="metric">
        <span class="metric-label">Jendela input</span>
        <div class="metric-value">48<small>langkah</small></div>
        <span class="metric-foot">4 jam · interval 5 menit</span>
    </div>
    <div class="metric">
        <span class="metric-label">Horizon prediksi</span>
        <div class="metric-value">30<small>menit</small></div>
        <span class="metric-foot">Satu nilai keluaran</span>
    </div>
    <div class="metric">
        <span class="metric-label">Fitur</span>
        <div class="metric-value">6<small>fitur</small></div>
        <span class="metric-foot">Glukosa, karbo, insulin, jantung, langkah</span>
    </div>
</section>

<div class="grid grid--sidebar" style="margin-top:18px;">
    <section class="panel" aria-labelledby="spec-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="spec-title">Spesifikasi teknis</h2>
                <p class="panel-sub">Nilai diambil langsung dari server AI yang sedang berjalan.</p>
            </div>
            <span class="tag tag--teal"><?= !empty($info['model_loaded']) ? 'Model dimuat' : 'Model belum dimuat' ?></span>
        </div>
        <div class="panel-body">
            <div class="kv-list">
                <div class="kv-item"><span class="kv-key">Versi model</span><span class="kv-val"><?= h((string) ($info['model_version'] ?? '—')) ?></span></div>
                <div class="kv-item"><span class="kv-key">File model</span><span class="kv-val"><?= h((string) ($info['meta']['file'] ?? '—')) ?></span></div>
                <div class="kv-item"><span class="kv-key">Input shape</span><span class="kv-val">(<?= h(implode(', ', $info['meta']['input_shape'] ?? [])) ?>)</span></div>
                <div class="kv-item"><span class="kv-key">Output shape</span><span class="kv-val">(<?= h(implode(', ', $info['meta']['output_shape'] ?? [])) ?>)</span></div>
                <div class="kv-item"><span class="kv-key">TensorFlow</span><span class="kv-val"><?= h((string) ($info['meta']['tensorflow'] ?? '—')) ?></span></div>
                <div class="kv-item"><span class="kv-key">Ukuran file</span><span class="kv-val"><?= h(number_format(((float) ($info['meta']['size_bytes'] ?? 0)) / 1024, 0, ',', '.')) ?> KB</span></div>
                <div class="kv-item"><span class="kv-key">Rentang glukosa pada scaler</span><span class="kv-val"><?= h(format_glucose((float) ($info['scaler_range']['min'] ?? 0))) ?>–<?= h(format_glucose((float) ($info['scaler_range']['max'] ?? 0))) ?> mg/dL</span></div>
                <div class="kv-item"><span class="kv-key">Metode SHAP</span><span class="kv-val"><?= h((string) ($info['shap']['method'] ?? 'Kernel SHAP')) ?></span></div>
            </div>

            <hr class="divider" style="margin:16px 0;">

            <div class="section-title" style="margin-bottom:8px;">Alur prediksi</div>
            <ol class="info-lede" style="padding-left:18px;list-style:decimal;">
                <li>Ambil 48 langkah × 6 fitur dari 4 jam terakhir (interval 5 menit).</li>
                <li>Normalisasi dengan scaler yang sama seperti saat pelatihan.</li>
                <li>Model LSTM menghasilkan satu nilai glukosa ternormalisasi.</li>
                <li>Inverse-transform ke mg/dL, lalu klasifikasi menurut ambang sistem.</li>
                <li>Kernel SHAP menghitung kontribusi 48 langkah × 6 fitur terhadap keluaran.</li>
            </ol>
            <p class="shap-note">Fitur non-glukosa berasal dari data OhioT1DM: karbohidrat, bolus, basal, detak jantung, dan langkah. Data yang tidak tercatat tidak dapat dipakai model.</p>
        </div>
    </section>

    <div class="stack">
        <section class="panel" aria-labelledby="threshold-title">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title" id="threshold-title">Ambang klasifikasi</h2>
                    <p class="panel-sub">Dipakai konsisten oleh API dan tampilan.</p>
                </div>
            </div>
            <div class="panel-body">
                <div class="inline-list">
                    <?= status_badge('danger', '< 54 mg/dL', true) ?>
                    <?= status_badge('warning', '54–69 mg/dL', true) ?>
                    <?= status_badge('normal', '70–180 mg/dL', true) ?>
                    <?= status_badge('warning', '181–250 mg/dL', true) ?>
                    <?= status_badge('danger', '> 250 mg/dL', true) ?>
                </div>
                <p class="field-hint" style="margin-top:10px;">Ambang adalah konfigurasi sistem untuk pelabelan, bukan target terapi individual.</p>
            </div>
        </section>

        <section class="panel" aria-labelledby="data-title">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title" id="data-title">Data</h2>
                    <p class="panel-sub">Sumber data yang dipakai aplikasi.</p>
                </div>
            </div>
            <div class="panel-body">
                <div class="kv-list" style="grid-template-columns:minmax(0,1fr);">
                    <div class="kv-item"><span class="kv-key">Dataset</span><span class="kv-val">OhioT1DM (6 pasien, data anonim)</span></div>
                    <div class="kv-item"><span class="kv-key">Interval</span><span class="kv-val">5 menit · CGM</span></div>
                </div>
            </div>
        </section>
    </div>
</div>

<section class="panel" style="margin-top:18px;" aria-labelledby="compare-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="compare-title">Perbandingan dengan metode konvensional</h2>
            <p class="panel-sub">Semua metode diuji pada jendela data testing yang sama (horizon 30 menit<?= $comparison ? ', n = ' . h(number_format((int) ($comparison['overall']['persistence']['n'] ?? 0), 0, ',', '.')) : '' ?>).</p>
        </div>
        <span class="tag tag--teal">Data testing</span>
    </div>
    <div class="panel-body">
        <?php if (!$comparison): ?>
            <?php ui_empty('Belum ada hasil perbandingan', 'Jalankan python evaluate_baselines.py untuk menghasilkan results/evaluasi_pembanding.json.', '', 'chart'); ?>
        <?php else: ?>
            <div class="shap-list" aria-label="RMSE per metode, lebih kecil lebih baik">
                <?php foreach ($comparison['overall'] as $key => $m):
                    $rmse = (float) ($m['RMSE'] ?? 0);
                    $isGlucast = ($comparison['methods'][$key]['jenis'] ?? '') === 'glucast';
                    $width = $cmpMaxRmse > 0 ? max(2, $rmse / $cmpMaxRmse * 100) : 0;
                ?>
                <div class="shap-row" style="grid-template-columns:minmax(150px,210px) 1fr 92px;">
                    <div class="shap-feature"><?= $isGlucast ? '<strong>' : '' ?><?= h((string) ($comparison['methods'][$key]['nama'] ?? $key)) ?><?= $isGlucast ? '</strong>' : '' ?></div>
                    <div class="shap-track">
                        <span class="shap-fill" style="left:0;width:<?= h(number_format($width, 2, '.', '')) ?>%;background:<?= $isGlucast ? 'var(--teal)' : 'var(--text-3, #9aa4ad)' ?>;"></span>
                    </div>
                    <div class="shap-contrib"><?= h(number_format($rmse, 2, ',', '.')) ?><span>RMSE</span></div>
                </div>
                <?php endforeach; ?>
            </div>
            <p class="shap-legend" style="margin-top:8px;"><span>RMSE (mg/dL) — semakin pendek batang, semakin akurat.</span></p>

            <div class="table-wrap" style="margin-top:16px;">
                <table class="table table--compact">
                    <thead>
                        <tr>
                            <th scope="col">Metode</th>
                            <th scope="col">RMSE</th>
                            <th scope="col">MAE</th>
                            <th scope="col">MAPE</th>
                            <th scope="col">vs persistence</th>
                            <th scope="col">Clarke A+B</th>
                            <th scope="col">Deteksi dini hipo</th>
                            <th scope="col">Presisi alarm</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($comparison['overall'] as $key => $m):
                        $meta = $comparison['methods'][$key] ?? [];
                        $hypo = $m['hipo_dini'] ?? null;
                        $gain = (float) ($m['peningkatan_vs_persistence_pct'] ?? 0);
                    ?>
                        <tr>
                            <td>
                                <?= ($meta['jenis'] ?? '') === 'glucast' ? '<strong>' . h((string) $meta['nama']) . '</strong>' : h((string) ($meta['nama'] ?? $key)) ?>
                                <br><small class="field-hint"><?= h((string) ($meta['deskripsi'] ?? '')) ?></small>
                            </td>
                            <td class="cell-num"><?= h(number_format((float) $m['RMSE'], 2, ',', '.')) ?></td>
                            <td class="cell-num"><?= h(number_format((float) $m['MAE'], 2, ',', '.')) ?></td>
                            <td class="cell-num"><?= h(number_format((float) $m['MAPE'], 2, ',', '.')) ?>%</td>
                            <td class="cell-num"><?= $key === 'persistence' ? 'acuan' : h(($gain > 0 ? '+' : '') . number_format($gain, 1, ',', '.') . '%') ?></td>
                            <td class="cell-num"><?= h($fmtPct($m['clarke']['A+B'] ?? null)) ?></td>
                            <td class="cell-num"><?= $hypo ? h($fmtPct($hypo['sensitivitas'])) . ' <small>(' . (int) $hypo['terdeteksi'] . '/' . (int) $hypo['kejadian'] . ')</small>' : '—' ?></td>
                            <td class="cell-num"><?= $hypo ? h($fmtPct($hypo['presisi'])) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="rec-list" style="margin-top:14px;">
                <div class="rec">
                    <span class="rec-icon"><?= icon('info', 15) ?></span>
                    <div><div class="rec-title">Cara membaca</div>
                        <div class="rec-body"><strong>vs persistence</strong> = seberapa jauh RMSE lebih kecil dibanding menganggap gula darah tetap.
                            <strong>Clarke A+B</strong> = persentase prediksi yang aman secara klinis (Clarke Error Grid).
                            <strong>Deteksi dini hipo</strong> = dari kejadian gula darah yang sekarang normal tetapi turun di bawah 70 mg/dL dalam 30 menit, berapa yang terdeteksi lebih dulu.
                            <strong>Presisi alarm</strong> = dari semua peringatan yang muncul, berapa yang benar.</div></div>
                </div>
                <?php if (empty($comparison['overall']['lstm']['clarke'])): ?>
                <div class="rec rec--warning">
                    <span class="rec-icon"><?= icon('alert', 15) ?></span>
                    <div><div class="rec-title">Metrik klinis LSTM belum dihitung</div>
                        <div class="rec-body">RMSE/MAE LSTM diambil dari evaluasi tersimpan. Jalankan <code>python evaluate_baselines.py</code> di lingkungan yang memiliki TensorFlow untuk melengkapi Clarke dan deteksi dini.</div></div>
                </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($comparison): ?>
    <div class="panel-foot">
        <span>Sumber: <code>results/evaluasi_pembanding.json</code> · dihitung <?= h(format_iso_ts($comparison['generated_at'] ?? null)) ?></span>
    </div>
    <?php endif; ?>
</section>

<section class="panel" style="margin-top:18px;" aria-labelledby="global-shap-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="global-shap-title">Importance global SHAP</h2>
            <p class="panel-sub">Pertanyaan berbeda dari penjelasan lokal: fitur mana yang secara umum paling memengaruhi model pada sampel data?</p>
        </div>
        <?php if ($global): ?>
            <span class="tag tag--teal"><?= (int) ($global['sample_size'] ?? 0) ?> jendela</span>
        <?php endif; ?>
    </div>
    <div class="panel-body">
        <div class="notice notice--info" style="margin-bottom:16px;">
            <?= icon('info', 16) ?>
            <div>
                <strong>Global ≠ lokal</strong>
                <p>Grafik ini merangkum rata-rata |SHAP| pada sampel jendela data testing. Penjelasan untuk satu pasien ada di halaman prediksi atau detail pasien.</p>
            </div>
        </div>

        <?php if (!$global): ?>
            <?php ui_empty(
                'Belum dihitung',
                'Importance global dihitung dari sampel jendela data testing dengan Kernel SHAP. Proses membutuhkan sekitar 15–40 detik dan hasilnya disimpan sebagai cache.',
                '',
                'chart'
            ); ?>
        <?php else: ?>
            <?php if ($globalStale): ?>
                <div class="notice notice--warning" style="margin-bottom:14px;">
                    <?= icon('alert', 16) ?>
                    <div><strong>Cache dari versi model berbeda</strong><p>Hitung ulang agar importance sesuai model yang sedang dipakai.</p></div>
                </div>
            <?php endif; ?>
            <div class="shap-list">
                <?php foreach ($globalTop as $f):
                    $val = (float) ($f['mean_abs_shap_mgdl'] ?? 0);
                    $width = $globalMax > 0 ? max(1.5, $val / $globalMax * 100) : 0;
                ?>
                <div class="shap-row" style="grid-template-columns:minmax(118px,168px) 1fr 82px;">
                    <div class="shap-feature"><?= h((string) ($f['label'] ?? '')) ?></div>
                    <div class="shap-track">
                        <span class="shap-fill shap-fill--neg" style="left:0;width:<?= h(number_format($width, 2, '.', '')) ?>%;background:var(--teal);"></span>
                    </div>
                    <div class="shap-contrib shap-contrib--neg"><?= h(number_format($val, 1, ',', '.')) ?><span>mg/dL</span></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($globalFeatures) > count($globalTop)): ?>
            <details class="shap-details" style="margin-top:14px;">
                <summary>Lihat semua <?= count($globalFeatures) ?> kontribusi (48 langkah × 6 fitur)</summary>
                <div class="table-wrap" style="max-height:360px;overflow-y:auto;margin-top:10px;">
                    <table class="table table--compact">
                        <thead><tr><th scope="col">Fitur</th><th scope="col">Waktu</th><th scope="col">Rata-rata |SHAP|</th></tr></thead>
                        <tbody>
                        <?php foreach ($globalFeatures as $f): ?>
                            <tr>
                                <td><?= h($featureNames[(string) ($f['feature'] ?? '')] ?? (string) ($f['feature'] ?? '')) ?></td>
                                <td><?= h(preg_replace('/^.*?\s+(?=(?:terbaru|\d+ menit lalu)$)/u', '', (string) ($f['label'] ?? ''))) ?></td>
                                <td class="cell-num"><?= h(number_format((float) ($f['mean_abs_shap_mgdl'] ?? 0), 1, ',', '.')) ?> mg/dL</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
            <?php endif; ?>
            <p class="shap-legend" style="margin-top:12px;">
                <span>Menampilkan <?= count($globalTop) ?> jenis fitur; batang adalah rata-rata |SHAP| per lag dari 48 lag (<?= count($globalFeatures) ?> nilai input). Metode: <?= h((string) ($global['method'] ?? '')) ?> · nsamples <?= (int) ($global['nsamples'] ?? 0) ?> · dihitung <?= h(format_iso_ts($global['generated_at'] ?? null)) ?>.</span>
            </p>
            <p class="shap-note"><?= h((string) ($global['note'] ?? '')) ?></p>
        <?php endif; ?>
    </div>
    <div class="panel-foot">
        <span>Cache: <code>results/global_shap.json</code></span>
        <form method="post" action="/admin/model.php" id="globalShapForm" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="compute_global">
            <button type="submit" class="btn btn-secondary btn-sm"><?= icon('chart', 14) ?> <?= $global ? 'Hitung ulang' : 'Hitung sekarang' ?></button>
        </form>
    </div>
</section>

<section class="panel panel--muted" style="margin-top:18px;" aria-labelledby="limits-title">
    <div class="panel-body">
        <h2 class="section-title" id="limits-title" style="margin-bottom:10px;">Batasan yang perlu diketahui</h2>
        <div class="rec-list">
            <div class="rec rec--warning">
                <span class="rec-icon"><?= icon('alert', 15) ?></span>
                <div><div class="rec-title">Satu langkah, bukan lintasan</div>
                    <div class="rec-body">Model menghasilkan satu nilai pada 30 menit, bukan rangkaian prediksi panjang. Grafik hanya menambahkan satu titik prediksi.</div></div>
            </div>
            <div class="rec">
                <span class="rec-icon"><?= icon('info', 15) ?></span>
                <div><div class="rec-title">Enam fitur, bukan seluruh konteks klinis</div>
                    <div class="rec-body">Model memakai glukosa, karbohidrat, bolus, basal, detak jantung, dan langkah dari data OhioT1DM. Makanan yang tidak tercatat, stres, penyakit, dan keputusan klinis lain belum menjadi masukan.</div></div>
            </div>
            <div class="rec">
                <span class="rec-icon"><?= icon('shield', 15) ?></span>
                <div><div class="rec-title">SHAP menjelaskan model, bukan biologi</div>
                    <div class="rec-body">Atribusi menunjukkan pengaruh terhadap keluaran model pada baseline tertentu, bukan sebab-akibat klinis.</div></div>
            </div>
            <div class="rec">
                <span class="rec-icon"><?= icon('users', 15) ?></span>
                <div><div class="rec-title">Populasi kecil</div>
                    <div class="rec-body">Data yang tersedia berasal dari dataset OhioT1DM. Sistem bukan pengganti pengukuran atau penilaian klinis.</div></div>
            </div>
        </div>
    </div>
</section>

<?php endif; ?>

<div class="loading-overlay" data-loading-overlay role="status" aria-live="polite">
    <div class="loading-card">
        <div class="spinner" aria-hidden="true"></div>
        <strong>Menghitung global SHAP…</strong>
        <p>Kernel SHAP menghitung importance dari sampel jendela data. Proses sekitar 15–40 detik.</p>
    </div>
</div>

<?php ui_end(); ?>
