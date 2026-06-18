<?php
require_once 'api_client.php';

$pid = trim($_GET['id'] ?? '');
if (!$pid) { header('Location: index.php'); exit; }

$data  = api_get("/patient/$pid/glucose?split=testing&limit=288");
$pred  = api_get("/patient/$pid/predict-realtime?split=testing");

if (isset($data['error'])) {
    $error = $data['error'];
    $data  = [];
}

$stats        = $data['stats']        ?? [];
$values       = $data['values']       ?? [];
$timestamps   = $data['timestamps']   ?? [];
$weight       = $data['weight']       ?? null;
$insulin_type = $data['insulin_type'] ?? null;

$last_glucose = !empty($values) ? end($values) : 0;
$zone_class   = glucose_zone_class($last_glucose);
$color        = zone_color($zone_class);

$pred_val  = $pred['prediction_30min'] ?? null;
$risk      = $pred['risk']             ?? null;
$risk_cls  = $risk ? risk_class($risk['level']) : 'normal';
$risk_col  = zone_color($risk_cls);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pasien <?= htmlspecialchars($pid) ?> — GLUCAST</title>
    <link rel="stylesheet" href="assets/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body>

<nav class="navbar">
    <a href="index.php" class="navbar-brand">
        <div class="navbar-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round">
                <polyline points="2,12 6,12 8,5 10,19 12,12 16,12 18,12 22,12"/>
            </svg>
        </div>
        <div>
            <div class="navbar-name">GLUCAST</div>
            <div class="navbar-tagline">Sistem Deteksi Dini Anomali Glikemik</div>
        </div>
    </a>
    <div class="navbar-nav">
        <a href="index.php"   class="nav-link">Beranda</a>
        <a href="predict.php" class="nav-link">Prediksi</a>
        <a href="about.php"   class="nav-link">Tentang</a>
    </div>
</nav>

<div class="container">

    <div class="breadcrumb">
        <a href="index.php">Beranda</a>
        <span class="breadcrumb-sep">/</span>
        Pasien <?= htmlspecialchars($pid) ?>
    </div>

    <?php if (isset($error)): ?>
    <div class="alert alert-danger">
        <span class="alert-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        </span>
        <div><?= htmlspecialchars($error) ?></div>
    </div>
    <?php else: ?>

    <div class="patient-header">
        <div class="patient-header-avatar">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        </div>
        <div>
            <div class="patient-header-name">Pasien <?= htmlspecialchars($pid) ?></div>
            <div class="patient-header-meta">
                <?php /* weight=99 adalah placeholder anonim di dataset OhioT1DM, tidak ditampilkan */ ?>
                <?php if ($insulin_type): ?>Jenis insulin: <strong><?= htmlspecialchars($insulin_type) ?></strong><?php endif; ?>
            </div>
        </div>
        <?php
        $zone_label = match(true) {
            $zone_class === 'normal'  => 'Kondisi Normal',
            $last_glucose < 70        => 'Hipoglikemia',
            default                   => 'Hiperglikemia',
        };
        $pill_cls = match($zone_class) {
            'normal'  => 'status-normal',
            'warning' => 'status-warning',
            default   => 'status-danger',
        };
        ?>
        <span class="status-pill <?= $pill_cls ?>" style="font-size:14px; padding:8px 18px;">
            <span class="dot"></span>
            <?= $zone_label ?>
        </span>
    </div>

    <!-- GLUKOSA SEKARANG + PREDIKSI -->
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:28px;">

        <div class="meter-box">
            <div class="meter-label">Gula Darah Saat Ini</div>
            <div class="meter-value <?= $color ?>"><?= format_glucose($last_glucose) ?></div>
            <div class="meter-unit">mg/dL</div>
            <div class="range-bar" style="margin-top:20px;">
                <div class="range-marker" id="marker-now" style="left:<?= glucose_pct_bar($last_glucose) ?>%"></div>
            </div>
            <div class="range-labels">
                <span>40</span><span>70</span><span>180</span><span>250</span><span>400</span>
            </div>
        </div>

        <div class="meter-box">
            <div class="meter-label">Prediksi 30 Menit ke Depan &mdash; LSTM</div>
            <?php if ($pred_val !== null): ?>
                <div class="meter-value <?= $risk_col ?>"><?= format_glucose($pred_val) ?></div>
                <div class="meter-unit">mg/dL</div>
                <?php if ($risk): ?>
                <div style="margin-top:18px;">
                    <div class="alert alert-<?= $risk_cls ?>" style="margin:0; padding:12px 16px;">
                        <span class="alert-icon">
                            <?php if ($risk_cls === 'normal'): ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22,4 12,14.01 9,11.01"/></svg>
                            <?php elseif ($risk_cls === 'warning'): ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            <?php else: ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            <?php endif; ?>
                        </span>
                        <div>
                            <strong><?= htmlspecialchars(risk_label($risk['level'])) ?></strong><br>
                            <span style="font-size:13px;"><?= htmlspecialchars($risk['message']) ?></span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="meter-value" style="color:var(--gray-400);">–</div>
                <div class="meter-unit">Data tidak cukup untuk prediksi</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- STATISTIK -->
    <div class="section-title">Statistik Data Testing</div>
    <div class="stats-row" style="margin-bottom:28px;">
        <div class="stats-box">
            <div class="s-label">Rata-rata</div>
            <div class="s-val"><?= format_glucose($stats['mean'] ?? 0) ?> <small style="font-size:11px;font-weight:400;">mg/dL</small></div>
        </div>
        <div class="stats-box">
            <div class="s-label">Terendah</div>
            <div class="s-val" style="color:var(--red)"><?= format_glucose($stats['min'] ?? 0) ?> <small style="font-size:11px;font-weight:400;">mg/dL</small></div>
        </div>
        <div class="stats-box">
            <div class="s-label">Tertinggi</div>
            <div class="s-val" style="color:var(--orange)"><?= format_glucose($stats['max'] ?? 0) ?> <small style="font-size:11px;font-weight:400;">mg/dL</small></div>
        </div>
        <div class="stats-box">
            <div class="s-label">Waktu Normal</div>
            <div class="s-val" style="color:var(--green)"><?= $stats['normal_pct'] ?? 0 ?>%</div>
        </div>
        <div class="stats-box">
            <div class="s-label">Hipoglikemia</div>
            <div class="s-val" style="color:var(--red)"><?= $stats['hypo_pct'] ?? 0 ?>%</div>
        </div>
        <div class="stats-box">
            <div class="s-label">Hiperglikemia</div>
            <div class="s-val" style="color:var(--orange)"><?= $stats['hyper_pct'] ?? 0 ?>%</div>
        </div>
    </div>

    <!-- GRAFIK -->
    <div class="section-title">Grafik Gula Darah (24 Jam Terakhir)</div>
    <div class="card" style="margin-bottom:28px;">
        <canvas id="glucoseChart" height="90"></canvas>
    </div>

    <div style="display:flex; gap:12px; flex-wrap:wrap;">
        <a href="predict.php?id=<?= urlencode($pid) ?>" class="btn btn-primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="width:16px;height:16px;"><polyline points="22,12 18,12 15,21 9,3 6,12 2,12"/></svg>
            Prediksi Manual
        </a>
        <a href="index.php" class="btn btn-outline">
            &larr; Kembali ke Daftar Pasien
        </a>
    </div>

    <?php endif; ?>
</div>

<div class="footer">
    GLUCAST &copy; 2026 &nbsp;&ndash;&nbsp; Sistem Deteksi Dini Anomali Glikemik berbasis LSTM &nbsp;&ndash;&nbsp; Dataset: OhioT1DM
</div>

<?php if (!empty($values)): ?>
<script>
const labels = <?= json_encode(array_map(function($ts) {
    $parts = explode(' ', $ts);
    return $parts[1] ?? $ts;
}, array_slice($timestamps, -96))) ?>;

const values = <?= json_encode(array_map('floatval', array_slice($values, -96))) ?>;

new Chart(document.getElementById('glucoseChart'), {
    type: 'line',
    data: {
        labels: labels,
        datasets: [{
            label: 'Gula Darah (mg/dL)',
            data: values,
            borderColor: '#0d6b8e',
            backgroundColor: 'rgba(13,107,142,0.07)',
            borderWidth: 2,
            pointRadius: 0,
            pointHoverRadius: 5,
            fill: true,
            tension: 0.3,
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: ctx => ctx.parsed.y.toFixed(1) + ' mg/dL' } }
        },
        scales: {
            x: {
                ticks: { maxTicksLimit: 12, font: { size: 12 } },
                grid: { display: false }
            },
            y: {
                min: 40,
                max: Math.min(400, Math.max(...values) + 30),
                ticks: { font: { size: 13 } },
                grid: { color: 'rgba(0,0,0,0.05)' }
            }
        }
    }
});
</script>
<?php endif; ?>

</body>
</html>
