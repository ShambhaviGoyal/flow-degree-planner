<?php
declare(strict_types=1);
require_once __DIR__.'/catalog.php';

class PartnerPlanConflict extends RuntimeException {}

function partnerStudentScope(array $account, int $catalogYear): array
{
    $id = $account['registration_id'] ?? null;
    $school = $account['school_key'] ?? null;
    if (!is_string($id) || !preg_match('/\A[a-f0-9]{48}\z/', $id) ||
        !in_array($school, ['buffalo-state', 'stony-brook', 'binghamton'], true) ||
        ($account['role'] ?? null) !== 'student' ||
        empty($account['backup_verified_at']) || empty($account['affiliation_approved_at'])) {
        throw new DomainException('An approved school student account is required.');
    }
    return [$id, $school, $catalogYear];
}

function readPartnerStudentPlan(PDO $pdo, array $account, int $catalogYear): array
{
    $query = $pdo->prepare('SELECT placements_json, revision FROM partner_student_plans
        WHERE account_id = ? AND school_key = ? AND catalog_year = ?');
    $query->execute(partnerStudentScope($account, $catalogYear));
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return $row ? ['moves'=>json_decode($row['placements_json'], true, 16, JSON_THROW_ON_ERROR),
        'revision'=>(int)$row['revision']] : ['moves'=>[], 'revision'=>0];
}

function savePartnerStudentPlan(PDO $pdo, array $account, int $catalogYear, array $input): array
{
    $scope = partnerStudentScope($account, $catalogYear);
    $revision = $input['revision'] ?? null;
    $moves = $input['moves'] ?? null;
    if (!is_int($revision) || $revision < 0 || $revision >= 4294967295 ||
        !is_array($moves) || !array_is_list($moves) || count($moves) > 200) {
        throw new InvalidArgumentException('Enter valid semester changes.');
    }
    $catalog = readPartnerCurriculum($pdo, $account, $catalogYear);
    if (!$catalog['program']) throw new InvalidArgumentException('No degree program is available to plan.');
    $allowed = array_fill_keys(array_column($catalog['courses'], 'course_code'), true);
    $clean = [];
    foreach ($moves as $move) {
        if (!is_array($move)) throw new InvalidArgumentException('Enter valid semester changes.');
        $code = $move['courseCode'] ?? null;
        $year = $move['yearNumber'] ?? null;
        $semester = $move['semester'] ?? null;
        if (!is_string($code) || !isset($allowed[$code]) || isset($clean[$code]) ||
            !is_int($year) || $year < 1 || $year > 4 || !in_array($semester, ['Fall','Spring'], true)) {
            throw new InvalidArgumentException('Choose courses from your school and valid semesters.');
        }
        $clean[$code] = ['courseCode'=>$code, 'yearNumber'=>$year, 'semester'=>$semester];
    }
    $json = json_encode(array_values($clean), JSON_THROW_ON_ERROR);
    if ($revision === 0) {
        $query = $pdo->prepare('INSERT INTO partner_student_plans
            (account_id, school_key, catalog_year, placements_json, revision) VALUES (?, ?, ?, ?, 1)');
        try {
            $query->execute([...$scope, $json]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000' && readPartnerStudentPlan($pdo, $account, $catalogYear)['revision'] > 0)
                throw new PartnerPlanConflict('Your plan changed in another tab. Reload before saving.');
            throw $error;
        }
    } else {
        $query = $pdo->prepare('UPDATE partner_student_plans SET placements_json = ?, revision = revision + 1
            WHERE account_id = ? AND school_key = ? AND catalog_year = ? AND revision = ?');
        $query->execute([$json, ...$scope, $revision]);
        if ($query->rowCount() !== 1)
            throw new PartnerPlanConflict('Your plan changed in another tab. Reload before saving.');
    }
    return ['moves'=>array_values($clean), 'revision'=>$revision + 1];
}
