<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../backend/features/partner-curriculum/import_review.php';

try {
    $manifest = loadPartnerReviewManifest(__DIR__.'/../database/seed/partner-schools/curriculum-review-2026.json');
    if ($argc === 1) {
        foreach ($manifest as $school=>$item) {
            echo $school, ': ', count($item['courses']), " unverified course drafts\n";
        }
        echo "Dry run. No database connection was opened.\n";
        exit;
    }
    if ($argc !== 2 || $argv[1] !== '--apply') throw new InvalidArgumentException('Use no options for review or --apply to import drafts.');
    require_once __DIR__.'/../backend/features/courses/course_catalog.php';
    echo json_encode(importPartnerReview(connectCourseDatabase(), $manifest), JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Partner review import failed: ' . get_class($error) . PHP_EOL);
    exit(1);
}
