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
    $last   = (float) $p['latest']['value'];
    $status = glucose_status($last);
    $p['status'] = $status;
    $p['last']   = $last;
    $p['prediction'] = latest_prediction_for((string) $p['id']);
    $rows[$p['id']] = $p;
}

$total   = count($rows);
$normal  = 0;
$warning = 0;
$danger  = 0;
$sumLast = 0.0;
$sumTir  = 0.0;
$tirCount = 0;
$withPrediction = 0;

foreach ($rows as $r) {
    $sumLast += $r['last'];
    if ($r['status']['class'] === 'normal') {
        $normal++;
    } elseif ($r['status']['class'] === 'warning') {
        $warning++;
    } else {
        $danger++;
    }
    if (isset($r['stats']['normal_pct'])) {
        $sumTir += (float) $r['stats']['normal_pct'];
        $tirCount++;
    }
    if (!empty($r['prediction'])) {
        $withPrediction++;
    }
}

$avgLast = $total ? $sumLast / $total : 0.0;
$avgTir  = $tirCount ? $sumTir / $tirCount : 0.0;
$attention = $warning + $danger;

$severity = static fn (array $r): int => match ($r['status']['class']) {
    'danger'  => 3,
    'warning' => 2,
    default   => 1,
};

$priority = $rows;
uasort($priority, static function (array $a, array $b) use ($severity): int {
    $sa = $severity($a);
    $sb = $severity($b);
    if ($sa !== $sb) {
        return $sb <=> $sa;
    }
    return abs($b['last'] - 125) <=> abs($a['last'] - 125);
});

$triage = array_slice(array_values(array_filter(
    $priority,
    static fn (array $r): bool => $r['status']['class'] !== 'normal'
)), 0, 3);

$recentPredictions = prediction_records_for(null, 5);

$reasonFor = static fn (array $status): string => match ($status['key']) {
    'critical-low'  => 'Jauh di bawah target, di bawah 54 mg/dL.',
    'low'           => 'Di bawah target, pada 54–69 mg/dL.',
    'high'          => 'Di atas target, pada 181–250 mg/dL.',
    'critical-high' => 'Jauh di atas target, di atas 250 mg/dL.',
    default         => 'Dalam rentang target 70–180 mg/dL.',
};

$actions = '<a class="btn btn-secondary" href="/admin/model.php">' . icon('cpu', 15) . ' Model &amp; data</a>'
    . '<a class="btn btn-primary" href="/predict.php">' . icon('pulse', 15) . ' Prediksi baru</a>';

ui_start('Pantauan pasien', 'dashboard', 'dashboard-page', $apiStatus);
ui_api_alert($apiStatus);
ui_page_header(
    'Pantauan pasien',
    'Mulai dari pasien yang pembacaan terakhirnya di luar target. Status di halaman ini adalah penanda untuk ditinjau, bukan diagnosis.',
    $actions
);
?>

<?php if ($loadError): ?>
    <?php ui_empty('Data pasien belum dapat dimuat', $loadError, '<a class="btn btn-secondary btn-sm" href="/admin/dashboard.php">Muat ulang</a>', 'alert'); ?>
<?php else: ?>

<section class="metrics" aria-label="Ringkasan pasien">
    <div class="metric">
        <span class="metric-label">Pasien demo</span>
        <div class="metric-value"><?= $total ?></div>
        <span class="metric-foot">Record data testing OhioT1DM</span>
    </div>
    <div class="metric">
        <span class="metric-label">Dalam target</span>
        <div class="metric-value metric-value--normal"><?= $normal ?><small>/ <?= $total ?></small></div>
        <span class="metric-foot">Pembacaan terakhir 70–180 mg/dL</span>
    </div>
    <div class="metric">
        <span class="metric-label">Perlu ditinjau</span>
        <div class="metric-value <?= $attention ? 'metric-value--warning' : '' ?>"><?= $attention ?><small>/ <?= $total ?></small></div>
        <span class="metric-foot"><?= $danger ?> kritis · <?= $warning ?> waspada</span>
    </div>
    <div class="metric">
        <span class="metric-label">Sudah diperkirakan</span>
        <div class="metric-value"><?= $withPrediction ?><small>/ <?= $total ?></small></div>
        <span class="metric-foot">Punya hasil tersimpan</span>
    </div>
</section>

<section class="triage-board" aria-labelledby="triage-title">
    <div class="triage-board-head">
        <div>
            <p class="eyebrow">Prioritas hari ini</p>
            <h2 id="triage-title">
                <?= $attention > 0
                    ? $attention . ' pasien perlu ditinjau'
                    : 'Tidak ada pasien yang perlu ditinjau' ?>
            </h2>
            <p><?= $attention > 0
                ? 'Diurutkan dari status terberat dan jarak dari 125 mg/dL. Buka pasien untuk melihat tren dan penjelasan model.'
                : 'Semua pembacaan terakhir berada di rentang target 70–180 mg/dL.' ?></p>
        </div>
        <a class="btn btn-secondary btn-sm" href="/admin/patients.php">Semua pasien <?= icon('arrow', 14) ?></a>
    </div>

    <?php if (!$triage): ?>
        <div class="triage-calm">
            <?= icon('check', 20) ?>
            <div>
                <strong>Tidak ada yang mendesak dari data ini.</strong>
                <p>Tetap gunakan penilaian klinis dan konfirmasi dengan pengukuran aktual.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="triage-list">
            <?php foreach ($triage as $r):
                $pred = $r['prediction'];
                $predMeta = $pred ? risk_meta($pred['risk_level'] ?? null) : null;
            ?>
            <a class="triage-card triage-card--<?= h($r['status']['class']) ?>" href="<?= h(patient_detail_url((string) $r['id'])) ?>">
                <span class="triage-card-top">
                    <span class="triage-name">Pasien <?= h($r['id']) ?></span>
                    <?= status_badge($r['status']['class'], $r['status']['label'], true) ?>
                </span>
                <span class="triage-reading"><?= h(format_glucose($r['last'])) ?> <small>mg/dL</small></span>
                <span class="triage-reason"><?= h($reasonFor($r['status'])) ?></span>
                <span class="triage-meta">Terakhir <?= h(format_ts($r['latest']['ts'])) ?> · <?= h($r['insulin_type'] ?? 'insulin tidak tercatat') ?></span>
                <span class="triage-prediction">
                    <?php if ($pred): ?>
                        Perkiraan terakhir <strong><?= h(format_glucose((float) $pred['predicted_mgdl'], 1)) ?> mg/dL</strong>
                        · <?= h($predMeta['label'] ?? '') ?> · <?= h(relative_time($pred['created_at'] ?? null)) ?>
                    <?php else: ?>
                        Belum ada perkiraan untuk pasien ini.
                    <?php endif; ?>
                </span>
                <span class="triage-action">Tinjau pasien <?= icon('arrow', 14) ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        <?php if ($attention > count($triage)): ?>
            <p class="triage-more">Masih ada <?= $attention - count($triage) ?> pasien lain di luar target.
                <a href="/admin/patients.php">Lihat daftar lengkap</a>.
            </p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<div class="grid grid--sidebar">
    <section class="panel" aria-labelledby="recent-pred-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="recent-pred-title">Prediksi terbaru</h2>
                <p class="panel-sub">Hasil yang tersimpan pada prototipe demo.</p>
            </div>
            <span class="count-badge"><?= count($recentPredictions) ?></span>
        </div>
        <?php if (!$recentPredictions): ?>
            <div class="panel-body">
                <?php ui_empty('Belum ada prediksi tersimpan', 'Jalankan prediksi untuk pasien agar riwayat dan penjelasan model dapat ditinjau kembali.', '<a class="btn btn-secondary btn-sm" href="/predict.php">Buka prediksi</a>', 'pulse'); ?>
            </div>
        <?php else: ?>
            <div class="recent-list">
            <?php foreach ($recentPredictions as $p): $rm = risk_meta($p['risk_level'] ?? null); ?>
                <a class="recent-item" href="/predict.php?prediction=<?= rawurlencode((string) ($p['id'] ?? '')) ?>">
                    <span class="recent-main">
                        <span class="recent-name"><?= $p['patient_id'] ? 'Pasien ' . h($p['patient_id']) : 'Data pasien' ?></span>
                        <span class="recent-val"><?= h(format_glucose((float) ($p['predicted_mgdl'] ?? 0), 1)) ?> <small>mg/dL · 30 mnt</small></span>
                    </span>
                    <span class="recent-side">
                        <?= status_badge($rm['class'], $rm['label'], true) ?>
                        <span class="recent-time"><?= h(relative_time($p['created_at'] ?? null)) ?> <?= icon('arrow', 11) ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="panel-foot">
            <span>Klik prediksi untuk membuka penjelasannya.</span>
            <a class="link-arrow" href="/predict.php">Buat prediksi baru <?= icon('arrow', 14) ?></a>
        </div>
    </section>

    <section class="panel" aria-labelledby="distribution-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="distribution-title">Sebaran kondisi</h2>
                <p class="panel-sub">Dari pembacaan terakhir tiap pasien.</p>
            </div>
        </div>
        <div class="panel-body">
            <?php if ($total): ?>
            <div class="dist-bar" role="img" aria-label="<?= $normal ?> pasien normal, <?= $warning ?> waspada, <?= $danger ?> kritis dari <?= $total ?> pasien">
                <?php if ($normal): ?><span class="dist-seg dist-seg--normal" style="width:<?= round($normal / $total * 100) ?>%"></span><?php endif; ?>
                <?php if ($warning): ?><span class="dist-seg dist-seg--warning" style="width:<?= round($warning / $total * 100) ?>%"></span><?php endif; ?>
                <?php if ($danger): ?><span class="dist-seg dist-seg--danger" style="width:<?= round($danger / $total * 100) ?>%"></span><?php endif; ?>
            </div>
            <div class="dist-legend">
                <span class="dist-legend-item"><span class="dist-swatch dist-swatch--normal"></span>Normal <strong><?= $normal ?></strong></span>
                <span class="dist-legend-item"><span class="dist-swatch dist-swatch--warning"></span>Waspada <strong><?= $warning ?></strong></span>
                <span class="dist-legend-item"><span class="dist-swatch dist-swatch--danger"></span>Kritis <strong><?= $danger ?></strong></span>
            </div>
            <?php else: ?>
            <p class="field-hint">Sebaran belum tersedia.</p>
            <?php endif; ?>

            <hr class="divider" style="margin:16px 0;">

            <div class="section-head" style="margin-bottom:8px;">
                <span class="section-title">Rata-rata pembacaan terakhir</span>
                <span class="mini-stat"><strong><?= h(format_glucose($avgLast)) ?> <small style="font-size:11px;color:var(--text-3);font-weight:500;">mg/dL</small></strong></span>
            </div>
            <div class="section-head" style="margin-bottom:8px;">
                <span class="section-title">Waktu dalam target (24 jam data)</span>
                <span class="mini-stat"><strong><?= h(number_format($avgTir, 1, ',', '.')) ?>%</strong></span>
            </div>
            <div class="dist-bar" style="height:8px;" role="img" aria-label="Rata-rata waktu dalam target <?= h(number_format($avgTir, 1, ',', '.')) ?> persen">
                <span class="dist-seg dist-seg--normal" style="width:<?= max(0, min(100, $avgTir)) ?>%"></span>
                <span class="dist-seg dist-seg--neutral" style="width:<?= max(0, 100 - $avgTir) ?>%"></span>
            </div>

            <div class="status-legend" aria-label="Ambang status">
                <span><i style="background:var(--normal)"></i>Normal 70–180</span>
                <span><i style="background:var(--warning)"></i>Waspada 54–69 / 181–250</span>
                <span><i style="background:var(--danger)"></i>Kritis &lt;54 / &gt;250</span>
            </div>
            <p class="why-note">Status memakai satu pembacaan terakhir, bukan diagnosis. Waktu dalam target dihitung dari 24 jam data testing tiap pasien.</p>
        </div>
    </section>
</div>

<section class="panel" style="margin-top:18px;" aria-labelledby="patients-table-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="patients-table-title">Semua pasien</h2>
            <p class="panel-sub">Cari pasien atau saring menurut status, lalu buka detail untuk melihat tren dan penjelasan model.</p>
        </div>
        <a class="link-arrow" href="/admin/patients.php">Buka daftar lengkap <?= icon('arrow', 14) ?></a>
    </div>
    <div class="panel-body" style="padding-bottom:12px;">
        <div class="toolbar">
            <div class="search-field">
                <?= icon('search', 15) ?>
                <label class="sr-only" for="patientSearch">Cari pasien</label>
                <input class="input" id="patientSearch" type="search" placeholder="Cari ID pasien…" autocomplete="off" spellcheck="false" data-filter-search>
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
        <table class="table table--compact table--stack" data-filter-table>
            <thead>
                <tr>
                    <th scope="col">Pasien</th>
                    <th scope="col">Glukosa terakhir</th>
                    <th scope="col">Status</th>
                    <th scope="col">Tren 24 titik</th>
                    <th scope="col">Prediksi terbaru</th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r):
                $pred = $r['prediction'];
                $predMeta = $pred ? risk_meta($pred['risk_level'] ?? null) : null;
            ?>
            <tr data-status="<?= h($r['status']['class']) ?>" data-search="<?= h($r['id'] . ' ' . $r['status']['label'] . ' ' . ($pred['patient_id'] ?? '')) ?>">
                <td data-label="Pasien">
                    <span class="patient-cell">
                        <span class="patient-avatar" aria-hidden="true"><?= h(substr($r['id'], -2)) ?></span>
                        <span><span class="patient-cell-name">Pasien <?= h($r['id']) ?></span>
                        <span class="cell-sub"><?= h($r['insulin_type'] ?? '—') ?></span></span>
                    </span>
                </td>
                <td data-label="Glukosa terakhir">
                    <span class="cell-num"><?= h(format_glucose($r['last'])) ?> <span style="font-weight:450;color:var(--text-3);font-size:11px;">mg/dL</span></span>
                    <span class="cell-sub"><?= h(format_ts($r['latest']['ts'])) ?></span>
                </td>
                <td data-label="Status"><?= status_badge($r['status']['class'], $r['status']['label'], true) ?></td>
                <td data-label="Tren"><?= sparkline_svg($r['recent']['values'] ?? []) ?></td>
                <td data-label="Prediksi terbaru">
                    <?php if ($pred): ?>
                        <span class="cell-num"><?= h(format_glucose((float) $pred['predicted_mgdl'], 1)) ?> <span style="font-weight:450;color:var(--text-3);font-size:11px;">mg/dL</span></span>
                        <span class="cell-sub"><?= h(relative_time($pred['created_at'] ?? null)) ?> · <?= h($predMeta['label'] ?? '') ?></span>
                    <?php else: ?>
                        <span style="color:var(--text-3);">Belum ada</span>
                    <?php endif; ?>
                </td>
                <td class="cell-actions" data-label="">
                    <a class="btn btn-ghost btn-sm" href="<?= h(patient_detail_url((string) $r['id'])) ?>">Lihat <?= icon('arrow', 14) ?></a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="panel-foot">
        <span data-filter-empty hidden>Tidak ada pasien yang cocok dengan pencarian.</span>
        <span>Status memakai pembacaan terakhir dan bukan diagnosis.</span>
        <span>Waktu mengikuti timestamp dataset.</span>
    </div>
</section>

<?php endif; ?>

<?php ui_end(); ?>
