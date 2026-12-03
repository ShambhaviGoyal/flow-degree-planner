<?php
// Legacy filesystem cleanup only; database content cascades on deletion.
// Server CLI only. Dry-run by default. Never call this via the web.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../backend/features/interest-groups/interest_groups.php';
$options = getopt('', ['apply', 'sweep-orphans']);
try {
    $pdo = connectCourseDatabase();
    echo json_encode(interestGroupRetryAttachmentCleanup($pdo, isset($options['sweep-orphans']), isset($options['apply'])), JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Cleanup unavailable. Verify the database migration and any pending legacy file storage.'.PHP_EOL); exit(1);
}
