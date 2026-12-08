<?php
/**
 * Klien HTTP untuk FastAPI GLUCAST.
 * Semua panggilan dilakukan dari server PHP, bukan dari browser, sehingga
 * cookie sesi & pembatasan peran tetap berlaku.
 */

declare(strict_types=1);

define('API_BASE', rtrim(getenv('GLUCAST_API_BASE') ?: 'http://127.0.0.1:8000', '/'));
define('API_TIMEOUT', 5);
define('API_CONNECT_TIMEOUT', 2);

function api_request(string $method, string $endpoint, ?array $payload = null, ?float $timeout = null): array
{
    $ch = curl_init(API_BASE . $endpoint);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout ?? API_TIMEOUT,
        CURLOPT_CONNECTTIMEOUT => API_CONNECT_TIMEOUT,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ];
    if ($method === 'POST') {
        $options[CURLOPT_POST]       = true;
        $options[CURLOPT_POSTFIELDS] = json_encode($payload ?? [], JSON_UNESCAPED_UNICODE);
        $options[CURLOPT_HTTPHEADER] = ['Content-Type: application/json', 'Accept: application/json'];
    }
    curl_setopt_array($ch, $options);

    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err    = curl_error($ch);
    curl_close($ch);

    if ($err) {
        return ['error' => 'Tidak dapat terhubung ke server AI. Pastikan server FastAPI berjalan.'];
    }

    $decoded = json_decode((string) $body, true);
    if (!is_array($decoded)) {
        return ['error' => 'Respons tidak valid dari server AI.'];
    }
    if ($status === 200) {
        return $decoded;
    }
    if ($status === 503) {
        return ['error' => $decoded['detail'] ?? 'Model AI belum siap.'];
    }
    if ($status === 422) {
        return ['error' => 'Data yang dikirim tidak sesuai format yang dibutuhkan model.'];
    }
    return ['error' => $decoded['detail'] ?? "Server AI mengembalikan error ($status)."];
}

function api_get(string $endpoint, ?float $timeout = null): array
{
    return api_request('GET', $endpoint, null, $timeout);
}

function api_post(string $endpoint, array $payload, ?float $timeout = null): array
{
    return api_request('POST', $endpoint, $payload, $timeout);
}

function api_status(): array
{
    $r = api_get('/');
    return [
        'online'       => !isset($r['error']),
        'model_loaded' => (bool) ($r['model_loaded'] ?? false),
        'model_version'=> $r['model_version'] ?? null,
        'model_error'  => $r['model_error'] ?? null,
        'lookback'     => $r['lookback'] ?? null,
        'error'        => $r['error'] ?? null,
    ];
}

function api_online(): bool
{
    return api_status()['online'];
}
