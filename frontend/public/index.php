<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && !in_array($path, ['/', '/index.php'], true)) {
    http_response_code(404);
    exit('Página inexistente.');
}
$today = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m-d');
require dirname(__DIR__) . '/templates/dashboard.php';
