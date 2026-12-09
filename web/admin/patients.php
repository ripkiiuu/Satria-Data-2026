<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
require_admin();

$apiStatus = api_status();
$overview  = api_get('/overview?limit=288', 20);
$patients  = $overview['patients'] ?? [];
$loadError = isset($overview['error']) ? (string) $overview['error'] : null;

$rows = [];
foreach ($patients as $p) {
    if (isset($p['error']) || empty($p['latest'])) {
        continue;
    }
    $p['last']   = (float) $p['latest']['value'];
    $p['status'] = glucose_status($p['last']);
    $p['prediction'] = latest_prediction_for((string) $p['id']);
    $rows[] = $p;
}

$total = count($rows);
$review = count(array_filter($rows, static fn ($r) => $r['status']['class'] !== 'normal'));

ui_start('Pasien', 'patients', 'patients-page', $apiStatus);
ui_api_alert($apiStatus);
ui_page_header(
    'Pasien',
    'Semua pasien demo beserta pembacaan terakhir, waktu dalam target, dan prediksi yang tersimpan.',
    '<a class="btn btn-secondary" href="/admin/dashboard.php">' . icon('grid', 15) . ' Ringkasan</a>'
    . '<a class="btn btn-primary" href="/predict.php">' . icon('pulse', 15) . ' Prediksi baru</a>'
);
?>

<?php if ($loadError): ?>
    <?php ui_empty('Data pasien belum dapat dimuat', $loadError, '<a class="btn btn-secondary btn-sm" href="/admin/patients.php">Muat ulang</a>', 'alert'); ?>
<?php else: ?>

<section class="metrics" aria-label="Ringkasan daftar pasien">
    <div class="metric">
        <span class="metric-label">Total pasien</span>
        <div class="metric-value"><?= $total ?></div>
        <span class="metric-foot">Record data testing</span>
    </div>
    <div class="metric">
        <span class="metric-label">Perlu ditinjau</span>
        <div class="metric-value <?= $review ? 'metric-value--warning' : '' ?>"><?= $review ?><small>/ <?= $total ?></small></div>
        <span class="metric-foot">Status waspada atau kritis</span>
    </div>
    <div class="metric">
        <span class="metric-label">Pasien dengan prediksi</span>
        <div class="metric-value"><?= count(array_filter($rows, static fn ($r) => !empty($r['prediction']))) ?><small>/ <?= $total ?></small></div>
        <span class="metric-foot">Prediksi tersimpan</span>
    </div>
    <div class="metric">
        <span class="metric-label">Sumber data</span>
        <div class="metric-value" style="font-size:18px;letter-spacing:-.01em;">OhioT1DM</div>
        <span class="metric-foot"><?= $total ?> pasien · interval 5 menit</span>
    </div>
</section>

<section class="panel" style="margin-top:18px;" aria-labelledby="patients-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="patients-title">Daftar pasien</h2>
            <p class="panel-sub">Gunakan tombol Detail untuk melihat statistik, prediksi, dan atribusi model.</p>
        </div>
        <span class="count-badge"><?= $total ?></span>
    </div>
    <div class="panel-body" style="padding-bottom:12px;">
        <div class="toolbar">
            <div class="search-field">
                <?= icon('search', 15) ?>
                <label class="sr-only" for="patientSearch">Cari pasien</label>
                <input class="input" id="patientSearch" type="search" placeholder="Cari ID pasien atau status…" autocomplete="off" spellcheck="false" data-filter-search>
            </div>
            <label class="sr-only" for="statusFilter">Filter status</label>
            <select class="select select--sm" id="statusFilter" data-filter-status>
                <option value="">Semua status</option>
                <option value="normal">Normal</option>
                <option value="warning">Waspada</option>
                <option value="danger">Kritis</option>
            </select>
            <span class="filter-count" data-filter-count></span>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table table--stack" data-filter-table>
            <thead>
                <tr>
                    <th scope="col">Pasien</th>
                    <th scope="col">Pembacaan terakhir</th>
                    <th scope="col">Status</th>
                    <th scope="col">Rata-rata 24 jam</th>
                    <th scope="col">Waktu dalam target</th>
                    <th scope="col">Prediksi tersimpan</th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r):
                $stats = $r['stats'] ?? [];
                $pred  = $r['prediction'];
                $predMeta = $pred ? risk_meta($pred['risk_level'] ?? null) : null;
                $count = (int) ($stats['count'] ?? 0);
            ?>
            <tr data-status="<?= h($r['status']['class']) ?>"
                data-search="<?= h($r['id'] . ' ' . $r['status']['label'] . ' ' . ($r['insulin_type'] ?? '') . ' ' . ($pred['risk_label'] ?? '')) ?>">
                <td data-label="Pasien">
                    <span class="patient-cell">
                        <span class="patient-avatar" aria-hidden="true"><?= h(substr($r['id'], -2)) ?></span>
                        <span>
                            <span class="patient-cell-name">Pasien <?= h($r['id']) ?></span>
                            <span class="cell-sub"><?= h($r['insulin_type'] ?? '—') ?> · <?= $count < 288 ? 'data parsial (' . $count . ' titik)' : '24 jam' ?></span>
                        </span>
                    </span>
                </td>
                <td data-label="Pembacaan">
                    <span class="cell-num"><?= h(format_glucose($r['last'])) ?> <span style="font-weight:450;color:var(--text-3);font-size:11px;">mg/dL</span></span>
                    <span class="cell-sub"><?= h(format_ts($r['latest']['ts'])) ?></span>
                </td>
                <td data-label="Status"><?= status_badge($r['status']['class'], $r['status']['label'], true) ?></td>
                <td data-label="Rata-rata">
                    <span class="cell-num"><?= h(format_glucose((float) ($stats['mean'] ?? 0))) ?> <span style="font-weight:450;color:var(--text-3);font-size:11px;">mg/dL</span></span>
                    <span class="cell-sub">Min <?= h(format_glucose((float) ($stats['min'] ?? 0))) ?> · Maks <?= h(format_glucose((float) ($stats['max'] ?? 0))) ?></span>
                </td>
                <td data-label="Dalam target">
                    <div style="display:flex;align-items:center;gap:8px;justify-content:flex-end;">
                        <span class="dist-bar" style="width:64px;height:6px;">
                            <span class="dist-seg dist-seg--normal" style="width:<?= (float) ($stats['normal_pct'] ?? 0) ?>%"></span>
                            <span class="dist-seg dist-seg--neutral" style="width:<?= max(0, 100 - (float) ($stats['normal_pct'] ?? 0)) ?>%"></span>
                        </span>
                        <span class="cell-num" style="font-size:12.5px;"><?= h(number_format((float) ($stats['normal_pct'] ?? 0), 1, ',', '.')) ?>%</span>
                    </div>
                    <span class="cell-sub">Hipo <?= h(number_format((float) ($stats['hypo_pct'] ?? 0), 1, ',', '.')) ?>% · Hiper <?= h(number_format((float) ($stats['hyper_pct'] ?? 0), 1, ',', '.')) ?>%</span>
                </td>
                <td data-label="Prediksi">
                    <?php if ($pred): ?>
                        <span class="cell-num"><?= h(format_glucose((float) $pred['predicted_mgdl'], 1)) ?> <span style="font-weight:450;color:var(--text-3);font-size:11px;">mg/dL</span></span>
                        <span class="cell-sub"><?= h($predMeta['label'] ?? '') ?> · <?= h(relative_time($pred['created_at'] ?? null)) ?> · 6 fitur</span>
                    <?php else: ?>
                        <span style="color:var(--text-3);">Belum ada</span>
                        <span class="cell-sub">Jalankan dari halaman detail</span>
                    <?php endif; ?>
                </td>
                <td class="cell-actions" data-label="">
                    <a class="btn btn-ghost btn-sm" href="<?= h(patient_detail_url((string) $r['id'])) ?>">Detail <?= icon('arrow', 14) ?></a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="panel-foot">
        <span data-filter-empty hidden>Tidak ada pasien yang cocok dengan filter.</span>
        <span>Status dihitung dari pembacaan terakhir pada dataset.</span>
    </div>
</section>

<?php endif; ?>

<?php ui_end(); ?>
