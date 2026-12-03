<?php
require_once __DIR__ . '/../degree-plan/degree_plan.php';

class AdvisorGradeAccessException extends RuntimeException {}

function advisorGradeStudents(PDO $pdo, int $advisorId): array
{
    $query = $pdo->prepare('SELECT s.student_id AS id, s.first_name, s.last_name
        FROM student_advisor_relationships a JOIN students s ON s.student_id = a.student_id
        WHERE a.advisor_user_id = ? ORDER BY s.last_name, s.first_name, s.student_id');
    $query->execute([$advisorId]);
    return array_map(fn(array $row) => [
        'id' => (int)$row['id'],
        'name' => $row['first_name'] . ' ' . $row['last_name'],
    ], $query->fetchAll(PDO::FETCH_ASSOC));
}

function requireGradeAdvisor(PDO $pdo, int $advisorId, int $studentId, string $lock = ''): void
{
    $query = $pdo->prepare('SELECT 1 FROM student_advisor_relationships WHERE student_id = ? AND advisor_user_id = ?' . $lock);
    $query->execute([$studentId, $advisorId]);
    if (!$query->fetchColumn()) throw new AdvisorGradeAccessException('Only the student’s current advisor can access their grades.');
}

function advisorGradeEntries(PDO $pdo, int $advisorId, int $studentId): array
{
    requireGradeAdvisor($pdo, $advisorId, $studentId);
    return array_map(
        fn(array $entry) => array_intersect_key($entry, array_flip(['id', 'courseCode', 'title', 'credits', 'term', 'year', 'status', 'grade', 'gradeLocked'])),
        array_values(array_filter(listDegreePlan($pdo, $studentId), fn(array $entry) => $entry['status'] !== 'planned'))
    );
}

function finalizeAdvisorGrades(PDO $pdo, int $advisorId, int $studentId, mixed $term, mixed $year, mixed $grades): void
{
    if (!is_int($year) && !is_string($year)) throw new InvalidArgumentException('Select a valid year.');
    if (!is_array($grades) || !$grades || count($grades) > 100) {
        throw new InvalidArgumentException('Select at least one course grade.');
    }
    requireGradeAdvisor($pdo,$advisorId,$studentId);
    $entries = [];
    foreach ($grades as $grade) {
        if (!is_array($grade)) throw new InvalidArgumentException('Select valid course grades.');
        [$id, , , , $letter] = validateDegreePlanEntry([
            'courseId' => $grade['courseId'] ?? null, 'term' => $term, 'year' => (string)$year,
            'status' => 'completed', 'grade' => $grade['grade'] ?? null,
        ], flowSavedPlan($pdo,$studentId,(int)($grade['courseId'] ?? 0)));
        if (isset($entries[$id])) throw new InvalidArgumentException('Each course can be graded once per submission.');
        $entries[$id] = $letter;
    }
    ksort($entries);
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $pdo->beginTransaction();
    try {
        requireGradeAdvisor($pdo, $advisorId, $studentId, $lock);
        $plan = $pdo->prepare('SELECT p.term, p.year, p.status, c.credits
            FROM student_degree_plan p JOIN courses c ON c.course_id = p.course_id
            WHERE p.student_id = ? AND p.course_id = ?' . $lock);
        $final = $pdo->prepare('SELECT 1 FROM advisor_final_grades WHERE student_id = ? AND course_id = ?' . $lock);
        $save = $pdo->prepare("UPDATE student_degree_plan SET status = 'completed', grade = ? WHERE student_id = ? AND course_id = ?");
        $record = $pdo->prepare('INSERT INTO advisor_final_grades (student_id, course_id, credits, advisor_user_id) VALUES (?, ?, ?, ?)');
        foreach ($entries as $id => $letter) {
            $plan->execute([$studentId, $id]);
            $entry = $plan->fetch(PDO::FETCH_ASSOC);
            if (!$entry || $entry['term'] !== $term || (int)$entry['year'] !== (int)$year
                || !in_array($entry['status'], ['in-progress', 'completed'], true)) {
                throw new DegreePlanConflictException('A course is no longer eligible in this semester. Reload the student’s courses.');
            }
            $final->execute([$studentId, $id]);
            if ($final->fetchColumn()) throw new DegreePlanGradeLockedException('A selected grade is already final. Reload the student’s courses.');
            $save->execute([$letter, $studentId, $id]);
            $record->execute([$studentId, $id, $entry['credits'], $advisorId]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}
