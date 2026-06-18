<?php
require_once 'api_client.php';

$status   = api_status();
$patients = api_get('/patients');
$results  = [];

if (!isset($patients['error'])) {
    foreach ($patients['patients'] as $pid => $splits) {
        $split = in_array('testing', $splits) ? 'testing' : 'training';
        $data  = api_get("/patient/$pid/glucose?split=$split&limit=48");
        if (!isset($data['error'])) {
            $last  = end($data['values']);
            $results[$pid] = [
                'last_glucose' => $last,
                'stats'        => $data['stats'],
                'weight'       => $data['weight'],
                'insulin_type' => $data['insulin_type'],
                'zone_class'   => glucose_zone_class($last),
            ];
        }
    }
}

$total   = count($results);
$normal  = count(array_filter($results, fn($r) => $r['zone_class'] === 'normal'));
$warning = count(array_filter($results, fn($r) => $r['zone_class'] === 'warning'));
$danger  = count(array_filter($results, fn($r) => $r['zone_class'] === 'danger'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GLUCAST — Dashboard Pemantauan Gula Darah</title>
    <link rel="stylesheet" href="assets/style.css">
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
        <a href="index.php"   class="nav-link active">Beranda</a>
        <a href="predict.php" class="nav-link">Prediksi</a>
        <a href="about.php"   class="nav-link">Tentang</a>
    </div>
</nav>

<div class="container">

    <?php if (!$status['online']): ?>
    <div class="alert alert-danger">
        <span class="alert-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        </span>
        <div>
            <strong>Server AI tidak aktif.</strong><br>
            Jalankan: <code>python -m uvicorn api:app --reload --port 8000</code>
        </div>
    </div>
    <?php elseif (!$status['model_loaded']): ?>
    <div class="alert alert-warning">
        <span class="alert-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </span>
        <div><strong>Model AI belum dimuat.</strong> Prediksi berjalan dalam mode demonstrasi.</div>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <h1>Dashboard Pemantauan Pasien</h1>
        <p>Pemantauan kadar gula darah 6 pasien diabetes berbasis model LSTM — Dataset OhioT1DM 2020</p>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-label">Total Pasien</div>
                <div class="stat-badge blue">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                </div>
            </div>
            <div class="stat-value"><?= $total ?></div>
            <div class="stat-desc">OhioT1DM Dataset</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-label">Kondisi Normal</div>
                <div class="stat-badge green">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22,4 12,14.01 9,11.01"/></svg>
                </div>
            </div>
            <div class="stat-value green"><?= $normal ?></div>
            <div class="stat-desc">Glukosa 70–180 mg/dL</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-label">Perlu Perhatian</div>
                <div class="stat-badge orange">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                </div>
            </div>
            <div class="stat-value orange"><?= $warning ?></div>
            <div class="stat-desc">Di luar rentang normal</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-label">Kondisi Kritis</div>
                <div class="stat-badge red">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                </div>
            </div>
            <div class="stat-value red"><?= $danger ?></div>
            <div class="stat-desc">Memerlukan penanganan segera</div>
        </div>
    </div>

    <div class="section-title">Daftar Pasien</div>

    <?php if (isset($patients['error'])): ?>
    <div class="alert alert-danger">
        <span class="alert-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        </span>
        <div><?= htmlspecialchars($patients['error']) ?></div>
    </div>
    <?php else: ?>
    <div class="patient-list">
        <?php foreach ($results as $pid => $r):
            $zc    = $r['zone_class'];
            $color = zone_color($zc);
            $label = match(true) {
                $zc === 'normal'           => 'Normal',
                $r['last_glucose'] < 54    => 'Kritis Rendah',
                $r['last_glucose'] < 70    => 'Hipoglikemia',
                $r['last_glucose'] <= 180  => 'Normal',
                $r['last_glucose'] <= 250  => 'Hiperglikemia',
                default                    => 'Kritis Tinggi',
            };
            $pill_cls = match($zc) {
                'normal'  => 'status-normal',
                'warning' => 'status-warning',
                default   => 'status-danger',
            };
        ?>
        <a href="patient.php?id=<?= urlencode($pid) ?>" class="patient-row">
            <div class="patient-avatar">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
            </div>
            <div class="patient-info">
                <div class="patient-name">Pasien <?= htmlspecialchars($pid) ?></div>
                <div class="patient-meta">
                    <?php /* weight=99 adalah placeholder anonim di dataset OhioT1DM */ ?>
                    Insulin: <?= htmlspecialchars($r['insulin_type'] ?? '–') ?> &nbsp;&middot;&nbsp;
                    Rata-rata: <?= format_glucose($r['stats']['mean'] ?? 0) ?> mg/dL
                </div>
            </div>
            <div class="patient-right">
                <span class="status-pill <?= $pill_cls ?>">
                    <span class="dot"></span>
                    <?= $label ?>
                </span>
                <div class="glucose-num <?= $color ?>">
                    <div class="val"><?= format_glucose($r['last_glucose']) ?></div>
                    <div class="unit">mg/dL</div>
                </div>
                <span class="arrow-link">&#8250;</span>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="section-title">Panduan Zona Glikemik</div>
    <div class="zone-grid">
        <div class="zone-card">
            <div class="zone-card-title">
                <span class="zone-indicator" style="background:var(--red)"></span>
                Kritis Rendah
            </div>
            <div class="zone-card-range" style="color:var(--red)">Di bawah 54 mg/dL</div>
            <div class="zone-card-desc">Hipoglikemia berat. Segera konsumsi glukosa dan hubungi dokter.</div>
        </div>
        <div class="zone-card">
            <div class="zone-card-title">
                <span class="zone-indicator" style="background:var(--orange)"></span>
                Hipoglikemia
            </div>
            <div class="zone-card-range" style="color:var(--orange)">54 – 70 mg/dL</div>
            <div class="zone-card-desc">Kadar rendah. Konsumsi makanan/minuman manis segera.</div>
        </div>
        <div class="zone-card">
            <div class="zone-card-title">
                <span class="zone-indicator" style="background:var(--green)"></span>
                Normal
            </div>
            <div class="zone-card-range" style="color:var(--green)">70 – 180 mg/dL</div>
            <div class="zone-card-desc">Kadar gula dalam rentang aman. Pertahankan pola hidup sehat.</div>
        </div>
        <div class="zone-card">
            <div class="zone-card-title">
                <span class="zone-indicator" style="background:var(--orange)"></span>
                Hiperglikemia
            </div>
            <div class="zone-card-range" style="color:var(--orange)">180 – 250 mg/dL</div>
            <div class="zone-card-desc">Kadar tinggi. Perhatikan pola makan dan aktivitas fisik.</div>
        </div>
    </div>

</div>

<div class="footer">
    GLUCAST &copy; 2026 &nbsp;&ndash;&nbsp; Sistem Deteksi Dini Anomali Glikemik berbasis LSTM &nbsp;&ndash;&nbsp; Dataset: OhioT1DM
</div>

</body>
</html>
