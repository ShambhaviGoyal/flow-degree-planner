<?php
declare(strict_types=1);

/**
 * The account must come from server-side authentication, never a client parameter.
 * Unverified or unapproved accounts cannot read the school workspace.
 */
function readPartnerCurriculum(PDO $pdo, array $account, int $catalogYear): array
{
    $school = $account['school_key'] ?? null;
    if (!in_array($school, ['buffalo-state', 'stony-brook', 'binghamton'], true) ||
        !in_array($account['role'] ?? null, ['student', 'advisor'], true) ||
        empty($account['backup_verified_at']) || empty($account['affiliation_approved_at'])) {
        throw new DomainException('An approved partner-school account is required.');
    }
    if ($catalogYear < 1900 || $catalogYear > 2199) {
        throw new InvalidArgumentException('Choose a valid catalog year.');
    }

    $scope = [$school, $catalogYear];
    $query = $pdo->prepare('SELECT course_code, title, credits, source_url
        FROM partner_courses WHERE school_key = ? AND catalog_year = ? ORDER BY course_code');
    $query->execute($scope);
    $courses = $query->fetchAll(PDO::FETCH_ASSOC);

    $query = $pdo->prepare('SELECT program_name, degree_type, source_url, definition_json
        FROM partner_degree_programs WHERE school_key = ? AND catalog_year = ?');
    $query->execute($scope);
    $program = $query->fetch(PDO::FETCH_ASSOC);
    if ($program !== false) {
        $program['definition'] = json_decode($program['definition_json'], true, 32, JSON_THROW_ON_ERROR);
        unset($program['definition_json']);
    }

    $query = $pdo->prepare('SELECT course_code, year_number, semester, placement_source
        FROM partner_degree_course_layout WHERE school_key = ? AND catalog_year = ?
        ORDER BY year_number, semester, course_code');
    $query->execute($scope);
    return ['school' => $school, 'catalogYear' => $catalogYear, 'courses' => $courses,
        'program' => $program === false ? null : $program, 'placements' => $query->fetchAll(PDO::FETCH_ASSOC)];
}
