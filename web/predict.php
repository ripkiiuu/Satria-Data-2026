<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_login();

$user    = current_user();
$isAdmin = is_admin();
$userPid = (string) ($user['patient_id'] ?? '');

/* ── Daftar pasien (dataset) ───────────────────────────────────────────── */
$datasetResp = api_get('/patients');
$patientIds  = array_map('strval', array_keys($datasetResp['patients'] ?? []));
sort($patientIds, SORT_NATURAL);

$pid = $isAdmin ? trim((string) ($_GET['id'] ?? '')) : $userPid;
if (!$isAdmin) {
    $pid = $userPid;
}

$formError = null;
$viewRecord = null;
$manualGlucose = '';

/* ── Buka prediksi tersimpan ───────────────────────────────────────────── */
if (isset($_GET['prediction'])) {
    $viewRecord = prediction_for_id((string) $_GET['prediction']);
    if (!$viewRecord) {
        $formError = 'Record prediksi tidak ditemukan. Jalankan prediksi baru.';
    } else {
        $recordPid = (string) ($viewRecord['patient_id'] ?? '');
        if (!$isAdmin && $recordPid !== $userPid) {
            abort_page(403, 'Akses ditolak', 'Prediksi ini bukan milik akun demo Anda.');
        }
        if ($isAdmin && $recordPid !== '') {
            $pid = $recordPid;
        }
    }
}

/* ── Data jendela pasien untuk preview (setelah pid final diketahui) ───── */
$window         = ['values' => [], 'timestamps' => []];
$windowError    = null;
$windowValues   = [];
$windowTs       = [];
if ($pid !== '') {
    $window = patient_window($pid);
    if (isset($window['error'])) {
        $windowError = (string) $window['error'];
    } else {
        $windowValues = array_map('floatval', array_slice($window['values'] ?? [], -48));
        $windowTs     = array_slice($window['timestamps'] ?? [], -48);
    }
}

/* ── Proses prediksi ───────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$viewRecord) {
    verify_csrf();

    if ($isAdmin) {
        $pid = trim((string) ($_POST['patient_id'] ?? ''));
        if ($pid !== '' && !in_array($pid, $patientIds, true)) {
            $formError = 'Pasien yang dipilih tidak ada pada dataset demo.';
        }
    } else {
        $pid = $userPid;
    }
    $manualGlucose = trim((string) ($_POST['glucose_current'] ?? ''));
    $glucoseOverride = null;
    if ($manualGlucose !== '') {
        if (!is_numeric($manualGlucose)) {
            $formError = 'Glukosa saat ini harus berupa angka antara 20 dan 600 mg/dL.';
        } else {
            $glucoseOverride = (float) $manualGlucose;
            if ($glucoseOverride < 20 || $glucoseOverride > 600) {
                $formError = 'Glukosa saat ini harus berada antara 20 dan 600 mg/dL.';
            }
        }
    }

    $submitValues = [];
    $submitTs     = [];

    if (!$formError) {
        if ($pid === '') {
            $formError = 'Pilih pasien terlebih dahulu.';
        } else {
            // Selalu ambil ulang jendela untuk PID yang benar-benar dikirim,
            // agar data satu pasien tidak pernah dipakai untuk pasien lain.
            $postWindow = patient_window($pid);
            if (isset($postWindow['error'])) {
                $formError = 'Data pasien tidak dapat dimuat: ' . (string) $postWindow['error'];
            } else {
                $postValues = array_map('floatval', array_slice($postWindow['values'] ?? [], -48));
                $postTs     = array_slice($postWindow['timestamps'] ?? [], -48);
                if (count($postValues) < 48) {
                    $formError = 'Pasien ini belum memiliki 48 langkah data yang dibutuhkan model.';
                } else {
                    $submitValues = $postValues;
                    $submitTs     = $postTs;
                    $window       = $postWindow;
                    $windowValues = $postValues;
                    $windowTs     = $postTs;
                    $windowError  = null;
                }
            }
        }
    }

    if (!$formError) {
        $resp = api_post('/explain', [
            'glucose_history' => $submitValues,
            'patient_id'      => $pid !== '' ? $pid : null,
            'glucose_override' => $glucoseOverride,
        ], 60);

        if (isset($resp['error'])) {
            $formError = (string) $resp['error'];
        } else {
            $riskMeta = risk_meta($resp['risk']['level'] ?? null);
            $lastTs   = $submitTs ? end($submitTs) : null;
            $record   = [
                'patient_id'        => $pid !== '' ? $pid : null,
                'actor'             => $user['username'],
                'actor_role'        => $user['role'],
                'source'            => $glucoseOverride !== null ? 'dataset_manual_glucose' : 'dataset',
                'predicted_mgdl'    => (float) $resp['prediction_30min'],
                'baseline_mgdl'     => (float) $resp['baseline_mgdl'],
                'horizon_minutes'   => (int) ($resp['horizon_minutes'] ?? 30),
                'risk_level'        => (string) ($resp['risk']['level'] ?? ''),
                'risk_class'        => $riskMeta['class'],
                'risk_label'        => $riskMeta['label'],
                'risk_criteria'     => $riskMeta['criteria'],
                'risk_message'      => (string) ($resp['risk']['message'] ?? ''),
                'model_version'     => (string) ($resp['model_version'] ?? ''),
                'generated_at'      => (string) ($resp['generated_at'] ?? gmdate('c')),
                'input_window'      => array_map('floatval', $resp['input_window'] ?? $submitValues),
                'input_features'    => $resp['input_features'] ?? [],
                'input_timestamps'  => $submitTs,
                'last_ts'           => $lastTs,
                'prediction_ts'     => $lastTs ? ts_plus_minutes($lastTs, (int) ($resp['horizon_minutes'] ?? 30)) : null,
                'warnings'          => $resp['warnings'] ?? [],
                'shap'              => [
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
            redirect('/predict.php?prediction=' . rawurlencode($saved['id']));
        }
    }
}

$apiStatus = api_status();
$audience  = $isAdmin ? 'admin' : 'patient';
$record    = $viewRecord;
$recordIsCurrent = $record
    && ($record['model_version'] ?? '') === ($apiStatus['model_version'] ?? null);

$inputValues = $record['input_window'] ?? $windowValues;
$inputTs     = $record['input_timestamps'] ?? [];
$lastValue   = $inputValues ? (float) end($inputValues) : null;
$quality     = $record ? data_quality_notes($inputValues, $record['warnings'] ?? []) : [];

$pageTitle = $record ? 'Hasil prediksi' : 'Prediksi gula darah';
?>
<?php ui_start($pageTitle, 'predict', 'predict-page', $apiStatus); ?>

<?php ui_api_alert($apiStatus); ?>

<?php
$actions = '';
if ($record) {
    $actions .= '<button type="button" class="btn btn-secondary" data-print>' . icon('download', 15) . ' Cetak / simpan PDF</button>';
    $actions .= '<a class="btn btn-primary" href="' . h($isAdmin ? predict_url($pid) : '/predict.php') . '">' . icon('plus', 15) . ' Prediksi baru</a>';
}
if ($isAdmin) {
    $options = '<option value="">— Pilih pasien —</option>';
    foreach ($patientIds as $p) {
        $options .= '<option value="' . h($p) . '"' . ($p === $pid ? ' selected' : '') . '>Pasien ' . h($p) . '</option>';
    }
    $actions .= '<form method="get" action="/predict.php" class="toolbar" style="gap:8px;">'
        . '<label class="sr-only" for="patientSelect">Pilih pasien</label>'
        . '<select class="select select--sm" id="patientSelect" name="id" onchange="this.form.submit()">' . $options . '</select>'
        . '<noscript><button class="btn btn-secondary btn-sm" type="submit">Muat</button></noscript>'
        . '</form>';
}
ui_page_header(
    $pageTitle,
    $record
        ? 'Perkiraan gula darah 30 menit ke depan, alasannya, dan langkah yang disarankan.'
        : 'Perkirakan satu nilai gula darah 30 menit ke depan dari 4 jam terakhir, lalu lihat faktor yang memengaruhi hasilnya.',
    $actions
);
?>

<div class="predict-layout<?= $viewRecord ? ' predict-layout--result' : '' ?>">
    <!-- ── FORM ───────────────────────────────────────────────────────── -->
    <aside class="panel predict-form-panel">
        <div class="panel-head">
            <div>
                <h2 class="panel-title">Sumber data</h2>
                <p class="panel-sub"><?= $isAdmin ? '48 langkah × 6 fitur · interval 5 menit' : 'Data 4 jam terakhir Anda, tiap 5 menit' ?></p>
            </div>
            <span class="tag tag--teal">48 titik</span>
        </div>
        <div class="panel-body">
            <?php if (!$isAdmin): ?>
            <div class="notice notice--info" style="margin-bottom:16px;">
                <?= icon('shield', 16) ?>
                <div><strong>Terhubung ke Pasien <?= h($userPid) ?></strong>
                <p>Akun demo ini hanya dapat memakai data pasien tersebut.</p></div>
            </div>
            <?php endif; ?>

            <?php if ($formError): ?>
            <div class="notice notice--danger" role="alert" style="margin-bottom:16px;">
                <?= icon('alert', 16) ?>
                <div><strong>Prediksi belum dapat dijalankan</strong><p><?= h($formError) ?></p></div>
            </div>
            <?php endif; ?>

            <form method="post" action="/predict.php" data-loading-form>
                <?= csrf_field() ?>
                <input type="hidden" name="patient_id" value="<?= h($pid) ?>">
                <div class="field" style="margin-bottom:16px;">
                    <label class="field-label" for="glucose-current">Glukosa saat ini <span class="field-required">opsional</span></label>
                    <div class="input-with-suffix">
                        <input class="input" id="glucose-current" name="glucose_current" type="number" autocomplete="off"
                               min="20" max="600" step="0.1" inputmode="decimal"
                               value="<?= h($manualGlucose) ?>" placeholder="Contoh: 126…">
                        <span class="input-suffix">mg/dL</span>
                    </div>
                    <p class="field-hint">Isi bila Anda baru saja mengukur gula darah. Nilai ini menggantikan pembacaan terakhir; data lain tetap diambil dari catatan Anda.</p>
                </div>

                <div class="source-panel" id="source-panel-dataset"
                     data-source-panel="dataset">
                    <?php if ($pid === ''): ?>
                        <?php ui_empty('Pilih pasien terlebih dahulu', 'Model enam fitur membutuhkan riwayat 4 jam dari data pasien. Pilih pasien pada menu di kanan atas.', '', 'users'); ?>
                    <?php elseif ($windowError): ?>
                        <div class="notice notice--danger"><?= icon('alert', 16) ?><div><strong>Data tidak tersedia</strong><p><?= h($windowError) ?></p></div></div>
                    <?php elseif (count($windowValues) < 48): ?>
                        <?php ui_empty('Riwayat belum cukup', 'Pasien ini belum memiliki 48 langkah data yang dibutuhkan model.', '', 'pulse'); ?>
                    <?php else: ?>
                        <div class="section-head" style="margin-bottom:8px;">
                            <div>
                                <div class="section-title">Jendela prediksi — Pasien <?= h($pid) ?></div>
                                <div class="section-sub"><?= h(format_ts($windowTs[0] ?? null)) ?> &rarr; <?= h(format_ts(end($windowTs) ?: null)) ?></div>
                            </div>
                            <span class="tag"><?= h($window['split'] ?? 'testing') ?></span>
                        </div>
                        <div class="window-preview">
                            <?php foreach ($windowValues as $i => $v):
                                $st = glucose_status((float) $v);
                                $chipTone = $st['class'] === 'normal' ? '' : ' window-chip--' . $st['class'];
                                $minutesBack = (11 - $i) * 5;
                            ?>
                            <div class="window-chip<?= $chipTone ?>" title="<?= h(format_ts($windowTs[$i] ?? null)) ?> · <?= h($st['label']) ?>">
                                <strong><?= h(format_glucose((float) $v)) ?></strong>
                                <span><?= $minutesBack === 0 ? 'kini' : '−' . $minutesBack . 'm' ?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="field-hint">Model membaca 4 jam terakhir: gula darah, makanan (karbohidrat), insulin, detak jantung, dan jumlah langkah.</p>
                    <?php endif; ?>
                </div>

                <div class="notice notice--info" style="margin:16px 0;">
                    <?= icon('info', 16) ?>
                    <div>
                        <strong>Satu angka untuk 30 menit ke depan</strong>
                        <p>Bukan kurva dan bukan pengukuran. Konfirmasi dengan glukometer atau CGM.</p>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-lg btn-block" data-predict-submit
                        <?= ($pid === '' || count($windowValues) < 48) ? 'disabled' : '' ?>>
                    <?= icon('pulse', 17) ?> Prediksi &amp; jelaskan
                </button>
            </form>

            <p class="field-hint" style="margin-top:12px;">
                <?php if ($isAdmin): ?>
                SHAP dihitung dengan <strong>Kernel SHAP</strong> terhadap baseline data testing.
                <?php endif; ?>
                Proses ini membutuhkan sekitar 5–15 detik.
            </p>
        </div>
    </aside>

    <!-- ── HASIL ──────────────────────────────────────────────────────── -->
    <div class="stack">
        <?php if (!$record): ?>
            <section class="panel">
                <div class="result-section">
                    <div class="empty-state" style="border-style:solid;background:var(--surface);">
                        <span class="empty-icon" style="width:42px;height:42px;flex-basis:42px;color:var(--teal);background:var(--teal-soft);border-color:var(--teal-soft-2);"><?= icon('pulse', 22) ?></span>
                        <div>
                            <strong style="font-size:15px;">Hasil prediksi akan tampil di sini</strong>
                            <p>Periksa jendela 4 jam di panel kiri, lalu jalankan prediksi. Anda akan melihat nilai prediksi,
                                grafik riwayat, penjelasan SHAP, dan langkah berikutnya.</p>
                            <div class="empty-actions">
                                <span class="tag">1 · Periksa data</span>
                                <span class="tag">2 · Prediksi</span>
                                <span class="tag">3 · Baca penjelasan</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="result-section">
                    <div class="section-head" style="margin-bottom:12px;">
                        <div class="section-title">Rentang referensi yang dipakai sistem</div>
                        <span class="section-sub">Dari konfigurasi klasifikasi API</span>
                    </div>
                    <div class="table-wrap">
                        <table class="table table--compact">
                            <thead><tr><th scope="col">Rentang</th><th scope="col">Arti</th><th scope="col">Tampilan</th></tr></thead>
                            <tbody>
                                <tr><td class="cell-num">&lt; 54 mg/dL</td><td>Kritis rendah</td><td><?= status_badge('danger', 'Kritis rendah', true) ?></td></tr>
                                <tr><td class="cell-num">54–69 mg/dL</td><td>Hipoglikemia</td><td><?= status_badge('warning', 'Hipoglikemia', true) ?></td></tr>
                                <tr><td class="cell-num">70–180 mg/dL</td><td>Rentang target</td><td><?= status_badge('normal', 'Normal', true) ?></td></tr>
                                <tr><td class="cell-num">181–250 mg/dL</td><td>Hiperglikemia</td><td><?= status_badge('warning', 'Hiperglikemia', true) ?></td></tr>
                                <tr><td class="cell-num">&gt; 250 mg/dL</td><td>Kritis tinggi</td><td><?= status_badge('danger', 'Kritis tinggi', true) ?></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="field-hint">Ambang ini adalah konfigurasi sistem, bukan target terapi individual.</p>
                </div>
            </section>
        <?php else:
            $riskClass   = (string) $record['risk_class'];
            $riskLevel   = (string) $record['risk_level'];
            $pred        = (float) $record['predicted_mgdl'];
            $baseline    = (float) ($record['shap']['baseline_mgdl'] ?? 0);
            $measured    = $inputValues ? (float) end($inputValues) : null;
            $chartPayload = chart_payload(
                array_map('floatval', $inputValues),
                $inputTs,
                [
                    'value'      => $pred,
                    'ts'         => $record['prediction_ts'] ?? null,
                    'risk_class' => $riskClass,
                    'label'      => 'Prediksi 30 menit',
                ],
                'Grafik ' . count($inputValues) . ' pembacaan terukur'
                    . ($record['last_ts'] ? ' hingga ' . format_ts($record['last_ts']) : '')
                    . ', dengan satu titik prediksi ' . format_glucose($pred, 1) . ' mg/dL pada 30 menit berikutnya.'
            );
        ?>

            <!-- 1. Ringkasan -->
            <section class="panel" aria-labelledby="result-summary-title">
                <div class="result-section">
                    <div class="result-hero">
                        <div>
                            <div class="result-eyebrow" id="result-summary-title">Perkiraan 30 menit ke depan</div>
                            <div class="result-value-row">
                                <span class="result-value result-value--<?= h($riskClass) ?>"><?= h(format_glucose($pred, 1)) ?></span>
                                <span class="result-unit">mg/dL</span>
                            </div>
                            <div class="result-badges">
                                <?= risk_badge($riskLevel) ?>
                                <span class="tag"><?= h($record['risk_criteria'] ?? '') ?></span>
                                <span class="tag">Horizon 30 menit</span>
                                <?php if (!empty($record['patient_id'])): ?><span class="tag">Pasien <?= h($record['patient_id']) ?></span><?php endif; ?>
                            </div>
                            <p class="result-note">Ini adalah <strong>perkiraan model</strong>, bukan pengukuran. Nilai aktual dapat berbeda;
                                konfirmasi dengan glukometer atau CGM.</p>
                            <div class="gauge">
                                <div class="gauge-track" role="img" aria-label="Posisi nilai terukur <?= $measured !== null ? h(format_glucose($measured)) : 'tidak diketahui' ?> dan prediksi <?= h(format_glucose($pred, 1)) ?> mg/dL">
                                    <?php if ($measured !== null): ?>
                                    <span class="gauge-marker gauge-marker--current" style="left:<?= h(number_format(glucose_gauge_pct($measured), 2, '.', '')) ?>%" title="Terukur <?= h(format_glucose($measured)) ?> mg/dL"></span>
                                    <?php endif; ?>
                                    <span class="gauge-marker gauge-marker--pred" style="left:<?= h(number_format(glucose_gauge_pct($pred), 2, '.', '')) ?>%" title="Prediksi <?= h(format_glucose($pred, 1)) ?> mg/dL"></span>
                                </div>
                                <div class="gauge-labels"><span>40</span><span>70</span><span>180</span><span>250</span><span>400</span></div>
                                <div class="gauge-legend">
                                    <?php if ($measured !== null): ?><span class="legend-item"><span class="legend-dot" style="background:var(--text-2)"></span>Terukur <?= h(format_glucose($measured)) ?></span><?php endif; ?>
                                    <span class="legend-item"><span class="legend-dot" style="background:var(--teal)"></span>Prediksi <?= h(format_glucose($pred, 1)) ?></span>
                                </div>
                            </div>
                        </div>

                        <div>
                            <div class="result-meta">
                                <div class="meta-item">
                                    <span class="meta-label">Pembacaan terakhir</span>
                                    <span class="meta-value"><?= $measured !== null ? h(format_glucose($measured)) . ' <small>mg/dL</small>' : '—' ?></span>
                                    <span class="meta-value"><small><?= h(format_ts($record['last_ts'] ?? null)) ?></small></span>
                                </div>
                                <div class="meta-item">
                                    <span class="meta-label">Waktu prediksi</span>
                                    <span class="meta-value"><?= h($record['prediction_ts'] ? format_ts($record['prediction_ts']) : 'Relatif +30 menit') ?></span>
                                    <span class="meta-value"><small>Dihitung <?= h(relative_time($record['generated_at'] ?? null)) ?></small></span>
                                </div>
                                <div class="meta-item">
                                    <span class="meta-label">Sumber data</span>
                                    <span class="meta-value">Catatan CGM 4 jam terakhir</span>
                                </div>
                                <?php if ($isAdmin): ?>
                                <div class="meta-item">
                                    <span class="meta-label">Model</span>
                                    <span class="meta-value"><small><?= h($record['model_version'] ?? '—') ?></small></span>
                                </div>
                                <?php endif; ?>
                            </div>

                            <div class="notice notice--<?= $riskClass === 'normal' ? 'info' : ($riskClass === 'danger' ? 'danger' : 'warning') ?>" style="margin-top:16px;">
                                <?= icon($riskClass === 'normal' ? 'check' : 'alert', 16) ?>
                                <div>
                                    <strong><?= h($record['risk_label'] ?? '') ?></strong>
                                    <p><?= h($record['risk_message'] ?? '') ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. Grafik -->
            <section class="panel" aria-labelledby="result-chart-title">
                <div class="panel-head">
                    <div>
                        <h2 class="panel-title" id="result-chart-title">Riwayat &amp; titik perkiraan</h2>
                        <p class="panel-sub">Garis utuh adalah pembacaan tercatat; garis putus-putus menuju satu nilai perkiraan.</p>
                    </div>
                    <div class="chart-legend">
                        <span class="legend-item"><span class="legend-line"></span>Tercatat</span>
                        <span class="legend-item"><span class="legend-line legend-line--dashed"></span>Perkiraan</span>
                        <span class="legend-item"><span class="legend-band"></span>Target 70–180</span>
                    </div>
                </div>
                <div class="panel-body">
                    <div class="chart-shell">
                        <canvas data-chart-source="chart-prediction" aria-label="Grafik glukosa terukur dan prediksi"></canvas>
                    </div>
                    <script type="application/json" id="chart-prediction"><?= chart_json($chartPayload) ?></script>
                    <div class="chart-meta">
                        <span><?= icon('info', 13) ?> Model menghasilkan <strong>satu nilai</strong> perkiraan, bukan rangkaian kurva masa depan.</span>
                        <?php if (!empty($chartPayload['gaps'])): ?><span>Garis diputus pada celah waktu pada data.</span><?php endif; ?>
                        <span>Klik/tap titik untuk detail waktu dan nilai.</span>
                    </div>
                </div>
            </section>

            <!-- 3. SHAP -->
            <section class="panel" aria-labelledby="result-shap-title">
                <div class="result-section">
                    <div class="result-section-head">
                        <div class="result-section-heading">
                            <span class="result-section-num">3</span>
                            <div>
                                <h2 class="result-section-title" id="result-shap-title">Mengapa perkiraannya <?= h(format_glucose($pred, 1)) ?> mg/dL?</h2>
                                <p class="result-section-sub">Faktor mana yang paling memengaruhi hasil ini, dihitung dari model dan input yang sama.</p>
                            </div>
                        </div>
                        <?php if ($isAdmin): ?><span class="tag tag--teal">Kernel SHAP</span><?php endif; ?>
                    </div>
                    <?= render_shap_block($record, $audience) ?>
                </div>
            </section>

            <!-- 4. Rekomendasi -->
            <section class="panel panel--muted" aria-labelledby="result-rec-title">
                <div class="result-section">
                    <div class="result-section-head">
                        <div class="result-section-heading">
                            <span class="result-section-num">4</span>
                            <div>
                                <h2 class="result-section-title" id="result-rec-title">Langkah berikutnya</h2>
                                <p class="result-section-sub">Saran umum, bukan instruksi pengobatan.</p>
                            </div>
                        </div>
                    </div>

                    <?php
                    $dangerNotes = array_filter($quality, static fn ($n) => $n['tone'] === 'danger');
                    foreach ($dangerNotes as $note): ?>
                    <div class="notice notice--danger" style="margin-bottom:12px;">
                        <?= icon('alert', 16) ?>
                        <div><strong><?= h($note['title']) ?></strong><p><?= h($note['detail']) ?></p></div>
                    </div>
                    <?php endforeach; ?>

                    <?= render_recommendations($record, $audience) ?>
                </div>
            </section>

            <!-- 5. Detail (khusus admin; pasien cukup melihat ringkasan) -->
            <?php if ($isAdmin): ?>
            <section class="panel">
                <div class="result-section">
                    <details class="disclosure" <?= $isAdmin ? 'open' : '' ?> style="margin-top:0;border-top:0;padding-top:0;">
                        <summary>Detail teknis prediksi</summary>
                        <div class="disclosure-body">
                            <div class="kv-list">
                                <div class="kv-item"><span class="kv-key">ID prediksi</span><span class="kv-val"><?= h($record['id'] ?? '—') ?></span></div>
                                <div class="kv-item"><span class="kv-key">Dibuat</span><span class="kv-val"><?= h(format_iso_ts($record['generated_at'] ?? null)) ?> (<?= h(relative_time($record['generated_at'] ?? null)) ?>)</span></div>
                                <div class="kv-item"><span class="kv-key">Model</span><span class="kv-val"><?= h($record['model_version'] ?? '—') ?></span></div>
                                <div class="kv-item"><span class="kv-key">Jumlah observasi</span><span class="kv-val"><?= count($inputValues) ?> pembacaan × 5 menit</span></div>
                                <div class="kv-item"><span class="kv-key">Horizon</span><span class="kv-val"><?= (int) ($record['horizon_minutes'] ?? 30) ?> menit</span></div>
                                <div class="kv-item"><span class="kv-key">Fitur model</span><span class="kv-val">48 × 6: glukosa, karbohidrat, bolus, basal, detak jantung, langkah</span></div>
                                <div class="kv-item"><span class="kv-key">Metode penjelasan</span><span class="kv-val"><?= h($record['shap']['method_name'] ?? '—') ?></span></div>
                                <div class="kv-item"><span class="kv-key">Baseline SHAP</span><span class="kv-val"><?= h(format_glucose($baseline, 1)) ?> mg/dL</span></div>
                            </div>

                            <div class="section-head" style="margin-top:18px;margin-bottom:6px;">
                                <div class="section-title">Jendela input yang dipakai</div>
                            </div>
                            <div class="table-wrap">
                                <table class="table table--compact">
                                    <thead><tr><th scope="col">Posisi</th><th scope="col">Waktu</th><th scope="col">Nilai</th><th scope="col">Status</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($inputValues as $i => $v):
                                        $back = (count($inputValues) - 1 - $i) * 5;
                                        $st = glucose_status((float) $v);
                                    ?>
                                        <tr>
                                            <td><?= $back === 0 ? 'Terakhir' : $back . ' menit lalu' ?></td>
                                            <td><?= h(format_ts($inputTs[$i] ?? null)) ?></td>
                                            <td class="cell-num"><?= h(format_glucose((float) $v)) ?> mg/dL</td>
                                            <td><?= status_badge($st['class'], $st['label'], true) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php if ($quality): ?>
                            <div class="section-head" style="margin-top:18px;margin-bottom:6px;">
                                <div class="section-title">Kualitas data</div>
                            </div>
                            <div class="rec-list">
                                <?php foreach ($quality as $note): ?>
                                <div class="rec rec--<?= h($note['tone']) ?>">
                                    <span class="rec-icon"><?= icon('alert', 14) ?></span>
                                    <div><div class="rec-title"><?= h($note['title']) ?></div><div class="rec-body"><?= h($note['detail']) ?></div></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>

                            <p class="shap-note" style="margin-top:16px;">
                                Keterbatasan: prediksi menggunakan satu nilai keluaran. Model memakai enam fitur, tetapi
                                makanan yang tidak tercatat, stres, penyakit penyerta, dan keputusan klinis lain belum menjadi
                                masukan. Hasil tetap harus dibaca bersama pengukuran aktual dan konteks klinis.
                            </p>
                        </div>
                    </details>
                </div>
            </section>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="loading-overlay" data-loading-overlay role="status" aria-live="polite">
    <div class="loading-card">
        <div class="spinner" aria-hidden="true"></div>
        <strong>Menghitung perkiraan…</strong>
        <p>Model sedang membaca data 4 jam terakhir dan menyusun penjelasannya. Biasanya 5–15 detik…</p>
    </div>
</div>

<?php ui_end(); ?>
