<?php
declare(strict_types=1);
require_once __DIR__.'/../validation/policy.php';

function readPartnerCoursePlanning(PDO $pdo, array $account, array $scope): array
{
    $query = $pdo->prepare('SELECT c.course_code, c.title, c.credits, d.details, e.favorite, e.plan
        FROM partner_courses c
        LEFT JOIN partner_course_details d USING (school_key, catalog_year, course_code)
        LEFT JOIN partner_course_entries e ON e.school_key=c.school_key AND e.catalog_year=c.catalog_year
            AND e.course_code=c.course_code AND e.account_id=?
        WHERE c.school_key=? AND c.catalog_year=? ORDER BY c.course_code');
    $query->execute([$account['registration_id'], ...$scope]);
    $courses = $entries = [];
    foreach ($query as $row) {
        $course = ['id'=>$row['course_code'], 'courseCode'=>$row['course_code'], 'title'=>$row['title'],
            'credits'=>(float)$row['credits'], 'isFavorite'=>(bool)$row['favorite']]
            + json_decode($row['details'] ?? '{}', true, 16, JSON_THROW_ON_ERROR);
        $courses[] = $course;
        if ($row['plan'] !== null) $entries[] = $course + json_decode($row['plan'], true, 16, JSON_THROW_ON_ERROR);
    }
    return ['courses'=>$courses, 'entries'=>$entries];
}

function updatePartnerCoursePlanning(PDO $pdo, array $account, array $scope, array $input): void
{
    $action = $input['action'] ?? '';
    $code = $input['courseId'] ?? null;
    if (!is_string($code) || strlen($code) > 24) throw new InvalidArgumentException('Choose a school course.');
    $courseScope = [...$scope, $code];
    $query = $pdo->prepare('SELECT 1 FROM partner_courses WHERE school_key=? AND catalog_year=? AND course_code=?');
    $query->execute($courseScope);
    if (!$query->fetchColumn()) throw new InvalidArgumentException('Choose a course published by your school.');

    if ($action === 'edit-course') {
        if ($account['role'] !== 'advisor') throw new DomainException('Only school advisors can edit catalog courses.');
        $title = trim(is_string($input['title'] ?? null) ? $input['title'] : '');
        $credits = $input['credits'] ?? null;
        if ($title === '' || mb_strlen($title) > 255 || !is_numeric($credits) || $credits < 0 || $credits > 999.99) {
            throw new InvalidArgumentException('Enter a valid course title and credit value.');
        }
        $details = [];
        foreach (['professor'=>255, 'meetingTime'=>255, 'location'=>255, 'description'=>4000] as $field=>$limit) {
            $value = $input[$field] ?? '';
            if (!is_string($value) || mb_strlen($value) > $limit) throw new InvalidArgumentException('Course details are too long.');
            $details[$field] = trim($value);
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE partner_courses SET title=?, credits=? WHERE school_key=? AND catalog_year=? AND course_code=?')
                ->execute([$title, $credits, ...$courseScope]);
            $pdo->prepare('INSERT INTO partner_course_details VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE details=VALUES(details)')
                ->execute([...$courseScope, json_encode($details, JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
        return;
    }

    if ($account['role'] !== 'student') throw new DomainException('Only students can edit their personal plan.');
    $entryScope = [$account['registration_id'], ...$courseScope];
    if ($action === 'favorite') {
        if (!is_bool($input['favorite'] ?? null)) throw new InvalidArgumentException('Choose a favorite status.');
        $pdo->prepare('INSERT INTO partner_course_entries (account_id,school_key,catalog_year,course_code,favorite)
            VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE favorite=VALUES(favorite)')
            ->execute([...$entryScope, (int)$input['favorite']]);
        return;
    }
    if ($action === 'remove') {
        $pdo->prepare('UPDATE partner_course_entries SET plan=NULL
            WHERE account_id=? AND school_key=? AND catalog_year=? AND course_code=?')->execute($entryScope);
        return;
    }
    if (!in_array($action, ['add','update'], true)) throw new InvalidArgumentException('Choose a valid plan action.');
    $term = $input['term'] ?? null;
    $year = filter_var($input['year'] ?? null, FILTER_VALIDATE_INT);
    $status = $input['status'] ?? null;
    $grade = $input['grade'] ?? '';
    $comments = $input['comments'] ?? '';
    if (!in_array($term, ['Winter','Spring','Summer','Fall'], true) || $year > 2200 ||
        !in_array($status, ['planned','in-progress','completed'], true) ||
        ($status === 'completed' && !in_array($grade, ['A+','A','A-','B+','B','B-','C+','C','C-','D+','D','D-','F','P','S','U','W','I'], true)) ||
        !is_string($comments) || mb_strlen($comments) > 2000) {
        throw new InvalidArgumentException('Enter valid semester, status, grade and comments.');
    }
    $owns=!$pdo->inTransaction();
    if ($owns) $pdo->beginTransaction();
    try {
    $prior=$pdo->prepare('SELECT plan FROM partner_course_entries WHERE account_id=? AND school_key=? AND catalog_year=? AND course_code=?'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : ''));
    $prior->execute($entryScope); $raw=$prior->fetchColumn();
    $saved=$action==='update' && is_string($raw) ? json_decode($raw,true,16,JSON_THROW_ON_ERROR) : null;
    flowTerm($term,$year,$status,$saved,$account['school_key']);
    if ($status !== 'completed') $grade = '';
    $plan = json_encode(compact('term','year','status','grade','comments'), JSON_THROW_ON_ERROR);
    $pdo->prepare('INSERT INTO partner_course_entries (account_id,school_key,catalog_year,course_code,plan)
        VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE plan=VALUES(plan)')->execute([...$entryScope, $plan]);
    if ($owns) $pdo->commit();
    } catch (Throwable $error) {
        if ($owns && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }

}
