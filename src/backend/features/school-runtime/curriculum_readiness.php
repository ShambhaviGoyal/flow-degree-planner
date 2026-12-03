<?php
declare(strict_types=1);
require_once __DIR__.'/curriculum.php';

/** Inspect persisted rows, not preview counts, before a deployment publishes a program. */
function schoolCurriculumReadiness(PDO $pdo, string $school, int $programId): array
{
    schoolRuntimeVerifyDatabase($pdo, $school);
    $program = getDegreeProgram($pdo, $programId);
    $query = $pdo->prepare('SELECT bundle_json FROM school_curriculum_sources WHERE program_id=?');
    $query->execute([$programId]);
    $source = $query->fetchColumn();
    $issues = [];
    $bundle = $source === false ? null : json_decode($source, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($bundle) || ($bundle['school'] ?? null) !== $school) {
        $issues[] = 'The saved curriculum source is missing or belongs to another school.';
        return ['programId'=>$programId, 'ready'=>false, 'issues'=>$issues];
    }
    $pending=0;
    $known=array_fill_keys($pdo->query('SELECT course_code FROM courses')->fetchAll(PDO::FETCH_COLUMN),true);
    foreach($bundle['unresolvedCourses']??[] as $draft)if(!isset($known[$draft['courseCode']??'']))$pending++;
    $warnings=$pending?[$pending.' source course drafts need advisor review. Missing values remain blank; the shared catalog editor can complete them.']:[];
    // The source bundle is retained so an incomplete catalog cannot pass by reporting
    // only the handful of rows that happened to import successfully.
    $find = $pdo->prepare('SELECT title,description FROM courses WHERE course_code=?');
    foreach ($bundle['courses'] as $course) {
        $find->execute([$course['courseCode']]);
        $saved = $find->fetch(PDO::FETCH_ASSOC);
        if (!$saved) $issues[] = $course['courseCode'].': missing from the saved school catalog.';
        elseif (trim((string)$saved['title']) === '') {
            $issues[] = $course['courseCode'].': course title is missing.';
        } elseif (trim((string)$saved['description']) === '') {
            $warnings[] = $course['courseCode'].': optional description is blank; advisors can edit it in Courses.';
        }
    }
    if (!$program['courses'] && !$program['requirements']) $issues[] = 'No degree requirements are saved.';
    if (count($program['requirements']) !== count($bundle['requirements'] ?? [])) $issues[] = 'Saved degree requirements do not match the source bundle.';
    if (count($program['placements']) !== count($bundle['placements'] ?? [])) $issues[] = 'Saved semester placements do not match the source bundle.';
    $placed = array_fill_keys(array_column($program['placements'], 'itemId'), true);
    foreach ($program['courses'] as $course) {
        if (!isset($placed['course-'.$course['id']])) $issues[] = $course['courseCode'].': choose a semester before publishing.';
    }
    foreach ($program['requirements'] as $requirement) {
        if (!isset($placed[$requirement['id']])) $issues[] = $requirement['name'].': choose a semester before publishing.';
    }
    return ['programId'=>$programId, 'ready'=>!$issues, 'issues'=>$issues, 'warnings'=>$warnings, 'pendingCourseDrafts'=>$pending,
        'catalogCourses'=>count($bundle['courses']), 'requiredCourses'=>count($program['courses']),
        'requirements'=>count($program['requirements']), 'placements'=>count($program['placements'])];
}
