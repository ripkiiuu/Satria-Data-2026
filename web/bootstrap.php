<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/lib/clinical.php';
require_once __DIR__ . '/lib/store.php';
require_once __DIR__ . '/lib/chart.php';
require_once __DIR__ . '/partials/ui.php';
require_once __DIR__ . '/partials/shap.php';

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'GLUCAST');
define('APP_TAGLINE', 'Prediksi gula darah & pemantauan');
define('ASSET_VERSION', '20261209e');

function nav_items(): array
{
    if (is_admin()) {
        return [
            'dashboard' => ['label' => 'Ringkasan', 'href' => '/admin/dashboard.php', 'icon' => 'grid', 'section' => 'Pemantauan'],
            'patients'  => ['label' => 'Pasien', 'href' => '/admin/patients.php', 'icon' => 'users', 'section' => 'Pemantauan'],
            'predict'   => ['label' => 'Prediksi & penjelasan', 'href' => '/predict.php', 'icon' => 'pulse', 'section' => 'Analisis'],
            'model'     => ['label' => 'Model & data', 'href' => '/admin/model.php', 'icon' => 'cpu', 'section' => 'Analisis'],
            'import'    => ['label' => 'Impor data', 'href' => '/admin/import.php', 'icon' => 'download', 'section' => 'Analisis'],
            'about'     => ['label' => 'Tentang sistem', 'href' => '/about.php', 'icon' => 'info', 'section' => 'Lainnya'],
        ];
    }
    return [
        'dashboard' => ['label' => 'Ringkasan saya', 'href' => '/patient/dashboard.php', 'icon' => 'grid', 'section' => 'Ruang pasien'],
        'predict'   => ['label' => 'Prediksi baru', 'href' => '/predict.php', 'icon' => 'pulse', 'section' => 'Ruang pasien'],
        'history'   => ['label' => 'Riwayat prediksi', 'href' => '/patient/history.php', 'icon' => 'clock', 'section' => 'Ruang pasien'],
        'about'     => ['label' => 'Tentang sistem', 'href' => '/about.php', 'icon' => 'info', 'section' => 'Lainnya'],
    ];
}

function patient_detail_url(string $patientId): string
{
    if (is_admin()) {
        return '/admin/patient.php?id=' . rawurlencode($patientId);
    }
    return '/patient/dashboard.php';
}

/** URL halaman prediksi untuk pasien tertentu. */
function predict_url(?string $patientId = null): string
{
    if (is_admin() && $patientId !== null) {
        return '/predict.php?id=' . rawurlencode($patientId);
    }
    return '/predict.php';
}

/** Ambil 48 langkah glukosa terakhir seorang pasien (dipakai untuk prediksi/SHAP). */
function patient_window(string $patientId, string $split = 'testing', int $limit = 48): array
{
    return api_get('/patient/' . rawurlencode($patientId) . '/glucose?split=' . $split . '&limit=' . $limit);
}

function api_error_message(array $response, string $fallback = 'Data tidak dapat dimuat.'): string
{
    return (string) ($response['error'] ?? $fallback);
}
