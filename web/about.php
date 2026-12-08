<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_login();

$apiStatus = api_status();
$info      = api_get('/model/info', 10);
$isAdmin    = is_admin();
$user      = current_user();

ui_start('Tentang sistem', 'about', 'about-page', $apiStatus);
ui_page_header(
    'Tentang GLUCAST',
    'Cara kerja prediksi, sumber data, batasan, dan pengelolaan akses pada prototipe ini.',
    $isAdmin
        ? '<a class="btn btn-secondary" href="/admin/model.php">' . icon('cpu', 15) . ' Model & data</a>'
        : '<a class="btn btn-primary" href="/predict.php">' . icon('pulse', 15) . ' Prediksi baru</a>'
);
?>

<div class="grid grid--2">
    <section class="panel" aria-labelledby="about-how-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="about-how-title">Cara kerja prediksi</h2>
                <p class="panel-sub">Satu jendela input, satu nilai keluaran.</p>
            </div>
        </div>
        <div class="panel-body">
            <p class="info-lede">
                GLUCAST memakai model <strong>LSTM enam fitur</strong> untuk memperkirakan kadar glukosa
                <strong>30 menit ke depan</strong> dari 4 jam terakhir data CGM, karbohidrat, insulin, detak jantung, dan langkah.
            </p>
            <hr class="divider" style="margin:16px 0;">
            <ol class="info-lede" style="padding-left:18px;list-style:decimal;display:flex;flex-direction:column;gap:10px;">
                <li><strong>48 langkah waktu × 6 fitur</strong> diambil — setara 4 jam pada interval 5 menit.</li>
                <li>Nilai dinormalisasi dengan scaler yang sama seperti saat pelatihan.</li>
                <li>LSTM menghasilkan satu nilai glukosa ternormalisasi.</li>
                <li>Nilai dikonversi kembali ke <strong>mg/dL</strong> dan diklasifikasikan menurut ambang sistem.</li>
                <li>Kernel SHAP menghitung kontribusi tiap langkah dan tiap fitur terhadap keluaran tersebut.</li>
            </ol>
            <div class="notice notice--info" style="margin-top:16px;">
                <?= icon('info', 16) ?>
                <div>
                    <strong>Prediksi bukan pengukuran</strong>
                    <p>Model tidak mengubah pengobatan. Keputusan perawatan tetap mengacu pada pengukuran aktual dan penilaian tenaga medis.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="panel" aria-labelledby="about-shap-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="about-shap-title">Penjelasan SHAP</h2>
                <p class="panel-sub">Mengapa model memberi nilai ini?</p>
            </div>
            <span class="tag tag--teal">Kernel SHAP</span>
        </div>
        <div class="panel-body">
            <p class="info-lede">
                SHAP memperkirakan seberapa besar setiap bagian dari riwayat 4 jam — glukosa, karbohidrat,
                insulin, detak jantung, dan langkah — mendorong keluaran model <strong>naik atau turun</strong>
                dibandingkan baseline.
            </p>
            <p class="info-lede">
                Baseline pada GLUCAST adalah rata-rata pola dari 40 pusat klaster jendela data testing.
                Kontribusi dijumlahkan dengan baseline untuk merekonstruksi prediksi — selisih rekonstruksi
                ditampilkan pada detail teknis sebagai pemeriksaan numerik.
            </p>
            <hr class="divider" style="margin:16px 0;">
            <div class="kv-list" style="grid-template-columns:minmax(0,1fr);">
                <div class="kv-item"><span class="kv-key">Penjelasan lokal</span><span class="kv-val">Untuk satu prediksi pasien tertentu. Ditampilkan pada halaman prediksi.</span></div>
                <div class="kv-item"><span class="kv-key">Importance global</span><span class="kv-val">Rata-rata |SHAP| pada sampel jendela data. Terpisah dari penjelasan lokal.</span></div>
                <div class="kv-item"><span class="kv-key">Bukan kausalitas</span><span class="kv-val">Kontribusi menjelaskan perilaku model, bukan sebab-akibat biologis.</span></div>
            </div>
        </div>
    </section>
</div>

<div class="grid grid--2" style="margin-top:18px;">
    <section class="panel" aria-labelledby="about-data-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="about-data-title">Data &amp; model</h2>
                <p class="panel-sub">Sumber yang benar-benar dipakai aplikasi.</p>
            </div>
        </div>
        <div class="panel-body">
            <div class="kv-list">
                <div class="kv-item"><span class="kv-key">Dataset</span><span class="kv-val">OhioT1DM · 6 pasien anonim</span></div>
                <div class="kv-item"><span class="kv-key">Interval</span><span class="kv-val">5 menit · CGM</span></div>
                <div class="kv-item"><span class="kv-key">Arsitektur</span><span class="kv-val">LSTM 6 fitur (single-step)</span></div>
                <div class="kv-item"><span class="kv-key">Fitur masukan</span><span class="kv-val">48 × 6: glukosa, karbohidrat, bolus, basal, detak jantung, langkah</span></div>
                <div class="kv-item"><span class="kv-key">Versi model</span><span class="kv-val"><?= h((string) ($info['model_version'] ?? '—')) ?></span></div>
                <div class="kv-item"><span class="kv-key">Status</span><span class="kv-val"><?= !empty($apiStatus['model_loaded']) ? 'Model dimuat' : 'Model belum dimuat' ?></span></div>
            </div>

            <p class="shap-note">Model memakai insulin, makanan, detak jantung, dan langkah sebagai fitur. Faktor yang tidak tercatat — misalnya stres, penyakit, atau makanan yang lupa dicatat — belum dihitung. Kontribusi SHAP bukan bukti sebab-akibat.</p>
        </div>
    </section>

    <section class="panel" aria-labelledby="about-access-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="about-access-title">Peran, sesi, dan privasi</h2>
                <p class="panel-sub">Demo dengan pembatasan di sisi server.</p>
            </div>
            <span class="tag">Demo</span>
        </div>
        <div class="panel-body">
            <div class="rec-list">
                <div class="rec rec--normal">
                    <span class="rec-icon"><?= icon('shield', 15) ?></span>
                    <div><div class="rec-title">Peran ditentukan server</div>
                    <div class="rec-body">Peran disimpan pada sesi PHP, bukan parameter browser. Mengubah URL atau field peran tidak menaikkan hak akses.</div></div>
                </div>
                <div class="rec">
                    <span class="rec-icon"><?= icon('users', 15) ?></span>
                    <div><div class="rec-title">Pasien hanya melihat dirinya</div>
                    <div class="rec-body">Akun pasien demo terikat pada satu ID pasien. Halaman detail dan riwayat memeriksa kepemilikan data di server.</div></div>
                </div>
                <div class="rec">
                    <span class="rec-icon"><?= icon('clock', 15) ?></span>
                    <div><div class="rec-title">Sesi dan logout</div>
                    <div class="rec-body">Sesi kedaluwarsa setelah 60 menit tanpa aktivitas. Logout menghapus sesi; formulir memakai token CSRF.</div></div>
                </div>
                <div class="rec rec--warning">
                    <span class="rec-icon"><?= icon('alert', 15) ?></span>
                    <div><div class="rec-title">Bukan keamanan produksi</div>
                    <div class="rec-body">Kredensial demo tertulis pada halaman masuk. Untuk produksi dibutuhkan identity provider, HTTPS, audit log, dan penyimpanan data terenkripsi.</div></div>
                </div>
            </div>
            <p class="shap-note">Data pasien tidak dikirim ke browser pihak ketiga. Panggilan API dilakukan dari server PHP ke FastAPI lokal.</p>
        </div>
    </section>
</div>

<?php
$cmp = null;
$cmpPath = dirname(__DIR__) . '/results/evaluasi_pembanding.json';
if (is_file($cmpPath)) {
    $decoded = json_decode((string) file_get_contents($cmpPath), true);
    $cmp = is_array($decoded) ? ($decoded['overall'] ?? null) : null;
}
$cmpPersist = $cmp['persistence']['RMSE'] ?? null;
$cmpLstm    = $cmp['lstm']['RMSE'] ?? null;
$cmpGain    = $cmp['lstm']['peningkatan_vs_persistence_pct'] ?? null;
?>
<section class="panel" style="margin-top:18px;" aria-labelledby="about-compare-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="about-compare-title">Konvensional vs GLUCAST</h2>
            <p class="panel-sub">Perbedaan pemantauan gula darah cara biasa dengan pemantauan berbasis prediksi.</p>
        </div>
    </div>
    <div class="panel-body">
        <div class="table-wrap">
            <table class="table table--compact">
                <thead>
                    <tr><th scope="col">Aspek</th><th scope="col">Cara konvensional (glukometer)</th><th scope="col">GLUCAST</th></tr>
                </thead>
                <tbody>
                    <tr><td>Frekuensi data</td><td>3–4 kali tusuk jari per hari</td><td>Setiap 5 menit dari CGM (288 pembacaan/hari)</td></tr>
                    <tr><td>Yang diketahui</td><td>Nilai saat diukur saja</td><td>Nilai sekarang + perkiraan 30 menit ke depan</td></tr>
                    <tr><td>Peringatan hipoglikemia</td><td>Baru tahu setelah gejala atau saat diukur</td><td>Peringatan dini bila perkiraan di bawah 70 mg/dL</td></tr>
                    <tr><td>Data yang dipertimbangkan</td><td>Glukosa saja, dibaca manual</td><td>Glukosa, karbohidrat, insulin, detak jantung, langkah</td></tr>
                    <tr><td>Penjelasan</td><td>Diinterpretasi sendiri oleh pasien</td><td>Faktor yang paling memengaruhi ditampilkan (SHAP)</td></tr>
                    <tr><td>Pencatatan</td><td>Buku catatan / logbook manual</td><td>Riwayat otomatis, bisa dipantau tenaga kesehatan</td></tr>
                </tbody>
            </table>
        </div>
        <?php if ($cmpPersist !== null && $cmpLstm !== null): ?>
        <div class="notice notice--info" style="margin-top:14px;">
            <?= icon('chart', 16) ?>
            <div>
                <strong>Akurasi pada data uji</strong>
                <p>Bila nilai glukometer dianggap tetap 30 menit (cara konvensional), rata-rata galatnya <?= h(number_format((float) $cmpPersist, 1, ',', '.')) ?> mg/dL (RMSE).
                    GLUCAST: <?= h(number_format((float) $cmpLstm, 1, ',', '.')) ?> mg/dL, sekitar <?= h(number_format((float) $cmpGain, 0, ',', '.')) ?>% lebih akurat.</p>
            </div>
        </div>
        <?php endif; ?>
        <p class="shap-note">GLUCAST membutuhkan data CGM; tanpa CGM, glukometer tetap menjadi alat ukur utama. Prediksi tidak menggantikan pengukuran.</p>
    </div>
</section>

<section class="panel panel--muted" style="margin-top:18px;" aria-labelledby="about-limits-title">
    <div class="panel-body">
        <h2 class="section-title" id="about-limits-title" style="margin-bottom:10px;">Batasan penting</h2>
        <div class="rec-list">
            <div class="rec rec--warning">
                <span class="rec-icon"><?= icon('alert', 15) ?></span>
                <div><div class="rec-title">Bukan alat diagnosis atau peresepan</div>
                <div class="rec-body">GLUCAST tidak menentukan diagnosis, dosis insulin, atau perubahan pengobatan. Prediksi harus dibaca bersama pengukuran aktual dan konteks klinis.</div></div>
            </div>
            <div class="rec">
                <span class="rec-icon"><?= icon('info', 15) ?></span>
                <div><div class="rec-title">Satu titik, horizon pendek</div>
                <div class="rec-body">Model memprediksi satu nilai 30 menit, bukan lintasan panjang. Grafik tidak menggambar kurva masa depan yang tidak dihasilkan model.</div></div>
            </div>
            <div class="rec">
                <span class="rec-icon"><?= icon('clock', 15) ?></span>
                <div><div class="rec-title">Data historis</div>
                <div class="rec-body">Timestamp pada dataset adalah tahun 2021–2022. Status "terbaru" berarti pembacaan terakhir pada record, bukan waktu nyata.</div></div>
            </div>
        </div>
        <p class="shap-note" style="margin-top:14px;">
            Riwayat prediksi pada prototipe disimpan sebagai file JSON lokal di luar document root dan dibatasi 300 record terbaru.
            Ini bukan penyimpanan rekam medis.
        </p>
    </div>
</section>

<?php ui_end(); ?>
