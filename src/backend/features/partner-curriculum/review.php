<?php
declare(strict_types=1);
require_once __DIR__.'/../validation/policy.php';

/** Save a school-owned draft; publishing to the degree audit is a separate operation. */
function savePartnerCourseReview(PDO $pdo, array $account, int $catalogYear, string $code, array $input): void
{
    $school = $account['school_key'] ?? null;
    if (!in_array($school, ['buffalo-state', 'stony-brook', 'binghamton'], true) ||
        ($account['role'] ?? null) !== 'advisor' ||
        empty($account['backup_verified_at']) || empty($account['affiliation_approved_at'])) {
        throw new DomainException('An approved school advisor is required.');
    }
    $title = $input['title'] ?? null;
    $credits = $input['credits'] ?? null;
    $year = $input['suggestedYear'] ?? null;
    $semester = $input['suggestedSemester'] ?? null;
    $note = $input['note'] ?? '';
    $revision = $input['revision'] ?? null;
    $prior=$pdo->prepare('SELECT catalog_year FROM partner_curriculum_review WHERE school_key=? AND catalog_year=? AND course_code=?');
    $prior->execute([$school,$catalogYear,$code]);
    $savedYear=$prior->fetchColumn();
    flowYear($catalogYear, 'Catalog year', $savedYear===false ? null : $savedYear);
    if ($catalogYear > 2199 || !preg_match('/\A[A-Z]{2,5} [0-9]{3}[A-Z]?\z/', $code) ||
        !is_int($revision) || $revision < 0 ||
        ($title !== null && (!is_string($title) || trim($title) === '' || mb_strlen($title) > 255)) ||
        ($credits !== null && ((!is_int($credits) && !is_float($credits)) || !is_finite($credits) || $credits < 0 || $credits > 999.99)) ||
        !is_string($note) || mb_strlen($note) > 1000 ||
        (($year !== null || $semester !== null) &&
            (!is_int($year) || $year < 1 || $year > 4 || !in_array($semester, ['Fall', 'Spring'], true)))) {
        throw new InvalidArgumentException('Enter valid course review information.');
    }
    $query = $pdo->prepare('UPDATE partner_curriculum_review
        SET title = ?, credits = ?, suggested_year = ?, suggested_semester = ?, note = ?,
            verification_status = ?, revision = revision + 1
        WHERE school_key = ? AND catalog_year = ? AND course_code = ? AND revision = ?');
    $query->execute([$title, $credits, $year, $semester, $note, 'unverified',
        $school, $catalogYear, $code, $revision]);
    if ($query->rowCount() !== 1) {
        throw new RuntimeException('Draft not found or changed. Reload before saving.');
    }
}
