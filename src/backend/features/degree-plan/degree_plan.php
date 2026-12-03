<?php
require_once __DIR__.'/../validation/policy.php';
require_once __DIR__ . '/../courses/student_catalog.php';

class DegreePlanConflictException extends RuntimeException {}
class DegreePlanNotFoundException extends RuntimeException {}
class DegreePlanGradeLockedException extends RuntimeException {}

function degreePlanCsrfValid(array $session, string $token): bool
{
    return isset($session['degree_plan_csrf']) && is_string($session['degree_plan_csrf'])
        && $token !== '' && hash_equals($session['degree_plan_csrf'], $token);
}

function validateDegreePlanEntry(array $input, ?array $saved = null, bool $validateDates = true): array
{
    $courseId = parseStudentCourseId($input['courseId'] ?? null);
    $term = $input['term'] ?? null;
    $year = $input['year'] ?? null;
    $status = $input['status'] ?? null;
    if ($courseId === null) throw new InvalidArgumentException('Select a valid course.');
    if (!in_array($term, ['Winter', 'Spring', 'Summer', 'Fall'], true)) {
        throw new InvalidArgumentException('Select a valid semester.');
    }
    if (!is_string($year) || !preg_match('/^[0-9]{4}$/D', $year) || (int)$year > 2200) {
        throw new InvalidArgumentException('Use a four-digit year no later than 2200; new years must be 2016 or later.');
    }
    if (!in_array($status, ['planned', 'in-progress', 'completed'], true)) {
        throw new InvalidArgumentException('Select a valid course status.');
    }
    if ($validateDates) flowTerm($term, $year, $status, $saved);
    // Grades are student-reported and only apply to previously completed courses.
    $grade = $input['grade'] ?? null;
    if ($grade !== null && !is_string($grade)) {
        throw new InvalidArgumentException('Select a valid grade.');
    }
    $grade = is_string($grade) ? strtoupper(trim($grade)) : '';
    $validGrades = ['A+', 'A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-',
        'D+', 'D', 'D-', 'F', 'P', 'S', 'U', 'W', 'I'];
    if ($grade !== '' && !in_array($grade, $validGrades, true)) {
        throw new InvalidArgumentException('Select a valid grade.');
    }
    if ($status === 'completed' && $grade === '') throw new InvalidArgumentException('A final grade is required for completed courses.');
    if ($status !== 'completed' && $grade !== '') {
        throw new InvalidArgumentException('A grade can only be saved for a completed course.');
    }
    $comments = $input['comments'] ?? '';
    if (!is_string($comments)) {
        throw new InvalidArgumentException('Comments must be text.');
    }
    $comments = trim($comments);
    $commentLength = mb_check_encoding($comments,'UTF-8') ? mb_strlen($comments,'UTF-8') : false;
    if ($commentLength === false || $commentLength > 2000) {
        throw new InvalidArgumentException('Comments must be at most 2000 characters.');
    }
    return [$courseId, $term, (int)$year, $status, $grade === '' ? null : $grade, $comments];
}

function degreePlanEntryExists(PDO $pdo, int $studentId, int $courseId): bool
{
    $statement = $pdo->prepare('SELECT 1 FROM student_degree_plan WHERE student_id = ? AND course_id = ?');
    $statement->execute([$studentId, $courseId]);
    return $statement->fetchColumn() !== false;
}

function listDegreePlan(PDO $pdo, int $studentId): array
{
    $statement = $pdo->prepare("SELECT c.*, p.term, p.year, p.status, p.grade, p.comments, f.credits AS finalized_credits FROM student_degree_plan p
        JOIN courses c ON c.course_id = p.course_id
        LEFT JOIN advisor_final_grades f ON f.student_id = p.student_id AND f.course_id = p.course_id
        WHERE p.student_id = ?
        ORDER BY p.year, CASE p.term WHEN 'Winter' THEN 1 WHEN 'Spring' THEN 2 WHEN 'Summer' THEN 3 ELSE 4 END, c.course_code");
    $statement->execute([$studentId]);
    return array_map(function ($row) {
        $locked = $row['finalized_credits'] !== null;
        if ($locked) $row['credits'] = $row['finalized_credits'];
        return array_merge(formatCourse($row), ['gradeLocked' => $locked], ['term' => $row['term'], 'year' => (int)$row['year'], 'status' => $row['status'], 'grade' => $row['grade'], 'comments' => $row['comments'] ?? '']);
    }, $statement->fetchAll(PDO::FETCH_ASSOC));
}

/** Explicit plan edits take ownership away from automatic requirement cleanup.
 * Older deployments without migration 058 continue to support ordinary plan edits.
 */
function releaseRequirementPlanOwnership(PDO $pdo, int $studentId, int $courseId): void
{
    try {
        $q = $pdo->prepare('DELETE FROM student_requirement_plan_sources WHERE student_id=? AND course_id=?');
        $q->execute([$studentId, $courseId]);
    } catch (PDOException $error) {
        if ($error->getCode() !== '42S02' && !str_contains($error->getMessage(), 'no such table: student_requirement_plan_sources')) throw $error;
    }
}

function saveDegreePlanEntry(PDO $pdo, int $studentId, array $entry, bool $update): void
{
    [$courseId, $term, $year, $status, $grade, $comments] = array_pad($entry, 6, null);
    if (!$update) flowTerm($term, $year, $status);
    if (!studentCourseExists($pdo, $courseId)) throw new StudentCourseNotFoundException();
    if ($update) {
        if (!degreePlanEntryExists($pdo, $studentId, $courseId)) throw new DegreePlanNotFoundException();
        changeUnlockedDegreePlanEntry($pdo, $studentId, $courseId, function () use ($pdo, $term, $year, $status, $grade, $comments, $studentId, $courseId) {
            $old = flowSavedPlan($pdo,$studentId,$courseId);
            flowTerm($term,$year,$status,$old);
            $statement = $pdo->prepare('UPDATE student_degree_plan SET term = ?, year = ?, status = ?, grade = ?, comments = ? WHERE student_id = ? AND course_id = ?');
            $statement->execute([$term, $year, $status, $grade, $comments, $studentId, $courseId]);
            releaseRequirementPlanOwnership($pdo, $studentId, (int)$courseId);
        });
        return;
    }
    try {
        $statement = $pdo->prepare('INSERT INTO student_degree_plan (student_id, course_id, term, year, status, grade, comments) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$studentId, $courseId, $term, $year, $status, $grade, $comments]);
        releaseRequirementPlanOwnership($pdo, $studentId, (int)$courseId);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            if (degreePlanEntryExists($pdo, $studentId, $courseId)) throw new DegreePlanConflictException();
            if (!studentCourseExists($pdo, $courseId)) throw new StudentCourseNotFoundException();
        }
        throw $error;
    }
}

/** Serialize student edits and advisor finalization on the same plan row. */
function changeUnlockedDegreePlanEntry(PDO $pdo, int $studentId, int $courseId, callable $change): void
{
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) $pdo->beginTransaction();
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    try {
        $entry = $pdo->prepare('SELECT 1 FROM student_degree_plan WHERE student_id = ? AND course_id = ?' . $lock);
        $entry->execute([$studentId, $courseId]);
        if (!$entry->fetchColumn()) throw new DegreePlanNotFoundException();
        $final = $pdo->prepare('SELECT 1 FROM advisor_final_grades WHERE student_id = ? AND course_id = ?' . $lock);
        $final->execute([$studentId, $courseId]);
        if ($final->fetchColumn()) {
            throw new DegreePlanGradeLockedException('This course has a final grade recorded by your advisor.');
        }
        $change();
        if ($ownTransaction) $pdo->commit();
    } catch (Throwable $error) {
        if ($ownTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function removeDegreePlanEntry(PDO $pdo, int $studentId, int $courseId): void
{
    changeUnlockedDegreePlanEntry($pdo, $studentId, $courseId, function () use ($pdo, $studentId, $courseId) {
        $statement = $pdo->prepare('DELETE FROM student_degree_plan WHERE student_id = ? AND course_id = ?');
        $statement->execute([$studentId, $courseId]);
        releaseRequirementPlanOwnership($pdo, $studentId, $courseId);
    });
}

/** Resolve the baseline only inside the authenticated student's plan. */
function flowSavedPlan(PDO $pdo, int $studentId, int $courseId): ?array {
    $q=$pdo->prepare('SELECT term,year,status FROM student_degree_plan WHERE student_id=? AND course_id=?');
    $q->execute([$studentId,$courseId]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
