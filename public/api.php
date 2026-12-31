<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/exchanges.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        throw new RequestError('Use POST for exchange requests.', 405);
    }
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') {
        throw new RequestError('Expected a JSON request.', 415);
    }
    $raw = file_get_contents('php://input', length: 16385);
    if ($raw === false) {
        throw new RuntimeException('Could not read the request.');
    }
    if (strlen($raw) > 16384) {
        throw new RequestError('The exchange request is too large.', 413);
    }
    try {
        $input = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new RequestError('The request body is not valid JSON.', 400);
    }
    if (!$input instanceof stdClass) {
        throw new RequestError('Expected a JSON object.', 400);
    }
    $token = '';
    if (preg_match('/\ABearer ([a-f0-9.]+)\z/', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $parts)) {
        $token = $parts[1];
    }
    echo json_encode(exchangeRequest((array) $input, $token), JSON_THROW_ON_ERROR);
} catch (RequestError $error) {
    http_response_code($error->getCode());
    echo json_encode(['error' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Gift Net: ' . $error->getMessage());
    http_response_code(500);
    echo '{"error":"Gift Net could not complete this request. Please try again."}';
}
