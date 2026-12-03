<?php
declare(strict_types=1);
require_once __DIR__.'/review.php';

/**
 * Move an explicitly reviewed draft into the school's catalog.
 * This does not declare the course eligible for any requirement.
 */
function publishPartnerCourse(PDO $pdo, array $account, int $catalogYear, string $code, array $input): void
{
    $school = $account['school_key'] ?? '';
    $programs = [
        'buffalo-state'=>['Mathematics','BA','buffalostate.edu','https://undergraduate.catalog.buffalostate.edu/programs'],
        'stony-brook'=>['Civil Engineering','BE','stonybrook.edu','https://www.stonybrook.edu/catalog/undergraduate/program/civil-engineering-be/'],
        'binghamton'=>['Biological Sciences','BS','binghamton.edu','https://catalog.binghamton.edu/'],
    ];
    $program = $programs[$school] ?? null;
    if (!$program || ($account['role'] ?? null) !== 'advisor' ||
        empty($account['backup_verified_at']) || empty($account['affiliation_approved_at'])) {
        throw new DomainException('An approved school advisor is required.');
    }
    $source = $input['sourceUrl'] ?? null;
    $host = is_string($source) ? strtolower((string)parse_url($source, PHP_URL_HOST)) : '';
    if (($input['confirmed'] ?? null) !== true || !is_string($source) || mb_strlen($source) > 1000 ||
        !filter_var($source, FILTER_VALIDATE_URL) || parse_url($source, PHP_URL_SCHEME) !== 'https' ||
        ($host !== $program[2] && !str_ends_with($host, '.' . $program[2])) ||
        parse_url($source, PHP_URL_USER) !== null ||
        !is_string($input['title'] ?? null) || ($input['credits'] ?? null) === null) {
        throw new InvalidArgumentException('Confirm the course title and credits against an official school source before publishing.');
    }
    $pdo->beginTransaction();
    try {
        // The revision check locks this draft and prevents overwriting another advisor's newer changes.
        savePartnerCourseReview($pdo, $account, $catalogYear, $code, $input);
        $scope = [$school, $catalogYear, $code];
        $pdo->prepare('UPDATE partner_curriculum_review SET verification_status = ?, source_url = ?
            WHERE school_key = ? AND catalog_year = ? AND course_code = ?')
            ->execute(['reviewed', $source, ...$scope]);

        $query = $pdo->prepare('SELECT 1 FROM partner_courses WHERE school_key = ? AND catalog_year = ? AND course_code = ?');
        $query->execute($scope);
        $details = [trim($input['title']), $input['credits'], $source];
        if ($query->fetchColumn()) {
            $pdo->prepare('UPDATE partner_courses SET title = ?, credits = ?, source_url = ?
                WHERE school_key = ? AND catalog_year = ? AND course_code = ?')
                ->execute([...$details, ...$scope]);
        } else {
            $pdo->prepare('INSERT INTO partner_courses
                (school_key,catalog_year,course_code,title,credits,source_url) VALUES (?,?,?,?,?,?)')
                ->execute([...$scope, ...$details]);
        }

        $query = $pdo->prepare('SELECT 1 FROM partner_degree_programs WHERE school_key = ? AND catalog_year = ?');
        $query->execute([$school,$catalogYear]);
        if (!$query->fetchColumn()) {
            $pdo->prepare('INSERT INTO partner_degree_programs
                (school_key,catalog_year,program_name,degree_type,source_url,definition_json) VALUES (?,?,?,?,?,?)')
                ->execute([$school,$catalogYear,$program[0],$program[1],$program[3],'{"requirements":[],"auditStatus":"incomplete"}']);
        }
        $pdo->prepare('DELETE FROM partner_degree_course_layout WHERE school_key = ? AND catalog_year = ? AND course_code = ?')
            ->execute($scope);
        if (($input['suggestedYear'] ?? null) !== null) {
            $pdo->prepare('INSERT INTO partner_degree_course_layout
                (school_key,catalog_year,course_code,year_number,semester,placement_source) VALUES (?,?,?,?,?,?)')
                ->execute([...$scope,$input['suggestedYear'],$input['suggestedSemester'],'suggested']);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}
