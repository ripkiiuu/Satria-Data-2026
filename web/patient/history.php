<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
require_patient();

$user      = current_user();
$pid       = (string) $user['patient_id'];
$apiStatus = api_status();
$records   = prediction_records_for($pid, 50);
$latest    = $records[0] ?? null;
$latestMeta = $latest ? risk_meta($latest['risk_level'] ?? null) : null;

$normalCount = 0;
$reviewCount = 0;
foreach ($records as $r) {
    if (($r['risk_class'] ?? '') === 'normal') {
        $normalCount++;
    } else {
        $reviewCount++;
    }
}

ui_start('Riwayat prediksi', 'history', 'patient-history-page', $apiStatus);
ui_api_alert($apiStatus);
ui_page_header(
    'Riwayat prediksi',
    'Semua prediksi yang tersimpan untuk akun Pasien ' . $pid . ' pada prototipe demo ini.',
    '<a class="btn btn-primary" href="/predict.php">' . icon('pulse', 15) . ' Prediksi baru</a>'
);
?>

<section class="metrics" aria-label="Ringkasan riwayat">
    <div class="metric">
        <span class="metric-label">Total prediksi</span>
        <div class="metric-value"><?= count($records) ?></div>
        <span class="metric-foot">Maksimal 50 terbaru ditampilkan</span>
    </div>
    <div class="metric">
        <span class="metric-label">Prediksi terakhir</span>
        <?php if ($latest): ?>
        <div class="metric-value metric-value--<?= h($latestMeta['class'] ?? 'neutral') ?>">
            <?= h(format_glucose((float) $latest['predicted_mgdl'], 1)) ?><small>mg/dL</small>
        </div>
        <span class="metric-foot"><?= h(relative_time($latest['created_at'] ?? null)) ?></span>
        <?php else: ?>
        <div class="metric-value" style="font-size:17px;color:var(--text-3);padding-top:6px;">—</div>
        <span class="metric-foot">Belum ada prediksi</span>
        <?php endif; ?>
    </div>
    <div class="metric">
        <span class="metric-label">Dalam rentang target</span>
        <div class="metric-value metric-value--normal"><?= $normalCount ?></div>
        <span class="metric-foot">Dari <?= count($records) ?> prediksi tersimpan</span>
    </div>
    <div class="metric">
        <span class="metric-label">Di luar target</span>
        <div class="metric-value <?= $reviewCount ? 'metric-value--warning' : '' ?>"><?= $reviewCount ?></div>
        <span class="metric-foot">Hipoglikemia / hiperglikemia</span>
    </div>
</section>

<section class="panel" style="margin-top:18px;" aria-labelledby="history-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="history-title">Daftar prediksi</h2>
            <p class="panel-sub">Setiap baris menyimpan nilai prediksi, status, dan atribusi SHAP saat prediksi dibuat.</p>
        </div>
        <span class="count-badge"><?= count($records) ?></span>
    </div>

    <?php if (!$records): ?>
        <div class="panel-body">
            <?php ui_empty(
                'Belum ada prediksi tersimpan',
                'Jalankan prediksi dari 48 langkah data terakhir. Setelah itu, hasil dan penjelasan SHAP dapat dibuka kembali dari halaman ini.',
                '<a class="btn btn-primary btn-sm" href="/predict.php">' . icon('pulse', 14) . ' Buat prediksi pertama</a>',
                'clock'
            ); ?>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table table--stack">
            <thead>
                <tr>
                    <th scope="col">Dibuat</th>
                    <th scope="col">Prediksi</th>
                    <th scope="col">Status</th>
                    <th scope="col">Jendela input</th>
                    <th scope="col">Kontribusi utama</th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($records as $r):
                $rm = risk_meta($r['risk_level'] ?? null);
                $rowCurrent = ($r['model_version'] ?? '') === ($apiStatus['model_version'] ?? null);
            ?>
                <tr>
                    <td data-label="Dibuat">
                        <strong><?= h(relative_time($r['created_at'] ?? null)) ?></strong>
                        <span class="cell-sub"><?= h(format_iso_ts($r['created_at'] ?? null)) ?></span>
                    </td>
                    <td data-label="Prediksi">
                        <span class="cell-num"><?= h(format_glucose((float) ($r['predicted_mgdl'] ?? 0), 1)) ?> <span style="font-weight:450;color:var(--text-3);font-size:11px;">mg/dL</span></span>
                        <span class="cell-sub"><?= h($r['prediction_ts'] ? format_ts($r['prediction_ts']) : '+30 menit') ?></span>
                    </td>
                    <td data-label="Status"><?= status_badge($rm['class'], $rm['label'], true) ?></td>
                    <td data-label="Input">
                        <?= count($r['input_window'] ?? []) ?> titik<?= !empty($r['input_features']) ? ' × ' . count($r['input_features']) . ' fitur' : '' ?>
                        <span class="cell-sub">Data pasien · 6 fitur</span>
                    </td>
                    <td data-label="Kontribusi"><?= h(shap_brief($r)) ?></td>
                    <td class="cell-actions" data-label="">
                        <a class="btn btn-ghost btn-sm" href="/predict.php?prediction=<?= rawurlencode((string) $r['id']) ?>">Buka <?= icon('arrow', 13) ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="panel-foot">
        <span>Riwayat disimpan lokal pada prototipe demo, bukan rekam medis resmi.</span>
        <span>Prediksi bukan pengukuran.</span>
    </div>
    <?php endif; ?>
</section>

<?php ui_end(); ?>
