<?php
// Card #150: de-identified student data summary for Flow AI.
// Reuses the flowsheet reader so the AI sees the same program, plan and grades
// the student sees. Names, emails, IDs, degree-plan comments and private
// meeting notes are never included.
require_once __DIR__ . '/../student-flowsheet/student_flowsheet.php';
require_once __DIR__ . '/student_planner.php';

const FLOW_AI_LIST_LIMIT = 60;
const FLOW_AI_INTEREST_LIMIT = 10;
const FLOW_AI_GOALS_LIMIT = 300;
const FLOW_AI_PREREQUISITE_LIMIT = 200;

function flowAiShortText($value, int $limit): string
{
    $text = trim((string)preg_replace('/\s+/', ' ', (string)$value));
    return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit) : $text;
}

function flowAiCourse(array $course): array
{
    $item = [
        'code' => (string)($course['courseCode'] ?? ''),
        'title' => flowAiShortText($course['title'] ?? '', 120),
        'credits' => (int)($course['credits'] ?? 0),
    ];
    $prerequisites = flowAiShortText($course['prerequisites'] ?? '', FLOW_AI_PREREQUISITE_LIMIT);
    if ($prerequisites !== '') $item['prerequisites'] = $prerequisites;
    return $item;
}

function flowAiCode($value): string
{
    if (!is_scalar($value)) return '';
    return strtoupper(trim((string)preg_replace('/\s+/', ' ', str_replace("\xC2\xA0", ' ', (string)$value))));
}

/**
 * One acceptable way to meet a requirement is a list of course codes that must ALL be taken.
 * Rules normally list plain codes, but combinations such as "MTH 136 and MTH 137" can be
 * stored as a nested list; any other shape is read for the course codes it contains.
 */
function flowAiRequirementOptions($anyOf): array
{
    $options = [];
    foreach (is_array($anyOf) ? $anyOf : [$anyOf] as $entry) {
        if (is_scalar($entry)) {
            $code = flowAiCode($entry);
            if ($code !== '') $options[] = [$code];
            continue;
        }
        $codes = [];
        if (is_array($entry)) {
            array_walk_recursive($entry, function ($value) use (&$codes) {
                $code = flowAiCode($value);
                if (preg_match('/^[A-Z]{2,4} [0-9]{3}[A-Z]?$/', $code)) $codes[] = $code;
            });
        }
        if ($codes !== []) $options[] = array_values(array_unique($codes));
    }
    return $options;
}

/**
 * Catalog prerequisite rules keyed by course code. The table is keyed by course_code
 * in the migrations but by course_id on some servers, so both layouts are read.
 * A missing table just means "no rules here yet".
 */
function flowAiLoadRequisiteRules(PDO $pdo): array
{
    $rows = null;
    foreach ([
        'SELECT course_code, definition_json FROM course_requisite_rules',
        'SELECT c.course_code AS course_code, r.definition_json AS definition_json
         FROM course_requisite_rules AS r JOIN courses AS c ON c.course_id = r.course_id',
    ] as $sql) {
        try {
            $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            break;
        } catch (PDOException $error) {
            // Try the other layout.
        }
    }
    if ($rows === null) return [];
    $rules = [];
    foreach ($rows as $row) {
        $rule = json_decode((string)$row['definition_json'], true);
        if (is_array($rule)) $rules[flowAiCode($row['course_code'])] = $rule;
    }
    return $rules;
}

function flowAiRequisiteNote(array $rule): string
{
    $note = str_replace("\xC2\xA0", ' ', (string)($rule['reviewNotes'] ?? ''));
    $note = (string)preg_replace('/^\s*Pre[- ]?requisites?\s*:?\s*/i', '', $note);
    return flowAiShortText($note, FLOW_AI_PREREQUISITE_LIMIT);
}

/**
 * Compare one catalog rule with the student's courses. "Before" courses must be
 * finished or in progress; "same" and "before or same" courses can be taken together.
 * Returns null when there is nothing to say (placeholder rows).
 */
function flowAiPrerequisiteCheck(array $rule, array $done, array $inProgress, int $creditsSoFar): ?array
{
    $status = (string)($rule['status'] ?? '');
    if ($status === 'placeholder') return null;
    if ($status === 'none') return ['state' => 'none', 'note' => '', 'missing' => [], 'together' => []];
    $note = flowAiRequisiteNote($rule);
    if ($status === 'unverified') {
        return ['state' => 'review', 'note' => 'not verified for this course', 'missing' => [], 'together' => []];
    }
    $missing = [];
    $together = [];
    $have = array_merge($done, $inProgress);
    foreach (is_array($rule['allOf'] ?? null) ? $rule['allOf'] : [] as $group) {
        if (!is_array($group)) continue;
        $options = flowAiRequirementOptions($group['anyOf'] ?? []);
        if ($options === []) continue;
        foreach ($options as $codes) {
            if (array_diff($codes, $have) === []) continue 2;
        }
        $label = implode(' or ', array_map(function ($codes) { return implode(' and ', $codes); }, $options));
        if (($group['timing'] ?? 'before') === 'before') $missing[] = $label;
        else $together[] = $label;
    }
    $minimum = (int)($rule['minimumCredits'] ?? 0);
    if ($minimum > 0 && $creditsSoFar < $minimum) {
        $missing[] = $minimum . '+ credit hours (Flow shows ' . $creditsSoFar . ' earned or in progress; transfer credit is not counted)';
    }
    return [
        'state' => $status === 'conditional' ? 'review' : ($missing === [] ? 'ready' : 'missing'),
        'note' => $note, 'missing' => $missing, 'together' => $together,
    ];
}

/** Turn a getStudentFlowsheet() result into a small summary with no identifying fields. */
function flowAiSummarizeFlowsheet(array $flowsheet, array $rules = []): array
{
    $summary = [
        'major' => null,
        'earnedCredits' => (int)($flowsheet['academicProgress']['earnedCredits'] ?? 0),
        'completed' => [],
        'inProgress' => [],
        'planned' => [],
        'failedOrWithdrawn' => [],
        'remainingRequired' => [],
    ];
    if (is_array($flowsheet['program'] ?? null)) {
        $summary['major'] = [
            'name' => flowAiShortText($flowsheet['program']['name'] ?? '', 120),
            'degreeType' => flowAiShortText($flowsheet['program']['degreeType'] ?? '', 20),
            'catalogYear' => $flowsheet['program']['catalogYear'] ?? null,
        ];
    }

    $buckets = [
        'completed' => 'completed',
        'in-progress' => 'inProgress',
        'planned' => 'planned',
        'failed' => 'failedOrWithdrawn',
    ];
    foreach ($flowsheet['scheduledCourses'] ?? [] as $course) {
        $bucket = $buckets[$course['status'] ?? ''] ?? null;
        if ($bucket === null || count($summary[$bucket]) >= FLOW_AI_LIST_LIMIT) continue;
        $item = flowAiCourse($course);
        if (in_array($bucket, ['completed', 'failedOrWithdrawn'], true) && ($course['grade'] ?? '') !== '') {
            $item['grade'] = flowAiShortText($course['grade'], 3);
        }
        if (!empty($course['termLabel']) && !empty($course['academicYear'])) {
            $item['term'] = flowAiShortText($course['termLabel'], 10) . ' ' . (int)$course['academicYear'];
        }
        $summary[$bucket][] = $item;
    }

    foreach ($flowsheet['terms'] ?? [] as $term) {
        foreach ($term['courses'] ?? [] as $course) {
            if (($course['status'] ?? '') !== 'required') continue;
            if (count($summary['remainingRequired']) >= FLOW_AI_LIST_LIMIT) break 2;
            $item = flowAiCourse($course);
            $label = (string)($term['label'] ?? '');
            if (strpos((string)($term['key'] ?? ''), 'year-') === 0 && $label !== '') {
                $item['suggestedTerm'] = flowAiShortText($label, 30);
            }
            $summary['remainingRequired'][] = $item;
        }
    }

    if ($rules !== []) {
        $codes = function (array $courses) { return array_map(function ($c) { return flowAiCode($c['code']); }, $courses); };
        $done = $codes($summary['completed']);
        $inProgress = $codes($summary['inProgress']);
        $creditsSoFar = $summary['earnedCredits'];
        foreach ($summary['inProgress'] as $course) $creditsSoFar += (int)$course['credits'];
        foreach (['remainingRequired', 'planned'] as $bucket) {
            foreach ($summary[$bucket] as $index => $item) {
                $code = flowAiCode($item['code']);
                if (strpos($code, 'PLAN ') === 0) continue;
                $check = isset($rules[$code])
                    ? flowAiPrerequisiteCheck($rules[$code], $done, $inProgress, $creditsSoFar)
                    : ['state' => 'unreviewed', 'note' => '', 'missing' => [], 'together' => []];
                if ($check !== null) $summary[$bucket][$index]['prereq'] = $check;
            }
        }
    }
    return $summary;
}

/** Optional profile facts. Missing tables or columns just mean "no profile data". */
function flowAiStudentProfile(PDO $pdo, int $studentId): array
{
    $profile = ['classYear' => null, 'expectedGraduation' => null, 'careerGoals' => '', 'interests' => []];
    try {
        $query = $pdo->prepare('SELECT class_year, expected_graduation_term, career_goals FROM students WHERE student_id = ?');
        $query->execute([$studentId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $profile['classYear'] = $row['class_year'] !== null ? flowAiShortText($row['class_year'], 20) : null;
            $profile['expectedGraduation'] = $row['expected_graduation_term'] !== null
                ? flowAiShortText($row['expected_graduation_term'], 30) : null;
            $profile['careerGoals'] = flowAiShortText($row['career_goals'] ?? '', FLOW_AI_GOALS_LIMIT);
        }
    } catch (PDOException $error) {
        // Profile columns are optional for the summary.
    }
    try {
        $query = $pdo->prepare('SELECT interest_name FROM student_interests WHERE student_id = ? ORDER BY interest_name LIMIT ' . FLOW_AI_INTEREST_LIMIT);
        $query->execute([$studentId]);
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $interest) {
            $profile['interests'][] = flowAiShortText($interest, 60);
        }
    } catch (PDOException $error) {
        // student_interests may not exist on every server.
    }
    return $profile;
}

/**
 * The identity always comes from the session-derived $studentId and $userId, never from a request.
 * Without a $userId the to-dos and meetings are left out (card #279).
 */
function flowAiBuildStudentSummary(PDO $pdo, int $studentId, ?int $userId = null, ?DateTimeImmutable $now = null): array
{
    $summary = flowAiSummarizeFlowsheet(getStudentFlowsheet($pdo, $studentId), flowAiLoadRequisiteRules($pdo));
    $summary['profile'] = flowAiStudentProfile($pdo, $studentId);
    if ($userId !== null) {
        $summary['todos'] = flowAiOpenTodos($pdo, $userId, $now);
        $summary['meetings'] = flowAiMeetings($pdo, $userId, $now);
    }
    return $summary;
}

function flowAiPrerequisiteText(array $course): string
{
    $check = $course['prereq'] ?? null;
    if ($check === null) {
        return isset($course['prerequisites']) ? ', prerequisites: ' . $course['prerequisites'] : '';
    }
    $note = $check['note'] !== '' ? $check['note'] : null;
    switch ($check['state']) {
        case 'none':
            return ', prerequisites: none in the catalog';
        case 'unreviewed':
            return ', prerequisites not reviewed in Flow';
        case 'review':
            return ', prerequisites: ' . ($note ?? 'see catalog') . ' (needs advisor review)';
        case 'missing':
            $text = ', prerequisites: ' . ($note ?? 'see catalog') . ' (you still need to finish first: ' . implode('; ', $check['missing']) . ')';
            break;
        default:
            $text = ', prerequisites: ' . ($note ?? 'see catalog') . ' (the required courses are done or in progress)';
    }
    if ($check['together'] !== []) $text .= ' (can be taken in the same term: ' . implode('; ', $check['together']) . ')';
    return $text;
}

function flowAiCourseText(array $course): string
{
    $text = $course['code'] . ' ' . $course['title'] . ' (' . $course['credits'] . ' cr';
    if (isset($course['grade'])) $text .= ', grade ' . $course['grade'];
    if (isset($course['term'])) $text .= ', ' . $course['term'];
    if (isset($course['suggestedTerm'])) $text .= ', usually ' . $course['suggestedTerm'];
    return $text . flowAiPrerequisiteText($course) . ')';
}

/** Plain text for the AI prompt; one line per fact so the model can quote it. */
function flowAiSummaryToText(array $summary): string
{
    $lines = [];
    if ($summary['major'] === null) {
        $lines[] = 'Major: not set or not matched to a degree program.';
    } else {
        $major = $summary['major'];
        $lines[] = 'Major: ' . $major['name'] . ' (' . $major['degreeType'] . ', catalog ' . $major['catalogYear'] . ')';
    }
    $lines[] = 'Credits earned: ' . $summary['earnedCredits'];
    $sections = [
        'completed' => 'Completed courses',
        'inProgress' => 'Courses in progress',
        'planned' => 'Planned courses',
        'failedOrWithdrawn' => 'Courses failed or withdrawn (no credit)',
        'remainingRequired' => 'Required courses not yet in the plan',
    ];
    foreach ($sections as $key => $label) {
        $courses = $summary[$key] ?? [];
        $lines[] = $label . ': ' . ($courses === [] ? 'none' : implode('; ', array_map('flowAiCourseText', $courses)));
    }
    $profile = $summary['profile'] ?? [];
    if (!empty($profile['classYear'])) $lines[] = 'Class year: ' . $profile['classYear'];
    if (!empty($profile['expectedGraduation'])) $lines[] = 'Expected graduation: ' . $profile['expectedGraduation'];
    if (!empty($profile['interests'])) $lines[] = 'Interests: ' . implode(', ', $profile['interests']);
    if (!empty($profile['careerGoals'])) $lines[] = 'Career goals: ' . $profile['careerGoals'];
    $lines = array_merge($lines, flowAiPlannerLines($summary['todos'] ?? null, $summary['meetings'] ?? null));
    return implode("\n", $lines);
}
