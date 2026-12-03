<?php
declare(strict_types=1);

/** Credit targets describe the curriculum, never the student's selected/scheduled courses. */
function flowsheetCreditNumber($value): ?float
{
    return is_numeric($value) && is_finite((float)$value) && (float)$value >= 0
        ? (float)$value : null;
}

/** Match the advisor editor's automatic range: each group represents one course slot.
 * Zero-credit catalog placeholders/variable-credit options do not establish a
 * graduation minimum; use the smallest positive eligible course credit value.
 */
function flowsheetRequirementMinimum(array $group): ?float
{
    foreach (['creditMinimum', 'credits'] as $field) {
        if (isset($group[$field])) return flowsheetCreditNumber($group[$field]);
    }
    $credits = [];
    foreach ($group['eligibleCourses'] ?? [] as $course) {
        $value = flowsheetCreditNumber($course['credits'] ?? null);
        if ($value !== null && $value > 0) $credits[] = $value;
    }
    return $credits === [] ? null : min($credits);
}

function flowsheetCreditProgress(array $courses, array $requirements, float $earned): array
{
    $fixed = 0.0;
    $minimums = 0.0;
    $seen = [];
    $missing = [];
    foreach ($courses as $course) {
        $key = strtoupper(preg_replace('/\s+/', '', (string)($course['course_code'] ?? $course['courseCode'] ?? '')));
        if ($key === '') $key = 'id:' . ($course['course_id'] ?? $course['id'] ?? '');
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $credits = flowsheetCreditNumber($course['credits'] ?? null);
        if ($credits === null) $missing[] = $key;
        else $fixed += $credits;
    }
    $seenGroups = [];
    foreach ($requirements as $index => $group) {
        $key = (string)($group['id'] ?? 'group-' . $index);
        if (isset($seenGroups[$key])) continue;
        $seenGroups[$key] = true;
        $credits = flowsheetRequirementMinimum($group);
        if ($credits === null) $missing[] = $key;
        else $minimums += $credits;
    }
    $available = ($courses !== [] || $requirements !== []) && $missing === [];
    return [
        'requiredCredits' => $available ? round($fixed + $minimums, 2) : null,
        'earnedCredits' => $earned,
        'fixedCourseCredits' => round($fixed, 2),
        'requirementMinimumCredits' => round($minimums, 2),
        'requiredCreditsSource' => 'curriculum-requirements',
        'missingCreditRequirements' => $missing,
        'requiredCreditsNote' => $available
            ? 'Calculated from required courses and requirement minimums; when no minimum is stored, the lowest positive eligible course credits are used.'
            : 'Required credits unavailable: curriculum credit requirements are incomplete.',
    ];
}

/** Only explicit import rules are counted; unknown selection rules must not inflate totals. */
function flowsheetImportedCreditProgress(array $rows, float $earned): array
{
    $fixed = [];
    $groups = [];
    foreach ($rows as $row) {
        $rule = trim((string)($row['requirement_rule'] ?? ''));
        $category = (string)($row['program_category'] ?? '');
        if (preg_match('/optional/i', $rule . ' ' . $category)) continue;
        $code = strtoupper(preg_replace('/\s+/', '', (string)($row['course_code'] ?? '')));
        if (preg_match('/choose\s+(?:one|1)\b/i', $rule)) {
            $key = $category . '|' . $rule . '|' . ($row['sample_plan_year_term'] ?? '');
            $credits = flowsheetCreditNumber($row['credits'] ?? null);
            if (!isset($groups[$key])) $groups[$key] = ['id'=>$key, 'creditMinimum'=>$credits];
            elseif ($credits === null || $groups[$key]['creditMinimum'] === null) $groups[$key]['creditMinimum'] = null;
            else $groups[$key]['creditMinimum'] = min($groups[$key]['creditMinimum'], $credits);
        } elseif (preg_match('/^[A-Z]{2,5}[0-9]{3}[A-Z]?$/D', $code) && preg_match('/required|requirement/i', $rule) && !preg_match('/choose|select|elective|\bor\b/i', $rule)) {
            $fixed[] = $row;
        } else {
            // Requirement rows carry a numeric minimum only when explicitly supplied.
            $groups[] = ['id'=>'import-' . ($row['id'] ?? count($groups)), 'creditMinimum'=> !preg_match('/^[A-Z]{2,5}[0-9]{3}[A-Z]?$/D', $code) ? flowsheetCreditNumber($row['credits'] ?? null) : null];
        }
    }
    return flowsheetCreditProgress($fixed, array_values($groups), $earned);
}
