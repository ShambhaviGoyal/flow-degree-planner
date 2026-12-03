<?php
declare(strict_types=1);
require_once __DIR__ . '/../../features/advising-messages/http.php';
$session = advisingSession(['GET', 'POST', 'PUT']);
try {
    $pdo = connectCourseDatabase(); $actor = advisingActor($pdo, $session);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        advisingResponse(200, ['success' => true, 'csrfToken' => $session['advising_messages_csrf'],
            'messages' => advisingReadMessages($pdo, $actor, $_GET['thread_id'] ?? null)]);
    }
    $result = advisingWriteMessage($pdo, $actor, $_SERVER['REQUEST_METHOD'] === 'POST' ? 'send' : 'edit', advisingJson());
    advisingResponse($result['status'], ['success' => true, 'message' => $result['message']]);
} catch (Throwable $error) { advisingFailure($error); }
