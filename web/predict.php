<?php
require_once 'api_client.php';

$pid    = trim($_GET['id'] ?? '');
$result = null;
$error  = null;

$prefill_values = [];
if ($pid) {
    $pdata = api_get("/patient/$pid/glucose?split=testing&limit=48");
    if (!isset($pdata['error'])) {
        $prefill_values = array_slice($pdata['values'], -48);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw        = trim($_POST['glucose_input'] ?? '');
    $values_arr = array_values(array_filter(
        array_map('floatval', preg_split('/[\s,;\n]+/', $raw)),
        fn($v) => $v > 0
    ));

    if (count($values_arr) < 48) {
        $error = 'Masukkan minimal 48 nilai gula darah (setara 4 jam pengukuran setiap 5 menit).';
    } else {
        $result = api_post('/predict', ['glucose_history' => $values_arr]);
        if (isset($result['error'])) {
            $error  = $result['error'];
            $result = null;
        }
    }
}

$input_default = !empty($prefill_values)
    ? implode(', ', array_map(fn($v) => number_format($v, 1, '.', ''), $prefill_values))
    : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prediksi Gula Darah — GLUCAST</title>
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
        <a href="predict.php" class="nav-link active">Prediksi</a>
        <a href="about.php"   class="nav-link">Tentang</a>
    </div>
</nav>

<div class="container">

    <div class="page-header">
        <h1>Prediksi Gula Darah</h1>
        <p>Masukkan riwayat gula darah 4 jam terakhir untuk mendapatkan prediksi 30 menit ke depan</p>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:24px; align-items:start;">

        <!-- FORM INPUT -->
        <div class="card">
            <div class="section-title">Input Data Gula Darah</div>

            <?php if ($pid && !empty($prefill_values)): ?>
            <div class="alert alert-info" style="margin-bottom:20px;">
                <span class="alert-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                </span>
                <div>Data diisi otomatis dari <strong>Pasien <?= htmlspecialchars($pid) ?></strong> (48 pengukuran terakhir).</div>
            </div>
            <?php endif; ?>

            <?php if ($error): ?>
            <div class="alert alert-danger" style="margin-bottom:20px;">
                <span class="alert-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                </span>
                <div><?= htmlspecialchars($error) ?></div>
            </div>
            <?php endif; ?>

            <form method="POST" id="predictForm">
                <div class="form-group">
                    <label class="form-label">
                        Data Gula Darah
                        <span class="hint">— minimal 48 nilai, pisahkan dengan koma atau baris baru</span>
                    </label>
                    <textarea
                        name="glucose_input"
                        class="form-control"
                        rows="9"
                        placeholder="Contoh: 120.0, 118.5, 115.0, 112.0, 110.5, ..."
                        id="glucoseInput"
                    ><?= htmlspecialchars($_POST['glucose_input'] ?? $input_default) ?></textarea>
                    <div class="form-hint">Setiap nilai mewakili satu pengukuran selang 5 menit. 48 nilai = 4 jam riwayat.</div>
                </div>

                <div id="countBar" class="count-bar" style="margin-bottom:16px;">
                    Jumlah data terdeteksi: <span class="count-num" id="countVal">0</span> dari minimal 48
                </div>

                <div style="display:flex; gap:10px;">
                    <button type="submit" class="btn btn-primary btn-lg" style="flex:1;" id="submitBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="width:16px;height:16px;"><polyline points="22,12 18,12 15,21 9,3 6,12 2,12"/></svg>
                        Prediksi Sekarang
                    </button>
                    <button type="button" class="btn btn-outline" onclick="document.getElementById('glucoseInput').value=''; updateCount();">
                        Bersihkan
                    </button>
                </div>
            </form>

            <hr class="divider">

            <div style="font-size:13px; font-weight:600; color:var(--text-soft); margin-bottom:10px;">Isi data dari pasien dataset:</div>
            <div class="patient-pills">
                <?php foreach (['559','563','570','575','588','591'] as $p): ?>
                <a href="predict.php?id=<?= $p ?>" class="patient-pill <?= $p === $pid ? 'active' : '' ?>">
                    Pasien <?= $p ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- HASIL PREDIKSI -->
        <div>
            <?php if ($result): ?>
            <?php
            $pred_val = $result['prediction_30min'];
            $risk     = $result['risk'];
            $model_ok = $result['model_ready'];
            $risk_cls = risk_class($risk['level']);
            $risk_col = zone_color($risk_cls);
            $hist     = $result['history'];
            ?>

            <?php if (!$model_ok): ?>
            <div class="alert alert-warning" style="margin-bottom:16px;">
                <span class="alert-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                </span>
                <div>Model AI belum aktif — ini adalah hasil simulasi demonstrasi.</div>
            </div>
            <?php endif; ?>

            <div class="result-panel">
                <div class="section-title">Hasil Prediksi</div>

                <div class="meter-box" style="margin-bottom:20px;">
                    <div class="meter-label">Prediksi Gula Darah 30 Menit ke Depan</div>
                    <div class="meter-value <?= $risk_col ?>"><?= format_glucose($pred_val) ?></div>
                    <div class="meter-unit">mg/dL</div>
                    <div class="range-bar" style="margin-top:20px;">
                        <div class="range-marker" style="left:<?= glucose_pct_bar($pred_val) ?>%"></div>
                    </div>
                    <div class="range-labels">
                        <span>40</span><span>70</span><span>180</span><span>250</span><span>400</span>
                    </div>
                </div>

                <div class="alert alert-<?= $risk_cls ?>">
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
                        <div style="font-size:17px; font-weight:700;"><?= htmlspecialchars(risk_label($risk['level'])) ?></div>
                        <div style="font-size:14px; margin-top:3px;"><?= htmlspecialchars($risk['message']) ?></div>
                    </div>
                </div>

                <?php if (!empty($hist)): ?>
                <div style="margin-top:20px;">
                    <div style="font-size:13px; font-weight:600; color:var(--text-soft); margin-bottom:10px;">Riwayat &amp; Titik Prediksi:</div>
                    <canvas id="histChart" height="130"></canvas>
                </div>
                <?php endif; ?>
            </div>

            <?php else: ?>

            <div class="card" style="text-align:center; padding:48px 24px;">
                <div style="width:64px; height:64px; background:var(--primary-light); border-radius:16px; display:flex; align-items:center; justify-content:center; margin:0 auto 20px; color:var(--primary);">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:32px;height:32px;"><polyline points="22,12 18,12 15,21 9,3 6,12 2,12"/></svg>
                </div>
                <div style="font-size:18px; font-weight:700; margin-bottom:8px;">Hasil prediksi akan tampil di sini</div>
                <div style="font-size:14px; color:var(--text-soft);">Isi data gula darah di sebelah kiri, lalu tekan <strong>Prediksi Sekarang</strong></div>
            </div>

            <div class="card" style="margin-top:16px;">
                <div class="section-title">Cara Membaca Hasil</div>
                <div style="display:flex; flex-direction:column; gap:14px;">
                    <div style="display:flex; align-items:flex-start; gap:14px;">
                        <span class="status-pill status-normal" style="flex-shrink:0;">Normal</span>
                        <div style="font-size:14px; color:var(--text-soft);">70–180 mg/dL — Kondisi aman, lanjutkan aktivitas seperti biasa.</div>
                    </div>
                    <div style="display:flex; align-items:flex-start; gap:14px;">
                        <span class="status-pill status-warning" style="flex-shrink:0;">Waspada</span>
                        <div style="font-size:14px; color:var(--text-soft);">Di luar batas normal — Perlu perhatian dan konsultasi dengan dokter.</div>
                    </div>
                    <div style="display:flex; align-items:flex-start; gap:14px;">
                        <span class="status-pill status-danger" style="flex-shrink:0;">Kritis</span>
                        <div style="font-size:14px; color:var(--text-soft);">Di bawah 54 atau di atas 250 mg/dL — Segera hubungi tenaga medis.</div>
                    </div>
                </div>
            </div>

            <?php endif; ?>
        </div>
    </div>

</div>

<div class="footer">
    GLUCAST &copy; 2026 &nbsp;&ndash;&nbsp; Sistem Deteksi Dini Anomali Glikemik berbasis LSTM &nbsp;&ndash;&nbsp; Dataset: OhioT1DM
</div>

<script>
const input    = document.getElementById('glucoseInput');
const countVal = document.getElementById('countVal');

function updateCount() {
    const raw = input.value.trim();
    if (!raw) { countVal.textContent = '0'; countVal.className = 'count-num'; return; }
    const arr = raw.split(/[\s,;\n]+/).filter(v => v && !isNaN(parseFloat(v)));
    countVal.textContent = arr.length;
    countVal.className   = 'count-num ' + (arr.length >= 48 ? 'ok' : 'low');
}
input.addEventListener('input', updateCount);
updateCount();

document.getElementById('predictForm').addEventListener('submit', function() {
    const btn = document.getElementById('submitBtn');
    btn.innerHTML = '<div class="spinner"></div> Memproses...';
    btn.disabled  = true;
});
</script>

<?php if ($result && !empty($hist)): ?>
<script>
const hist   = <?= json_encode(array_map('floatval', $hist)) ?>;
const pred   = <?= json_encode(floatval($result['prediction_30min'])) ?>;
const labels = hist.map((_, i) => '-' + ((hist.length - i) * 5) + ' m');
labels.push('+30 m');

const colorMap = { green: '#1e8a5e', orange: '#c46a00', red: '#c0392b' };
const predColor = colorMap['<?= $risk_col ?>'] || '#0d6b8e';

new Chart(document.getElementById('histChart'), {
    type: 'line',
    data: {
        labels,
        datasets: [
            {
                label: 'Riwayat',
                data: [...hist, null],
                borderColor: '#0d6b8e',
                borderWidth: 2,
                pointRadius: 0,
                fill: false,
                tension: 0.3,
                spanGaps: false,
            },
            {
                label: 'Prediksi',
                data: [...Array(hist.length).fill(null), pred],
                borderColor: predColor,
                backgroundColor: predColor,
                borderWidth: 0,
                pointRadius: 9,
                pointHoverRadius: 11,
                fill: false,
            }
        ]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: true, position: 'top', labels: { font: { size: 12 } } },
            tooltip: { callbacks: { label: ctx => ctx.parsed.y != null ? ctx.parsed.y.toFixed(1) + ' mg/dL' : '' } }
        },
        scales: {
            x: { ticks: { maxTicksLimit: 10, font: { size: 11 } }, grid: { display: false } },
            y: { min: 40, ticks: { font: { size: 12 } }, grid: { color: 'rgba(0,0,0,.04)' } }
        }
    }
});
</script>
<?php endif; ?>

</body>
</html>
