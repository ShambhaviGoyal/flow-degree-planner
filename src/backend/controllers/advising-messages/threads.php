<?php
declare(strict_types=1);
require_once __DIR__ . '/../../features/advising-messages/http.php';
$session = advisingSession(['GET']);
try {
    $pdo = connectCourseDatabase(); $actor = advisingActor($pdo, $session);
    advisingResponse(200, ['success' => true, 'threads' => advisingThreads($pdo, $actor)]);
} catch (Throwable $error) { advisingFailure($error); }
