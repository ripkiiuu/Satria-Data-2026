<?php require_once 'api_client.php'; $status = api_status(); ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tentang Sistem — GLUCAST</title>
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
        <a href="index.php"   class="nav-link">Beranda</a>
        <a href="predict.php" class="nav-link">Prediksi</a>
        <a href="about.php"   class="nav-link active">Tentang</a>
    </div>
</nav>

<div class="container">

    <div class="page-header">
        <h1>Tentang GLUCAST</h1>
        <p>Sistem Deteksi Dini Anomali Glikemik berbasis Kecerdasan Buatan — LSTM</p>
    </div>

    <!-- DESKRIPSI SISTEM -->
    <div class="card" style="margin-bottom:24px;">
        <div class="section-title">Apa itu GLUCAST?</div>
        <div style="font-size:15px; line-height:1.85; color:var(--text);">
            <p style="margin-bottom:12px;">
                <strong>GLUCAST</strong> (Glucose Forecasting with LSTM) adalah sistem prediksi gula darah berbasis kecerdasan buatan
                yang dirancang untuk membantu pengelolaan diabetes tipe 1 secara preventif — mendeteksi risiko hipoglikemia
                dan hiperglikemia <em>sebelum</em> kejadian berlangsung.
            </p>
            <p>
                Sistem ini menerapkan arsitektur <strong>Long Short-Term Memory (LSTM)</strong> —
                jaringan saraf tiruan yang dirancang khusus untuk mengenali pola pada data deret waktu —
                guna memprediksi kadar gula darah <strong>30 menit ke depan</strong>
                berdasarkan riwayat 4 jam (48 pengukuran) sebelumnya.
            </p>
        </div>
    </div>

    <!-- CARA KERJA -->
    <div class="section-title">Alur Kerja Sistem</div>
    <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:16px; margin-bottom:28px;">
        <div class="card" style="text-align:center; padding:28px 20px;">
            <div style="width:52px; height:52px; background:var(--primary-light); border-radius:12px; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; color:var(--primary);">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:26px;height:26px;"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/><polyline points="7,10 10,7 13,10 17,6"/></svg>
            </div>
            <div style="font-weight:700; font-size:15px; margin-bottom:8px;">1. Data Sensor CGM</div>
            <div style="font-size:13px; color:var(--text-soft); line-height:1.6;">Sensor glukosa kontinu merekam kadar gula darah setiap 5 menit selama 4 jam (48 titik data)</div>
        </div>
        <div class="card" style="text-align:center; padding:28px 20px;">
            <div style="width:52px; height:52px; background:var(--primary-light); border-radius:12px; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; color:var(--primary);">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:26px;height:26px;"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.22 4.22l2.12 2.12M17.66 17.66l2.12 2.12M2 12h3M19 12h3M4.22 19.78l2.12-2.12M17.66 6.34l2.12-2.12"/></svg>
            </div>
            <div style="font-weight:700; font-size:15px; margin-bottom:8px;">2. Analisis LSTM</div>
            <div style="font-size:13px; color:var(--text-soft); line-height:1.6;">Model LSTM menganalisis pola tren, laju perubahan, dan ritme harian untuk menghasilkan prediksi</div>
        </div>
        <div class="card" style="text-align:center; padding:28px 20px;">
            <div style="width:52px; height:52px; background:var(--primary-light); border-radius:12px; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; color:var(--primary);">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:26px;height:26px;"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 01-3.46 0"/></svg>
            </div>
            <div style="font-weight:700; font-size:15px; margin-bottom:8px;">3. Peringatan Dini</div>
            <div style="font-size:13px; color:var(--text-soft); line-height:1.6;">Sistem menyajikan prediksi 30 menit ke depan beserta status risiko: Normal, Waspada, atau Kritis</div>
        </div>
    </div>

    <!-- TABEL PERFORMA MODEL -->
    <div class="section-title">Perbandingan Performa Model</div>
    <div class="card" style="margin-bottom:24px;">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Metrik Evaluasi</th>
                        <th>RNN<br><span style="font-weight:400; text-transform:none; font-size:11px;">Baseline</span></th>
                        <th style="background:#e8f4f8; color:var(--primary-dark);">LSTM<br><span style="font-weight:400; text-transform:none; font-size:11px;">Model Utama</span></th>
                        <th>GRU<br><span style="font-weight:400; text-transform:none; font-size:11px;">Pembanding</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>RMSE</strong> <span style="font-size:12px;color:var(--text-soft);">(error kuadrat rata-rata, &darr;)</span></td>
                        <td>21.24 mg/dL</td>
                        <td style="background:#f5fbfe;"><strong>21.78 mg/dL</strong></td>
                        <td>24.82 mg/dL</td>
                    </tr>
                    <tr>
                        <td><strong>MAE</strong> <span style="font-size:12px;color:var(--text-soft);">(rata-rata selisih absolut, &darr;)</span></td>
                        <td>15.25 mg/dL</td>
                        <td style="background:#f5fbfe;"><strong>15.43 mg/dL</strong></td>
                        <td>18.80 mg/dL</td>
                    </tr>
                    <tr>
                        <td><strong>Sensitivitas Hipoglikemia</strong> <span style="font-size:12px;color:var(--text-soft);">(&uarr;)</span></td>
                        <td>3.38%</td>
                        <td style="background:#f5fbfe; color:var(--green); font-weight:700;">11.11% &nbsp;<span class="status-pill status-normal" style="font-size:11px;padding:2px 8px;">Terbaik</span></td>
                        <td>7.73%</td>
                    </tr>
                    <tr>
                        <td><strong>Zone Accuracy</strong> <span style="font-size:12px;color:var(--text-soft);">(&uarr;)</span></td>
                        <td>87.82%</td>
                        <td style="background:#f5fbfe; color:var(--green); font-weight:700;">88.27% &nbsp;<span class="status-pill status-normal" style="font-size:11px;padding:2px 8px;">Terbaik</span></td>
                        <td>85.33%</td>
                    </tr>
                    <tr>
                        <td><strong>Spesifisitas</strong> <span style="font-size:12px;color:var(--text-soft);">(&uarr;)</span></td>
                        <td>99.08%</td>
                        <td style="background:#f5fbfe;"><strong>99.57%</strong></td>
                        <td>99.64%</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div style="font-size:12px; color:var(--text-soft); margin-top:12px; line-height:1.7;">
            Evaluasi dilakukan pada data testing 6 pasien OhioT1DM &bull; LOOKBACK = 48 langkah (4 jam) &bull; Prediksi 30 menit ke depan<br>
            LSTM unggul pada <strong>Sensitivitas Hipoglikemia</strong> (3&times; lebih tinggi dari RNN) dan <strong>Zone Accuracy</strong> — dua metrik paling kritis secara klinis.
        </div>
    </div>

    <!-- DATASET -->
    <div class="section-title">Dataset OhioT1DM</div>
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:24px;">
        <div class="card">
            <div style="font-weight:700; font-size:14px; color:var(--primary); margin-bottom:14px; text-transform:uppercase; letter-spacing:.5px;">Statistik Dataset</div>
            <div style="display:flex; flex-direction:column; gap:10px; font-size:14px;">
                <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid var(--gray-100);">
                    <span style="color:var(--text-soft);">Jumlah pasien</span>
                    <strong>6 pasien diabetes tipe 1</strong>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid var(--gray-100);">
                    <span style="color:var(--text-soft);">Data training</span>
                    <strong>69.255 sampel</strong>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid var(--gray-100);">
                    <span style="color:var(--text-soft);">Data testing</span>
                    <strong>15.970 sampel</strong>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0;">
                    <span style="color:var(--text-soft);">Interval pengukuran</span>
                    <strong>5 menit (CGM)</strong>
                </div>
            </div>
        </div>
        <div class="card">
            <div style="font-weight:700; font-size:14px; color:var(--primary); margin-bottom:14px; text-transform:uppercase; letter-spacing:.5px;">Fitur yang Digunakan</div>
            <div style="display:flex; flex-direction:column; gap:8px; font-size:14px; color:var(--text-soft);">
                <div style="padding:7px 10px; background:var(--gray-50); border-radius:6px;">Nilai glukosa ternormalisasi (CGM)</div>
                <div style="padding:7px 10px; background:var(--gray-50); border-radius:6px;">Laju perubahan 5 menit (ROC-5)</div>
                <div style="padding:7px 10px; background:var(--gray-50); border-radius:6px;">Laju perubahan 15 menit (ROC-15)</div>
                <div style="padding:7px 10px; background:var(--gray-50); border-radius:6px;">Rata-rata &amp; deviasi standar bergulir</div>
                <div style="padding:7px 10px; background:var(--gray-50); border-radius:6px;">Pola waktu (sin/cos sirkadian)</div>
            </div>
        </div>
    </div>

    <!-- STATUS SERVER -->
    <div class="section-title">Status Sistem</div>
    <div class="card" style="margin-bottom:24px;">
        <div style="display:flex; flex-direction:column; gap:16px;">
            <div style="display:flex; align-items:center; gap:16px;">
                <div style="width:10px; height:10px; border-radius:50%; flex-shrink:0; background:<?= $status['online'] ? 'var(--green)' : 'var(--red)' ?>;"></div>
                <div>
                    <div style="font-weight:600; font-size:15px;">Server AI (FastAPI — port 8000)</div>
                    <div style="font-size:13px; color:var(--text-soft); margin-top:2px;">
                        <?= $status['online'] ? 'Aktif dan terhubung' : 'Tidak aktif &mdash; jalankan server FastAPI terlebih dahulu' ?>
                    </div>
                </div>
                <div style="margin-left:auto;">
                    <span class="status-pill <?= $status['online'] ? 'status-normal' : 'status-danger' ?>">
                        <span class="dot"></span>
                        <?= $status['online'] ? 'Online' : 'Offline' ?>
                    </span>
                </div>
            </div>
            <hr class="divider" style="margin:0;">
            <div style="display:flex; align-items:center; gap:16px;">
                <div style="width:10px; height:10px; border-radius:50%; flex-shrink:0; background:<?= $status['model_loaded'] ? 'var(--green)' : 'var(--orange)' ?>;"></div>
                <div>
                    <div style="font-weight:600; font-size:15px;">Model LSTM</div>
                    <div style="font-size:13px; color:var(--text-soft); margin-top:2px;">
                        <?= $status['model_loaded'] ? 'Model berhasil dimuat — siap melakukan prediksi' : 'Model belum dimuat (mode demonstrasi aktif)' ?>
                    </div>
                </div>
                <div style="margin-left:auto;">
                    <span class="status-pill <?= $status['model_loaded'] ? 'status-normal' : 'status-warning' ?>">
                        <span class="dot"></span>
                        <?= $status['model_loaded'] ? 'Aktif' : 'Demo' ?>
                    </span>
                </div>
            </div>
        </div>

        <?php if (!$status['online']): ?>
        <div class="alert alert-info" style="margin-top:18px; margin-bottom:0;">
            <span class="alert-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            </span>
            <div style="font-size:13px;">
                Untuk mengaktifkan server AI, jalankan perintah berikut di terminal:<br>
                <code style="display:inline-block; margin-top:6px; background:rgba(0,0,0,.06); padding:5px 10px; border-radius:5px; font-size:12px;">
                    C:\Users\ASUS\AppData\Local\Programs\Python\Python312\python.exe -m uvicorn api:app --reload --port 8000
                </code>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- PERINGATAN MEDIS -->
    <div class="alert alert-warning">
        <span class="alert-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </span>
        <div>
            <strong>Peringatan Medis</strong><br>
            GLUCAST adalah alat bantu riset dan edukasi, <strong>bukan pengganti diagnosis atau saran medis dokter</strong>.
            Selalu konsultasikan kondisi kesehatan dengan tenaga medis profesional. Margin error prediksi sistem ini adalah &plusmn;21 mg/dL.
        </div>
    </div>

</div>

<div class="footer">
    GLUCAST &copy; 2026 &nbsp;&ndash;&nbsp; Sistem Deteksi Dini Anomali Glikemik berbasis LSTM &nbsp;&ndash;&nbsp; Dataset: OhioT1DM
</div>

</body>
</html>
