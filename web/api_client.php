<?php
define('API_BASE', 'http://localhost:8000');
define('API_TIMEOUT', 10);

function api_get(string $endpoint): array {
    $ch = curl_init(API_BASE . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => API_TIMEOUT,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $body   = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err    = curl_error($ch);
    curl_close($ch);

    if ($err) return ['error' => 'Tidak dapat terhubung ke server AI. Pastikan FastAPI berjalan.'];
    if ($status !== 200) return ['error' => "Server AI error ($status)"];

    $data = json_decode($body, true);
    return $data ?? ['error' => 'Respons tidak valid dari server AI'];
}

function api_post(string $endpoint, array $payload): array {
    $ch = curl_init(API_BASE . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => API_TIMEOUT,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
    ]);
    $body   = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err    = curl_error($ch);
    curl_close($ch);

    if ($err) return ['error' => 'Tidak dapat terhubung ke server AI.'];
    if ($status !== 200) {
        $decoded = json_decode($body, true);
        return ['error' => $decoded['detail'] ?? "Server error ($status)"];
    }

    $data = json_decode($body, true);
    return $data ?? ['error' => 'Respons tidak valid'];
}

function risk_class(string $level): string {
    return match($level) {
        'NORMAL'        => 'normal',
        'HIPOGLIKEMIA',
        'HIPERGLIKEMIA' => 'warning',
        default         => 'danger',
    };
}

function risk_label(string $level): string {
    return match($level) {
        'NORMAL'        => 'Normal',
        'HIPOGLIKEMIA'  => 'Hipoglikemia',
        'HIPERGLIKEMIA' => 'Hiperglikemia',
        'KRITIS'        => 'Kritis',
        'KRITIS TINGGI' => 'Kritis Tinggi',
        default         => htmlspecialchars($level),
    };
}

function format_glucose(float $val): string {
    return number_format($val, 1);
}

function glucose_zone_class(float $val): string {
    if ($val < 70)  return 'danger';
    if ($val > 180) return 'warning';
    return 'normal';
}

function zone_color(string $zone_class): string {
    return match($zone_class) {
        'normal'  => 'green',
        'warning' => 'orange',
        default   => 'red',
    };
}

function glucose_pct_bar(float $val, float $min = 40, float $max = 400): float {
    return min(100, max(0, ($val - $min) / ($max - $min) * 100));
}

function api_status(): array {
    $r = api_get('/');
    return [
        'online'       => !isset($r['error']),
        'model_loaded' => $r['model_loaded'] ?? false,
        'error'        => $r['error'] ?? null,
    ];
}
