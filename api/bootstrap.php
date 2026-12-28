<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../database/db.php';
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$allowedOrigins = [
    'http://localhost',
    'https://localhost',
    'http://127.0.0.1',
    'https://127.0.0.1',
];
if ($origin !== '' && in_array(rtrim($origin, '/'), $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . rtrim($origin, '/'));
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit();
}

function apiRespond(int $status, string $message, array $extra = []): void
{
    http_response_code($status);
    echo json_encode(
        array_merge([
            'success' => $status >= 200 && $status < 300,
            'message' => $message,
        ], $extra),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit();
}

function apiReadJson(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        apiRespond(400, 'Invalid JSON request body.');
    }
    return $decoded;
}

function apiBase64UrlEncode(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function apiBase64UrlDecode(string $value): ?string
{
    $padding = strlen($value) % 4;
    if ($padding === 2) {
        $value .= '==';
    } elseif ($padding === 3) {
        $value .= '=';
    } elseif ($padding === 1) {
        return null;
    }
    $decoded = base64_decode(strtr($value, '-_', '+/'), true);
    return $decoded === false ? null : $decoded;
}

function apiCreateToken(array $user, int $ttlSeconds = 3600): string
{
    $payload = apiBase64UrlEncode(json_encode([
        'sub' => (int) $user['id'],
        'role' => (string) $user['role'],
        'resident_id' => (string) ($user['resident_id'] ?? ''),
        'exp' => time() + $ttlSeconds,
    ], JSON_UNESCAPED_SLASHES));

    $signature = apiBase64UrlEncode(
        hash_hmac('sha256', $payload, ESERBISYO_API_SECRET, true)
    );
    return $payload . '.' . $signature;
}

function apiAuthenticate(): array
{
    $authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (stripos($authorization, 'Bearer ') === 0) {
        $token = trim(substr($authorization, 7));
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            apiRespond(401, 'Invalid or missing bearer token.');
        }

        $payloadJson = apiBase64UrlDecode($parts[0]);
        $signature = apiBase64UrlDecode($parts[1]);
        if ($payloadJson === null || $signature === null) {
            apiRespond(401, 'Invalid or missing bearer token.');
        }

        $expected = hash_hmac('sha256', $parts[0], ESERBISYO_API_SECRET, true);
        if (!hash_equals($expected, $signature)) {
            apiRespond(401, 'Invalid bearer token.');
        }

        $payload = json_decode($payloadJson, true);
        if (
            !is_array($payload)
            || empty($payload['sub'])
            || empty($payload['role'])
            || empty($payload['exp'])
            || (int) $payload['exp'] < time()
        ) {
            apiRespond(401, 'Bearer token has expired or is invalid.');
        }
        if (!in_array($payload['role'], ['admin', 'resident'], true)) {
            apiRespond(403, 'The authenticated role is not authorized.');
        }
        return [
            'id' => (int) $payload['sub'],
            'role' => (string) $payload['role'],
            'resident_id' => (string) ($payload['resident_id'] ?? ''),
        ];
    }

    if (!empty($_SESSION['user_id']) && in_array($_SESSION['role'] ?? '', ['admin', 'resident'], true)) {
        return [
            'id' => (int) $_SESSION['user_id'],
            'role' => (string) $_SESSION['role'],
            'resident_id' => (string) ($_SESSION['resident_id'] ?? ''),
        ];
    }

    apiRespond(401, 'Authentication required.');
}

function apiRequireRole(array $auth, array $roles): void
{
    if (!in_array($auth['role'], $roles, true)) {
        apiRespond(403, 'You are not authorized to perform this action.');
    }
}

set_exception_handler(static function (Throwable $error): void {
    error_log('E-Serbisyo API error: ' . $error->getMessage());
    apiRespond(500, 'An unexpected API error occurred. Please try again.');
});
