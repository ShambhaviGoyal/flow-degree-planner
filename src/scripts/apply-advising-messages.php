<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../backend/features/courses/course_catalog.php';
require_once __DIR__ . '/../backend/features/advising-messages/schema.php';
$options = getopt('', ['apply']);
try {
    echo json_encode(applyAdvisingMessageSchema(connectCourseDatabase(), isset($options['apply']),
        __DIR__ . '/../database/migrations/057_advising_messages.sql'), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) { fwrite(STDERR, 'Messaging schema update stopped: ' . $error->getMessage() . PHP_EOL); exit(1); }
