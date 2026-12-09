<?php
/**
 * Aturan klinis, format, dan lapisan rekomendasi.
 * Ambang batas diselaraskan dengan api.py (classify_risk) dan tidak diubah
 * di sisi tampilan.
 */

declare(strict_types=1);

const THRESHOLD_CRITICAL_LOW  = 54;
const THRESHOLD_LOW           = 70;
const THRESHOLD_NORMAL_HIGH   = 180;
const THRESHOLD_HIGH_CRITICAL = 250;

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path): string
{
    return $path;
}

function format_glucose(?float $value, int $decimals = 0): string
{
    if ($value === null) {
        return '—';
    }
    return number_format($value, $decimals, ',', '.');
}

/** Status dari nilai glukosa (mg/dL). */
function glucose_status(float $value): array
{
    if ($value < THRESHOLD_CRITICAL_LOW) {
        return ['key' => 'critical-low', 'class' => 'danger', 'label' => 'Kritis rendah', 'criteria' => '< 54 mg/dL', 'mark' => '↓'];
    }
    if ($value < THRESHOLD_LOW) {
        return ['key' => 'low', 'class' => 'warning', 'label' => 'Hipoglikemia', 'criteria' => '54–69 mg/dL', 'mark' => '↓'];
    }
    if ($value <= THRESHOLD_NORMAL_HIGH) {
        return ['key' => 'normal', 'class' => 'normal', 'label' => 'Normal', 'criteria' => '70–180 mg/dL', 'mark' => '●'];
    }
    if ($value <= THRESHOLD_HIGH_CRITICAL) {
        return ['key' => 'high', 'class' => 'warning', 'label' => 'Hiperglikemia', 'criteria' => '181–250 mg/dL', 'mark' => '↑'];
    }
    return ['key' => 'critical-high', 'class' => 'danger', 'label' => 'Kritis tinggi', 'criteria' => '> 250 mg/dL', 'mark' => '↑'];
}

/** Meta status dari level risk FastAPI (NORMAL / HIPOGLIKEMIA / ...). */
function risk_meta(?string $level): array
{
    $map = [
        'NORMAL'        => ['class' => 'normal', 'label' => 'Normal', 'criteria' => '70–180 mg/dL'],
        'HIPOGLIKEMIA'  => ['class' => 'warning', 'label' => 'Hipoglikemia', 'criteria' => '54–69 mg/dL'],
        'HIPERGLIKEMIA' => ['class' => 'warning', 'label' => 'Hiperglikemia', 'criteria' => '181–250 mg/dL'],
        'KRITIS'        => ['class' => 'danger', 'label' => 'Kritis rendah', 'criteria' => '< 54 mg/dL'],
        'KRITIS TINGGI' => ['class' => 'danger', 'label' => 'Kritis tinggi', 'criteria' => '> 250 mg/dL'],
    ];
    return $map[$level ?? ''] ?? ['class' => 'neutral', 'label' => 'Tidak diketahui', 'criteria' => '—'];
}

function status_class(float $value): string
{
    return glucose_status($value)['class'];
}

function risk_class(?string $level): string
{
    return risk_meta($level)['class'];
}

function status_badge(string $class, string $label, bool $small = false): string
{
    return '<span class="status status--' . h($class) . ($small ? ' status--sm' : '') . '">'
        . '<span class="status-dot" aria-hidden="true"></span>'
        . h($label)
        . '</span>';
}

/** Badge status dari nilai glukosa. */
function glucose_badge(float $value, bool $small = false): string
{
    $s = glucose_status($value);
    return status_badge($s['class'], $s['label'], $small);
}

/** Badge status dari level API. */
function risk_badge(?string $level, bool $small = false): string
{
    $s = risk_meta($level);
    return status_badge($s['class'], $s['label'], $small);
}

/* ── Timestamp ─────────────────────────────────────────────────────────── */

function parse_dataset_ts(?string $ts): ?DateTimeImmutable
{
    if (!$ts) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('d-m-Y H:i:s', $ts);
    return $dt instanceof DateTimeImmutable ? $dt : null;
}

function ts_plus_minutes(?string $ts, int $minutes): ?string
{
    $dt = parse_dataset_ts($ts);
    return $dt ? $dt->modify("+{$minutes} minutes")->format('d-m-Y H:i:s') : null;
}

function format_ts(?string $ts, bool $withSeconds = false): string
{
    $dt = parse_dataset_ts($ts);
    if (!$dt) {
        return '—';
    }
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $dt->format('d') . ' ' . $bulan[(int) $dt->format('n') - 1] . ' ' . $dt->format('Y')
        . ', ' . $dt->format('H:i') . ($withSeconds ? ':' . $dt->format('s') : '');
}

function format_time(?string $ts): string
{
    $dt = parse_dataset_ts($ts);
    return $dt ? $dt->format('H:i') : '—';
}

function iso_ts(?string $ts): ?string
{
    $dt = parse_dataset_ts($ts);
    return $dt ? $dt->format('c') : null;
}

function format_iso_ts(?string $iso): string
{
    if (!$iso) {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($iso);
        return format_iso_dt($dt);
    } catch (Throwable) {
        return '—';
    }
}

function format_iso_dt(DateTimeImmutable $dt): string
{
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $dt->format('d') . ' ' . $bulan[(int) $dt->format('n') - 1] . ' ' . $dt->format('Y')
        . ', ' . $dt->format('H:i');
}

function glucose_gauge_pct(float $value): float
{
    return max(0, min(100, ($value - 40) / (400 - 40) * 100));
}

function relative_time(?string $iso): string
{
    if (!$iso) {
        return '—';
    }
    try {
        $then = new DateTimeImmutable($iso);
        $now  = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $then = $then->setTimezone(new DateTimeZone('UTC'));
        $diff = $now->getTimestamp() - $then->getTimestamp();
    } catch (Throwable) {
        return '—';
    }
    if ($diff < 60) {
        return 'baru saja';
    }
    if ($diff < 3600) {
        return intdiv($diff, 60) . ' menit lalu';
    }
    if ($diff < 86400) {
        return intdiv($diff, 3600) . ' jam lalu';
    }
    return intdiv($diff, 86400) . ' hari lalu';
}

/* ── Kualitas data ─────────────────────────────────────────────────────── */

/**
 * @param float[] $window 48 langkah glukosa terakhir
 * @param string[] $apiWarnings peringatan dari backend
 * @return array<int, array{tone:string, title:string, detail:string}>
 */
function data_quality_notes(array $window, array $apiWarnings = []): array
{
    $notes = [];
    if (count($window) < 48) {
        $notes[] = ['tone' => 'danger', 'title' => 'Riwayat tidak lengkap', 'detail' => 'Model membutuhkan 48 langkah data (4 jam).'];

        return $notes;
    }
    $min = min($window);
    $max = max($window);
    $mean = array_sum($window) / count($window);
    $sd = sqrt(array_sum(array_map(static fn ($v) => ($v - $mean) ** 2, $window)) / count($window));

    if ($min < 40 || $max > 400) {
        $notes[] = ['tone' => 'warning', 'title' => 'Di luar rentang kalibrasi',
            'detail' => 'Sebagian nilai berada di luar 40–400 mg/dL, batas data latih scaler. Prediksi kurang dapat diandalkan.'];
    }
    if ($sd < 1.0) {
        $notes[] = ['tone' => 'warning', 'title' => 'Riwayat hampir datar',
            'detail' => 'Variasi pembacaan < 1 mg/dL. Pola tren sulit dikenali model.'];
    }
    $maxJump = 0.0;
    for ($i = 1; $i < count($window); $i++) {
        $maxJump = max($maxJump, abs($window[$i] - $window[$i - 1]));
    }
    if ($maxJump > 40) {
        $notes[] = ['tone' => 'warning', 'title' => 'Lonjakan besar antar pembacaan',
            'detail' => 'Selisih ' . format_glucose($maxJump) . ' mg/dL dalam 5 menit. Periksa kemungkinan artefak sensor.'];
    }
    foreach ($apiWarnings as $w) {
        $exists = array_filter($notes, static fn ($n) => $n['detail'] === $w);
        if (!$exists) {
            $notes[] = ['tone' => 'warning', 'title' => 'Catatan model', 'detail' => $w];
        }
    }
    return $notes;
}

/* ── Rekomendasi ───────────────────────────────────────────────────────── */

/**
 * Rekomendasi konservatif berbasis aturan. Tidak memberi dosis obat/insulin,
 * dan tidak menyatakan sebab-akibat dari SHAP.
 *
 * @return array<int, array{tone:string, title:string, body:string}>
 */
function build_recommendations(array $record, string $audience = 'patient'): array
{
    $pred     = (float) ($record['predicted_mgdl'] ?? 0);
    $level    = (string) ($record['risk_level'] ?? '');
    $status   = risk_meta($level);
    $patient  = $audience === 'patient';
    $recs     = [];

    if ($level === 'KRITIS') {
        $recs[] = [
            'tone'  => 'danger',
            'title' => 'Prediksi di area kritis rendah',
            'body'  => $patient
                ? 'Prediksi 30 menit mendatang berada di bawah 54 mg/dL. Periksa gula darah aktual sekarang dan ikuti protokol penanganan hipoglikemia yang sudah ditetapkan tim medis Anda. Jika Anda mengalami kebingungan, lemas berat, atau tidak mampu menelan, ini keadaan darurat — minta bantuan segera.'
                : 'Prediksi berada pada rentang kritis rendah. Prioritaskan verifikasi pengukuran aktual dan tinjau kesiapan protokol hipoglikemia pasien. Satu prediksi model bukan diagnosis.',
        ];
    } elseif ($level === 'HIPOGLIKEMIA') {
        $recs[] = [
            'tone'  => 'warning',
            'title' => 'Waspadai gula darah rendah',
            'body'  => $patient
                ? 'Prediksi menunjukkan gula darah rendah (54–69 mg/dL) dalam 30 menit. Lakukan pemeriksaan glukometer dan ikuti rencana perawatan yang sudah Anda sepakati dengan dokter. Catat gejala yang Anda rasakan.'
                : 'Prediksi berada di rentang hipoglikemia. Verifikasi dengan pengukuran aktual dan tinjau gejala serta rencana penanganan pasien.',
        ];
    } elseif ($level === 'KRITIS TINGGI') {
        $recs[] = [
            'tone'  => 'danger',
            'title' => 'Prediksi sangat tinggi',
            'body'  => $patient
                ? 'Prediksi berada di atas 250 mg/dL. Periksa gula darah aktual dan ikuti rencana pemantauan Anda. Jika nilai tinggi menetap, disertai mual/muntah atau gejala lain, hubungi tenaga medis. Sistem ini tidak menentukan dosis insulin.'
                : 'Prediksi di atas 250 mg/dL. Perlu verifikasi segera dan penilaian klinis. Sistem tidak memberi rekomendasi dosis.',
        ];
    } elseif ($level === 'HIPERGLIKEMIA') {
        $recs[] = [
            'tone'  => 'warning',
            'title' => 'Prediksi di atas rentang target',
            'body'  => $patient
                ? 'Prediksi berada di 181–250 mg/dL. Lanjutkan pemantauan sesuai rencana, periksa gula darah aktual, dan catat asupan serta aktivitas. Hubungi tenaga medis bila nilai tinggi berulang.'
                : 'Prediksi di atas target. Tinjau bersama tren pengukuran aktual, asupan, dan aktivitas pasien.',
        ];
    } else {
        $recs[] = [
            'tone'  => 'normal',
            'title' => 'Prediksi dalam rentang target',
            'body'  => $patient
                ? 'Prediksi 30 menit mendatang berada dalam rentang 70–180 mg/dL. Tetap jalankan rutinitas pemantauan Anda. Prediksi dapat berubah bila ada makanan, aktivitas, atau kondisi tubuh yang berbeda.'
                : 'Prediksi berada dalam rentang target. Tetap verifikasi dengan pengukuran aktual pada interval yang berlaku.',
        ];
    }

    // Selalu tampilkan batasan: prediksi bukan pengukuran.
    $recs[] = [
        'tone'  => 'neutral',
        'title' => 'Konfirmasi dengan pengukuran',
        'body'  => $patient
            ? 'Nilai ini adalah prediksi model, bukan hasil pengukuran. Selalu gunakan glukometer atau CGM Anda untuk keputusan perawatan, dan jangan mengubah pengobatan hanya berdasarkan prediksi.'
            : 'Nilai prediksi tidak menggantikan pengukuran. Keputusan klinis harus mempertimbangkan pengukuran aktual, riwayat, dan konteks pasien.',
    ];

    $recs[] = [
        'tone'  => 'neutral',
        'title' => 'Tentang faktor kontribusi',
        'body'  => $patient
            ? 'Faktor pada bagian penjelasan menunjukkan pola yang diperhatikan model, bukan bukti bahwa faktor tersebut menyebabkan perubahan gula darah Anda.'
            : 'Atribusi SHAP menjelaskan perilaku model pada prediksi ini, bukan kausalitas klinis.',
    ];

    if (!empty($record['warnings'])) {
        $recs[] = [
            'tone'  => 'warning',
            'title' => 'Perhatikan kualitas data',
            'body'  => 'Terdapat catatan kualitas data pada input ini. Baca bagian "Kualitas data" sebelum menafsirkan hasil.',
        ];
    }

    return $recs;
}

/* ── Sparkline (data nyata) ────────────────────────────────────────────── */

function sparkline_svg(array $values, string $class = 'spark', int $width = 104, int $height = 28): string
{
    $values = array_values(array_filter($values, static fn ($v) => $v !== null));
    if (count($values) < 2) {
        return '<span class="spark spark--empty" aria-hidden="true"></span>';
    }
    $min = min($values);
    $max = max($values);
    $range = max(1.0, $max - $min);
    $pad = 2.0;
    $step = ($width - $pad * 2) / (count($values) - 1);
    $points = [];
    foreach ($values as $i => $v) {
        $x = $pad + $i * $step;
        $y = $height - $pad - (($v - $min) / $range) * ($height - $pad * 2);
        $points[] = round($x, 1) . ',' . round($y, 1);
    }
    $last = end($values);
    $status = glucose_status((float) $last);
    return '<svg class="' . h($class) . ' spark--' . h($status['class']) . '" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" aria-label="Tren 24 pembacaan terakhir, terakhir ' . h(format_glucose((float) $last)) . ' mg/dL" preserveAspectRatio="none">'
        . '<polyline points="' . implode(' ', $points) . '" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';
}
