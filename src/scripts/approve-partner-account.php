<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../backend/features/partner-auth/http.php';

if ($argc !== 4 || $argv[1] !== '--confirm-affiliation' ||
    !isset(PARTNER_SCHOOL_DOMAINS[$argv[2]]) || !filter_var($argv[3], FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage after manually confirming school affiliation:\n");
    fwrite(STDERR, "php src/scripts/approve-partner-account.php --confirm-affiliation SCHOOL_KEY SCHOOL_EMAIL\n");
    exit(2);
}

$school = $argv[2];
$email = strtolower(trim($argv[3]));
if (substr(strrchr($email, '@'), 1) !== PARTNER_SCHOOL_DOMAINS[$school]) {
    fwrite(STDERR, "The address does not belong to the selected school.\n");
    exit(2);
}
try {
    $query = connectCourseDatabase()->prepare('UPDATE partner_accounts SET affiliation_approved_at = ?
        WHERE school_key = ? AND school_email = ? AND backup_verified_at IS NOT NULL
        AND affiliation_approved_at IS NULL');
    $query->execute([time(), $school, $email]);
    if ($query->rowCount() !== 1) {
        fwrite(STDERR, "No unapproved account with a verified backup email matched.\n");
        exit(1);
    }
    echo "Partner account approved.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Approval failed: ' . get_class($error) . PHP_EOL);
    exit(1);
}
