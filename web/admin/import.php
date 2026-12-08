<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/import.php';
require_admin();

/* ── Unduh template CSV (diisi contoh data nyata 6 jam bila API aktif) ─── */
if (isset($_GET['template'])) {
    $sample = api_get('/patient/559/glucose?split=testing&limit=72', 15);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_impor_glucast.csv"');
    $out = fopen('php://output', 'wb');
    fputcsv($out, ['waktu', 'glukosa', 'karbohidrat', 'bolus', 'basal', 'detak_jantung', 'langkah'], ',', '"', '');
    if (!isset($sample['error'])) {
        $f = $sample['features'] ?? [];
        foreach (($sample['timestamps'] ?? []) as $i => $ts) {
            $dt = DateTimeImmutable::createFromFormat('d-m-Y H:i:s', (string) $ts);
            fputcsv($out, [
                $dt ? $dt->format('Y-m-d H:i') : $ts,
                round((float) ($sample['values'][$i] ?? 0), 1),
                round((float) ($f['carbs'][$i] ?? 0), 1),
                round((float) ($f['bolus_dose'][$i] ?? 0), 2),
                round((float) ($f['basal_rate'][$i] ?? 0), 2),
                round((float) ($f['heart_rate'][$i] ?? 0), 1),
                round((float) ($f['steps'][$i] ?? 0), 0),
            ], ',', '"', '');
        }
    }
    fclose($out);
    exit;
}

$apiStatus = api_status();
$parse     = null;
$imported  = null;
$formError = null;
$form = [
    'patient_id'   => '',
    'weight'       => '',
    'insulin_type' => '',
    'overwrite'    => false,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'preview');

    if ($action === 'delete') {
        $pid = trim((string) ($_POST['patient_id'] ?? ''));
        $resp = api_post('/import/delete', ['patient_id' => $pid], 15);
        flash(isset($resp['error']) ? 'import_error' : 'import_ok',
            isset($resp['error']) ? (string) $resp['error'] : 'Data pasien ' . $pid . ' dihapus.');
        redirect('/admin/import.php');
    }

    $form['patient_id']   = trim((string) ($_POST['patient_id'] ?? ''));
    $form['weight']       = trim((string) ($_POST['weight'] ?? ''));
    $form['insulin_type'] = trim((string) ($_POST['insulin_type'] ?? ''));
    $form['overwrite']    = !empty($_POST['overwrite']);

    $file = $_FILES['file'] ?? null;
    $ext  = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

    if (!preg_match('/^[A-Za-z0-9_]{2,20}$/', $form['patient_id'])) {
        $formError = 'ID pasien wajib diisi: 2–20 karakter huruf, angka, atau garis bawah (contoh: RSUD_001).';
    } elseif (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $formError = 'Pilih file CSV terlebih dahulu.';
    } elseif (($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
        $formError = 'Upload gagal (kode ' . (int) $file['error'] . '). Pastikan ukuran file di bawah 5 MB.';
    } elseif (in_array($ext, ['xlsx', 'xls'], true)) {
        $formError = 'File Excel belum didukung langsung. Di Excel pilih File → Save As → CSV, lalu unggah file CSV-nya.';
    } elseif (!in_array($ext, ['csv', 'txt'], true)) {
        $formError = 'Format file harus .csv.';
    } elseif ($form['weight'] !== '' && (!is_numeric(str_replace(',', '.', $form['weight'])) || (float) str_replace(',', '.', $form['weight']) <= 0)) {
        $formError = 'Berat badan harus berupa angka positif.';
    } else {
        $parse = import_parse_csv((string) $file['tmp_name']);

        if ($action === 'import' && !$parse['errors']) {
            $resp = api_post('/import', [
                'patient_id'   => $form['patient_id'],
                'rows'         => $parse['rows'],
                'weight'       => $form['weight'] !== '' ? (float) str_replace(',', '.', $form['weight']) : null,
                'insulin_type' => $form['insulin_type'] !== '' ? $form['insulin_type'] : null,
                'overwrite'    => $form['overwrite'],
            ], 60);
            if (isset($resp['error'])) {
                $formError = (string) $resp['error'];
            } else {
                $imported = $resp;
                $parse = null;
            }
        }
    }
}

$okMsg    = flash('import_ok');
$errorMsg = flash('import_error');
$imports  = api_get('/imports', 15);
$importList = $imports['imports'] ?? [];
$labels   = import_feature_labels();

ui_start('Impor data', 'import', 'import-page', $apiStatus);
ui_api_alert($apiStatus);
ui_page_header(
    'Impor data pasien',
    'Unggah tabel pembacaan glukosa (CSV) untuk menambahkan pasien baru yang dapat dipantau dan diprediksi.',
    '<a class="btn btn-secondary" href="/admin/import.php?template=1">' . icon('download', 15) . ' Unduh template CSV</a>'
);
?>

<?php if ($okMsg): ?>
<div class="notice notice--info" role="status" style="margin-bottom:16px;"><?= icon('check', 16) ?><div><strong>Berhasil</strong><p><?= h($okMsg) ?></p></div></div>
<?php endif; ?>
<?php if ($errorMsg): ?>
<div class="notice notice--danger" role="alert" style="margin-bottom:16px;"><?= icon('alert', 16) ?><div><strong>Gagal</strong><p><?= h($errorMsg) ?></p></div></div>
<?php endif; ?>

<?php if ($imported): ?>
<section class="panel" style="margin-bottom:18px;" aria-labelledby="import-done-title">
    <div class="panel-body">
        <div class="notice notice--info">
            <?= icon('check', 16) ?>
            <div>
                <strong id="import-done-title">Data pasien <?= h((string) $imported['patient_id']) ?> berhasil diimpor</strong>
                <p><?= (int) $imported['rows'] ?> baris, <?= h(format_ts($imported['start'] ?? null)) ?> → <?= h(format_ts($imported['end'] ?? null)) ?>.
                    Setelah diselaraskan ke grid 5 menit: <?= (int) ($imported['grid_points'] ?? 0) ?> titik.
                    Rata-rata <?= h(format_glucose((float) ($imported['stats']['mean'] ?? 0))) ?> mg/dL,
                    waktu dalam target <?= h(number_format((float) ($imported['stats']['normal_pct'] ?? 0), 1, ',', '.')) ?>%.</p>
                <?php if (!empty($imported['missing_features'])): ?>
                <p class="field-hint field-hint--warning">Fitur tanpa data (memakai nilai bawaan): <?= h(implode(', ', array_map(static fn ($f) => $labels[$f] ?? $f, $imported['missing_features']))) ?>.</p>
                <?php endif; ?>
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;">
            <a class="btn btn-primary" href="/predict.php?id=<?= rawurlencode((string) $imported['patient_id']) ?>"><?= icon('pulse', 15) ?> Prediksi pasien ini</a>
            <a class="btn btn-secondary" href="/admin/patient.php?id=<?= rawurlencode((string) $imported['patient_id']) ?>"><?= icon('eye', 15) ?> Lihat detail pasien</a>
        </div>
    </div>
</section>
<?php endif; ?>

<div class="grid grid--sidebar">
    <section class="panel" aria-labelledby="import-form-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="import-form-title">Unggah file</h2>
                <p class="panel-sub">Klik <strong>Pratinjau</strong> untuk memeriksa data, lalu <strong>Impor</strong> untuk menyimpan.</p>
            </div>
        </div>
        <div class="panel-body">
            <?php if ($formError): ?>
            <div class="notice notice--danger" role="alert" style="margin-bottom:16px;"><?= icon('alert', 16) ?><div><strong>Belum bisa diproses</strong><p><?= h($formError) ?></p></div></div>
            <?php endif; ?>

            <form method="post" action="/admin/import.php" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <div class="grid grid--2">
                    <div class="field">
                        <label class="field-label" for="imp-pid">ID pasien</label>
                        <input class="input" id="imp-pid" name="patient_id" required maxlength="20" autocomplete="off" spellcheck="false" pattern="[A-Za-z0-9_]{2,20}"
                               value="<?= h($form['patient_id']) ?>" placeholder="Contoh: RSUD_001…">
                        <p class="field-hint">Huruf, angka, garis bawah. Tidak boleh sama dengan pasien dataset (559, 563, …).</p>
                    </div>
                    <div class="field">
                        <label class="field-label" for="imp-file">File CSV</label>
                        <input class="input" id="imp-file" name="file" type="file" accept=".csv,text/csv" required>
                        <p class="field-hint">Maks. 5 MB / <?= number_format(IMPORT_MAX_ROWS, 0, ',', '.') ?> baris. Pemisah koma atau titik koma.</p>
                    </div>
                    <div class="field">
                        <label class="field-label" for="imp-weight">Berat badan <span class="field-required">opsional</span></label>
                        <div class="input-with-suffix">
                            <input class="input" id="imp-weight" name="weight" inputmode="decimal" value="<?= h($form['weight']) ?>" placeholder="Contoh: 65…" autocomplete="off">
                            <span class="input-suffix">kg</span>
                        </div>
                    </div>
                    <div class="field">
                        <label class="field-label" for="imp-insulin">Jenis insulin <span class="field-required">opsional</span></label>
                        <input class="input" id="imp-insulin" name="insulin_type" maxlength="40" value="<?= h($form['insulin_type']) ?>" placeholder="Contoh: Novorapid…" autocomplete="off">
                    </div>
                </div>
                <label class="check-row">
                    <input type="checkbox" name="overwrite" value="1" <?= $form['overwrite'] ? 'checked' : '' ?>>
                    Timpa data lama bila ID pasien hasil impor sudah ada
                </label>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <button type="submit" name="action" value="preview" class="btn btn-secondary"><?= icon('eye', 15) ?> Pratinjau</button>
                    <button type="submit" name="action" value="import" class="btn btn-primary"><?= icon('download', 15) ?> Impor</button>
                </div>
            </form>
        </div>
    </section>

    <section class="panel panel--muted" aria-labelledby="import-format-title">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="import-format-title">Format tabel</h2>
                <p class="panel-sub">Satu baris = satu pembacaan, idealnya tiap 5 menit (CGM).</p>
            </div>
        </div>
        <div class="panel-body">
            <div class="table-wrap">
                <table class="table table--compact">
                    <thead><tr><th scope="col">Kolom</th><th scope="col">Wajib</th><th scope="col">Contoh</th></tr></thead>
                    <tbody>
                        <tr><td><code>waktu</code></td><td>Ya</td><td>2026-12-09 07:05</td></tr>
                        <tr><td><code>glukosa</code></td><td>Ya</td><td>126 (mg/dL)</td></tr>
                        <tr><td><code>karbohidrat</code></td><td>Tidak</td><td>45 (gram)</td></tr>
                        <tr><td><code>bolus</code></td><td>Tidak</td><td>4,5 (unit)</td></tr>
                        <tr><td><code>basal</code></td><td>Tidak</td><td>0,8 (unit/jam)</td></tr>
                        <tr><td><code>detak_jantung</code></td><td>Tidak</td><td>78 (bpm)</td></tr>
                        <tr><td><code>langkah</code></td><td>Tidak</td><td>120</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="field-hint" style="margin-top:10px;">Format waktu yang diterima: <code>YYYY-MM-DD HH:MM</code>, <code>DD/MM/YYYY HH:MM</code>, atau <code>DD-MM-YYYY HH:MM:SS</code>.
                Nama kolom bahasa Inggris (timestamp, glucose, carbs, …) juga dikenali. Minimal 4 jam data agar bisa diprediksi.</p>
        </div>
    </section>
</div>

<?php if ($parse): ?>
<section class="panel" style="margin-top:18px;" aria-labelledby="import-preview-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="import-preview-title">Pratinjau — <?= h($form['patient_id']) ?></h2>
            <p class="panel-sub">Kolom terbaca: <?= h(implode(', ', array_map(static fn ($c) => $labels[$c] ?? $c, $parse['columns']))) ?: '—' ?></p>
        </div>
        <?php if (!$parse['errors']): ?>
            <?= status_badge('normal', 'Siap diimpor', true) ?>
        <?php else: ?>
            <?= status_badge('danger', 'Perlu diperbaiki', true) ?>
        <?php endif; ?>
    </div>
    <div class="panel-body">
        <?php foreach ($parse['errors'] as $err): ?>
        <div class="notice notice--danger" style="margin-bottom:8px;"><?= icon('alert', 16) ?><div><p><?= h($err) ?></p></div></div>
        <?php endforeach; ?>
        <?php foreach ($parse['warnings'] as $warn): ?>
        <div class="notice notice--warning" style="margin-bottom:8px;"><?= icon('info', 16) ?><div><p><?= h($warn) ?></p></div></div>
        <?php endforeach; ?>

        <?php if ($parse['stats']): $s = $parse['stats']; ?>
        <section class="metrics" style="margin:12px 0;" aria-label="Ringkasan file">
            <div class="metric"><span class="metric-label">Baris valid</span><div class="metric-value"><?= number_format((int) $s['count'], 0, ',', '.') ?></div><span class="metric-foot">Interval median <?= h((string) $s['interval']) ?> menit</span></div>
            <div class="metric"><span class="metric-label">Rentang waktu</span><div class="metric-value"><?= h(number_format((float) $s['span_h'], 1, ',', '.')) ?><small>jam</small></div><span class="metric-foot"><?= h(format_ts($s['start'])) ?></span></div>
            <div class="metric"><span class="metric-label">Rata-rata glukosa</span><div class="metric-value"><?= h(format_glucose((float) $s['mean'])) ?><small>mg/dL</small></div><span class="metric-foot"><?= h(format_glucose((float) $s['min'])) ?>–<?= h(format_glucose((float) $s['max'])) ?> mg/dL</span></div>
            <div class="metric"><span class="metric-label">Celah &gt; 30 menit</span><div class="metric-value"><?= (int) $s['gaps'] ?></div><span class="metric-foot">Diisi interpolasi</span></div>
        </section>

        <div class="table-wrap">
            <table class="table table--compact">
                <thead><tr>
                    <?php foreach (array_keys($labels) as $col): if ($col !== 'ts' && $col !== 'glucose' && !in_array($col, $parse['columns'], true)) continue; ?>
                    <th scope="col"><?= h($labels[$col]) ?></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach (array_slice($parse['rows'], 0, 10) as $row): ?>
                    <tr>
                        <?php foreach (array_keys($labels) as $col): if ($col !== 'ts' && $col !== 'glucose' && !in_array($col, $parse['columns'], true)) continue; ?>
                        <td class="<?= $col === 'ts' ? '' : 'cell-num' ?>">
                            <?php if ($col === 'ts'): ?><?= h(format_ts($row['ts'])) ?>
                            <?php elseif ($col === 'glucose'): ?><?= h(format_glucose((float) $row['glucose'])) ?> <?= status_badge(glucose_status((float) $row['glucose'])['class'], glucose_status((float) $row['glucose'])['label'], true) ?>
                            <?php else: ?><?= $row[$col] === null ? '—' : h(rtrim(rtrim(number_format((float) $row[$col], 2, ',', '.'), '0'), ',')) ?>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="field-hint">Menampilkan 10 dari <?= number_format(count($parse['rows']), 0, ',', '.') ?> baris. File perlu diunggah ulang saat menekan Impor.</p>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<section class="panel" style="margin-top:18px;" aria-labelledby="import-list-title">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="import-list-title">Data hasil impor</h2>
            <p class="panel-sub">Pasien yang ditambahkan lewat impor. Pasien dataset OhioT1DM tidak dapat dihapus di sini.</p>
        </div>
    </div>
    <div class="panel-body">
        <?php if (isset($imports['error'])): ?>
            <?php ui_empty('Daftar belum dapat dimuat', (string) $imports['error'], '', 'alert'); ?>
        <?php elseif (!$importList): ?>
            <?php ui_empty('Belum ada data impor', 'Unduh template CSV, isi atau ganti datanya, lalu unggah di atas.', '', 'download'); ?>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table table--compact">
                <thead><tr><th scope="col">ID pasien</th><th scope="col">Baris</th><th scope="col">Rentang data</th><th scope="col">Diimpor</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                <?php foreach ($importList as $item): $ipid = (string) ($item['patient_id'] ?? ''); ?>
                    <tr>
                        <td><a href="/admin/patient.php?id=<?= rawurlencode($ipid) ?>"><strong><?= h($ipid) ?></strong></a></td>
                        <td class="cell-num"><?= number_format((int) ($item['rows'] ?? 0), 0, ',', '.') ?></td>
                        <td><?= h(format_ts($item['start'] ?? null)) ?> → <?= h(format_ts($item['end'] ?? null)) ?></td>
                        <td><?= h(format_iso_ts($item['imported_at'] ?? null)) ?></td>
                        <td style="text-align:right;white-space:nowrap;">
                            <a class="btn btn-secondary btn-sm" href="/predict.php?id=<?= rawurlencode($ipid) ?>"><?= icon('pulse', 13) ?> Prediksi</a>
                            <form method="post" action="/admin/import.php" style="display:inline;"
                                  onsubmit="return confirm('Hapus data impor pasien <?= h($ipid) ?>? Tindakan ini tidak dapat dibatalkan.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="patient_id" value="<?= h($ipid) ?>">
                                <button type="submit" class="btn btn-secondary btn-sm"><?= icon('close', 13) ?> Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php ui_end(); ?>
