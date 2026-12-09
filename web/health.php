<?php
/**
 * Health check untuk Railway: 200 hanya bila Apache/PHP DAN FastAPI siap,
 * sehingga trafik tidak dialihkan ke container baru sebelum model AI aktif.
 */

declare(strict_types=1);

require_once __DIR__ . '/api_client.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$status = api_status();
http_response_code($status['online'] ? 200 : 503);
echo json_encode([
    'web'          => 'ok',
    'api_online'   => $status['online'],
    'model_loaded' => $status['model_loaded'],
]);
