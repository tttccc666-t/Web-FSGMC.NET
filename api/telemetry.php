<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=10');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../src/TelemetryService.php';

try {
    echo json_encode(['ok' => true] + TelemetryService::getDashboardData(), JSON_UNESCAPED_UNICODE);
} catch (Throwable) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Telemetry unavailable'], JSON_UNESCAPED_UNICODE);
}
