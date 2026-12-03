<?php
declare(strict_types=1);
require_once __DIR__ . '/messages.php';
require_once __DIR__ . '/../courses/course_catalog.php';
require_once __DIR__ . '/../auth/session_cookie.php';

function advisingResponse(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

function advisingSession(array $methods): array
{
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        advisingResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
    }
    if (session_status() !== PHP_SESSION_ACTIVE) { configureSessionCookie(); session_start(); }
    if (!isset($_SESSION['user_id'])) advisingResponse(401, ['success' => false, 'message' => 'Please log in to use advising messages.']);
    if (!in_array($_SESSION['role'] ?? '', ['student', 'advisor'], true)) {
        advisingResponse(403, ['success' => false, 'message' => 'Use a student or advisor account.']);
    }
    $_SESSION['advising_messages_csrf'] ??= bin2hex(random_bytes(32));
    if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT'], true)
        && !hash_equals($_SESSION['advising_messages_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        advisingResponse(403, ['success' => false, 'message' => 'Reload Messages before saving.']);
    }
    $session = $_SESSION; session_write_close();
    return $session;
}

function advisingJson(): array
{
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type !== 'application/json') throw new AdvisingMessageError(422, 'Send message information as JSON.');
    $raw = file_get_contents('php://input', false, null, 0, 32769);
    if ($raw === false || strlen($raw) > 32768) throw new AdvisingMessageError(422, 'Message request is too large.');
    try { $input = json_decode($raw, false, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new AdvisingMessageError(422, 'Send valid message information.'); }
    if (!$input instanceof stdClass) throw new AdvisingMessageError(422, 'Send a message object.');
    return (array)$input;
}

function advisingFailure(Throwable $error): never
{
    if ($error instanceof AdvisingMessageError) advisingResponse($error->status, ['success' => false, 'message' => $error->getMessage()]);
    // Do not expose message contents, tokens, database names, or SQL errors in logs or responses.
    error_log('Advising messages storage failure: ' . get_class($error));
    advisingResponse(503, ['success' => false, 'message' => 'Advising messages are temporarily unavailable. Please try again.']);
}
