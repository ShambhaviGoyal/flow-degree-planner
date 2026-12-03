<?php
// Card #150. No database needed: exercises the pure summary functions.
require_once __DIR__ . '/../backend/features/flow-ai/student_summary.php';
$failures = 0;
function assertSummary(bool $ok, string $label): void {
    global $failures;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . "\n";
    if (!$ok) $failures++;
}
$course = function (array $extra) {
    return array_merge([
        'id' => 1, 'courseCode' => 'MGA 201', 'title' => 'Financial Accounting', 'credits' => 3,
        'prerequisites' => '', 'status' => 'planned', 'grade' => null, 'comments' => null, 'scheduled' => true,
        'termLabel' => 'Fall', 'academicYear' => 2025,
    ], $extra);
};
$flowsheet = [
    'success' => true,
    'studentKey' => 4242,
    'program' => ['id' => 10, 'name' => 'Accounting', 'degreeType' => 'BS', 'catalogYear' => 2026],
    'academicProgress' => ['earnedCredits' => 3],
    'scheduledCourses' => [
        $course(['status' => 'completed', 'grade' => 'A', 'comments' => 'SECRET-NOTE-123']),
        $course(['courseCode' => 'MGA 202', 'title' => 'Managerial Accounting', 'status' => 'in-progress', 'termLabel' => 'Spring', 'academicYear' => 2026]),
        $course(['courseCode' => 'ECO 181', 'title' => 'Macroeconomics', 'credits' => 4, 'status' => 'planned']),
        $course(['courseCode' => 'MTH 131', 'title' => 'Math Analysis', 'credits' => 4, 'status' => 'failed', 'grade' => 'F']),
    ],
    'terms' => [
        ['key' => 'year-2-fall', 'label' => 'Year 2 · Fall', 'courses' => [
            $course(['courseCode' => 'MGA 301', 'title' => 'Intermediate Accounting I', 'status' => 'required', 'scheduled' => false, 'prerequisites' => 'MGA 201 with a B or better']),
            $course(['courseCode' => 'MGA 201', 'status' => 'completed']),
        ]],
        ['key' => 'unplaced-requirements', 'label' => 'Other mapped requirements', 'courses' => [
            $course(['courseCode' => 'UBC 399', 'title' => 'Capstone', 'status' => 'required', 'scheduled' => false]),
        ]],
        ['key' => 'personal-abc', 'label' => 'Your plan · Fall 2025', 'courses' => [$course(['status' => 'planned'])]],
    ],
];
$summary = flowAiSummarizeFlowsheet($flowsheet);
assertSummary($summary['major']['name'] === 'Accounting' && $summary['major']['catalogYear'] === 2026, 'major name, degree and catalog year included');
assertSummary($summary['earnedCredits'] === 3, 'earned credits carried over');
assertSummary(count($summary['completed']) === 1 && $summary['completed'][0]['grade'] === 'A', 'completed course keeps its grade');
assertSummary(count($summary['inProgress']) === 1 && $summary['inProgress'][0]['code'] === 'MGA 202', 'in-progress course listed');
assertSummary(count($summary['planned']) === 1 && $summary['planned'][0]['code'] === 'ECO 181', 'planned course listed');
assertSummary(count($summary['failedOrWithdrawn']) === 1 && $summary['failedOrWithdrawn'][0]['grade'] === 'F', 'failed course kept separate from completed');
assertSummary(count($summary['remainingRequired']) === 2, 'only unplanned required courses are remaining');
assertSummary($summary['remainingRequired'][0]['code'] === 'MGA 301' && $summary['remainingRequired'][0]['prerequisites'] === 'MGA 201 with a B or better', 'prerequisites included when present');
assertSummary($summary['remainingRequired'][0]['suggestedTerm'] === 'Year 2 · Fall' && !isset($summary['remainingRequired'][1]['suggestedTerm']), 'suggested term only for program-layout terms');
$json = json_encode($summary);
assertSummary(strpos($json, 'SECRET-NOTE-123') === false, 'degree-plan comments are never included');
assertSummary(strpos($json, '4242') === false && strpos($json, 'studentKey') === false, 'student ID is never included');

$empty = flowAiSummarizeFlowsheet(['success' => true, 'program' => null, 'scheduledCourses' => [], 'terms' => []]);
assertSummary($empty['major'] === null && $empty['completed'] === [] && $empty['remainingRequired'] === [], 'student with no major yields an empty summary');

$many = [];
for ($i = 0; $i < 100; $i++) $many[] = $course(['courseCode' => 'MGA ' . (100 + $i), 'status' => 'planned']);
$capped = flowAiSummarizeFlowsheet(['scheduledCourses' => $many, 'terms' => []]);
assertSummary(count($capped['planned']) === FLOW_AI_LIST_LIMIT, 'long course lists are capped');
assertSummary(mb_strlen(flowAiShortText(str_repeat('x', 500), FLOW_AI_GOALS_LIMIT)) === FLOW_AI_GOALS_LIMIT, 'free text is trimmed');

$summary['profile'] = ['classYear' => 'Junior', 'expectedGraduation' => 'Spring 2027', 'careerGoals' => 'Audit', 'interests' => ['Finance', 'Chess']];
$text = flowAiSummaryToText($summary);
assertSummary(strpos($text, 'Major: Accounting (BS, catalog 2026)') !== false, 'text names the major');
assertSummary(strpos($text, 'Completed courses: MGA 201 Financial Accounting (3 cr, grade A') !== false, 'text lists completed course with grade');
assertSummary(strpos($text, 'prerequisites: MGA 201 with a B or better') !== false, 'text shows prerequisites');
assertSummary(strpos($text, 'Interests: Finance, Chess') !== false && strpos($text, 'Career goals: Audit') !== false, 'text includes interests and goals');
assertSummary(strpos(flowAiSummaryToText($empty + ['profile' => []]), 'Major: not set') === 0, 'text explains a missing major');

// Card #154: catalog prerequisite rules
$rule = function (array $extra) {
    return array_merge(['allOf' => [], 'minimumCredits' => 0, 'reviewNotes' => '', 'status' => 'required'], $extra);
};
$rules = [
    'MGA 301' => $rule(['allOf' => [
        ['anyOf' => ['MGA 201'], 'timing' => 'before'], ['anyOf' => ['MGA 202'], 'timing' => 'before'], ['anyOf' => ['MGA 311'], 'timing' => 'same'],
    ], 'reviewNotes' => "Pre-requisites:\xC2\xA0MGA 201\xC2\xA0and MGA 202 with minimum grade of B in each; concurrent registration in MGA 311"]),
    'MGA 402' => $rule(['allOf' => [['anyOf' => ['MGA 301'], 'timing' => 'before']], 'minimumCredits' => 60, 'reviewNotes' => 'Pre-requisites: MGA 301, 60+ credit hours']),
    'MTH 140' => $rule(['allOf' => [['anyOf' => ['MTH 131', 'MTH 141'], 'timing' => 'before']], 'reviewNotes' => 'Pre-requisite: MTH 131 or MTH 141']),
    'ECO 181' => $rule(['status' => 'none']),
    'UBC 399' => $rule(['status' => 'unverified', 'reviewNotes' => 'Could not be matched']),
    'MGB 301' => $rule(['status' => 'conditional', 'reviewNotes' => 'Pre-requisite: PSY 101. Majors only', 'allOf' => [['anyOf' => ['PSY 101'], 'timing' => 'before']]]),
    'PLAN SEM' => $rule(['status' => 'placeholder']),
];
$required = function ($code, $title) use ($course) {
    return $course(['courseCode' => $code, 'title' => $title, 'status' => 'required', 'scheduled' => false]);
};
$flow2 = [
    'program' => ['name' => 'Accounting', 'degreeType' => 'BS', 'catalogYear' => 2026],
    'academicProgress' => ['earnedCredits' => 3],
    'scheduledCourses' => [
        $course(['courseCode' => 'MGA 201', 'status' => 'completed', 'grade' => 'A']),
        $course(['courseCode' => 'MGA 202', 'title' => 'Managerial Accounting', 'status' => 'in-progress']),
        $course(['courseCode' => 'MTH 131', 'title' => 'Math Analysis', 'credits' => 4, 'status' => 'failed', 'grade' => 'F']),
    ],
    'terms' => [['key' => 'year-3-fall', 'label' => 'Year 3 · Fall', 'courses' => [
        $required('MGA 301', 'Intermediate Accounting I'), $required('MGA 402', 'Auditing'), $required('MTH 140', 'Calculus'),
        $required('ECO 181', 'Macroeconomics'), $required('UBC 399', 'Capstone'), $required('ENG 999', 'Unreviewed Course'),
        $required('PLAN SEM', '[Placeholder] UB Seminar'), $required('MGB 301', 'Organizational Behavior'),
    ]]],
];
$checked = flowAiSummarizeFlowsheet($flow2, $rules);
$byCode = [];
foreach ($checked['remainingRequired'] as $item) $byCode[$item['code']] = $item;
assertSummary($byCode['MGA 301']['prereq']['state'] === 'ready', 'prerequisites finished or in progress count as met');
assertSummary($byCode['MGA 301']['prereq']['together'] === ['MGA 311'], 'a same-semester course is offered as "take together"');
assertSummary($byCode['MGA 402']['prereq']['state'] === 'missing' && $byCode['MGA 402']['prereq']['missing'][0] === 'MGA 301', 'an unfinished prerequisite is reported as missing');
assertSummary(strpos($byCode['MGA 402']['prereq']['missing'][1], '60+ credit hours (Flow shows 6 earned or in progress') === 0, 'credit-hour minimums use earned plus in-progress credits');
assertSummary($byCode['MTH 140']['prereq']['state'] === 'missing' && $byCode['MTH 140']['prereq']['missing'] === ['MTH 131 or MTH 141'], 'a failed course does not satisfy a prerequisite');
assertSummary($byCode['ECO 181']['prereq']['state'] === 'none', 'verified no-prerequisite course is marked none');
assertSummary($byCode['UBC 399']['prereq']['state'] === 'review' && $byCode['MGB 301']['prereq']['state'] === 'review', 'unverified and conditional rules need advisor review');
assertSummary($byCode['ENG 999']['prereq']['state'] === 'unreviewed', 'a course with no rule is unreviewed, not prerequisite-free');
assertSummary(!isset($byCode['PLAN SEM']['prereq']), 'placeholders get no prerequisite information');
$checkedText = flowAiSummaryToText($checked + ['profile' => []]);
assertSummary(strpos($checkedText, 'prerequisites: MGA 201 and MGA 202 with minimum grade of B in each; concurrent registration in MGA 311 (the required courses are done or in progress) (can be taken in the same term: MGA 311)') !== false, 'text shows the cleaned catalog wording and the result');
assertSummary(strpos($checkedText, 'prerequisites: MGA 301, 60+ credit hours (you still need to finish first: MGA 301; 60+ credit hours') !== false, 'text names what is still needed');
assertSummary(strpos($checkedText, 'Macroeconomics (3 cr, usually Year 3 · Fall, prerequisites: none in the catalog)') !== false, 'text states when the catalog lists none');
assertSummary(strpos($checkedText, 'Unreviewed Course (3 cr, usually Year 3 · Fall, prerequisites not reviewed in Flow)') !== false, 'text states when prerequisites were not reviewed');
assertSummary(strpos($checkedText, '[Placeholder] UB Seminar (3 cr, usually Year 3 · Fall)') !== false, 'placeholder text has no prerequisite note');
$legacy = flowAiSummarizeFlowsheet($flow2);
assertSummary(!isset($legacy['remainingRequired'][0]['prereq']), 'without rules the summary behaves as before');

$pdo = new PDO('sqlite::memory:');
assertSummary(flowAiLoadRequisiteRules($pdo) === [], 'a missing rules table gives no rules');
$pdo->exec('CREATE TABLE course_requisite_rules (course_code TEXT PRIMARY KEY, definition_json TEXT)');
$insert = $pdo->prepare('INSERT INTO course_requisite_rules VALUES (?, ?)');
$insert->execute(['mga 301', json_encode(['status' => 'required', 'allOf' => []])]);
$insert->execute(['BAD 100', '{not json']);
$loaded = flowAiLoadRequisiteRules($pdo);
assertSummary(array_keys($loaded) === ['MGA 301'], 'rules are keyed by normalized code and bad JSON is skipped');

$byId = new PDO('sqlite::memory:');
$byId->exec('CREATE TABLE courses (course_id INTEGER PRIMARY KEY, course_code TEXT)');
$byId->exec('CREATE TABLE course_requisite_rules (course_id INTEGER PRIMARY KEY, definition_json TEXT)');
$byId->exec("INSERT INTO courses VALUES (10, 'MGA 301'), (11, 'ECO 181'), (12, 'NO RULE 1')");
$byId->exec("INSERT INTO course_requisite_rules VALUES (10, '{\"status\":\"required\",\"allOf\":[{\"anyOf\":[\"MGA 201\"],\"timing\":\"before\"}]}'), (11, '{\"status\":\"none\",\"allOf\":[]}'), (99, '{\"status\":\"none\"}')");
$loadedById = flowAiLoadRequisiteRules($byId);
assertSummary(array_keys($loadedById) === ['MGA 301', 'ECO 181'], 'rules keyed by course_id are matched to course codes (rows without a course are ignored)');
assertSummary($loadedById['MGA 301']['allOf'][0]['anyOf'] === ['MGA 201'], 'rules keyed by course_id keep their requirements');

// Odd rule shapes must not raise PHP warnings and must still be understood
set_error_handler(function ($level, $message) { throw new ErrorException($message, 0, $level); });
$weird = [
    'ECO 405' => $rule(['allOf' => [['anyOf' => ['MTH 121', 'MTH 131', ['MTH 136', 'MTH 137']], 'timing' => 'before']]]),
    'ECO 480' => $rule(['allOf' => [['anyOf' => [['allOf' => ['STA 301', 'STA 302']], 'ECO 380'], 'timing' => 'before']]]),
    'MGA 999' => $rule(['allOf' => [['anyOf' => 'MGA 201', 'timing' => 'before'], 'not a group', ['anyOf' => [], 'timing' => 'same'], ['anyOf' => [['x' => 1]], 'timing' => 'before']], 'minimumCredits' => 'many']),
    'MGA 998' => $rule(['allOf' => 'MGA 201']),
];
$flow3 = [
    'program' => ['name' => 'Accounting', 'degreeType' => 'BS', 'catalogYear' => 2026],
    'academicProgress' => ['earnedCredits' => 3],
    'scheduledCourses' => [
        $course(['courseCode' => 'MGA 201', 'status' => 'completed', 'grade' => 'A']),
        $course(['courseCode' => 'MTH 136', 'title' => 'Math A', 'status' => 'completed', 'grade' => 'B']),
    ],
    'terms' => [['key' => 'year-3-fall', 'label' => 'Year 3 · Fall', 'courses' => [
        $required('ECO 405', 'Econ A'), $required('ECO 480', 'Econ B'), $required('MGA 999', 'Odd One'), $required('MGA 998', 'Odd Two'),
    ]]],
];
$odd = flowAiSummarizeFlowsheet($flow3, $weird);
$oddBy = [];
foreach ($odd['remainingRequired'] as $item) $oddBy[$item['code']] = $item;
assertSummary($oddBy['ECO 405']['prereq']['state'] === 'missing' && $oddBy['ECO 405']['prereq']['missing'] === ['MTH 121 or MTH 131 or MTH 136 and MTH 137'], 'a "both courses" combination is shown as A and B and needs both');
$bothDone = flowAiSummarizeFlowsheet(array_replace_recursive($flow3, ['scheduledCourses' => [2 => $course(['courseCode' => 'MTH 137', 'status' => 'completed', 'grade' => 'B'])]]), $weird);
$bothBy = [];
foreach ($bothDone['remainingRequired'] as $item) $bothBy[$item['code']] = $item;
assertSummary($bothBy['ECO 405']['prereq']['state'] === 'ready', 'finishing both courses of a combination meets the requirement');
assertSummary($oddBy['ECO 480']['prereq']['missing'] === ['STA 301 and STA 302 or ECO 380'], 'nested combination objects are read for their course codes');
assertSummary($oddBy['MGA 999']['prereq']['state'] === 'ready' && $oddBy['MGA 998']['prereq']['state'] === 'ready', 'malformed rule parts are ignored without warnings');
$text2 = flowAiSummaryToText($odd + ['profile' => []]);
assertSummary(strpos($text2, 'Odd One') !== false, 'summary text is produced for odd rules');
restore_error_handler();
exit($failures ? 1 : 0);
