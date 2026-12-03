<?php
// Tasks #129/#130. No database writes; complements degree_plan_test.php.
require_once __DIR__ . '/../backend/features/student-flowsheet/student_flowsheet.php';
$failures = 0;
function assertFlow(bool $ok, string $label): void {
    global $failures;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . "\n";
    if (!$ok) $failures++;
}
$sample = [
    'course_id' => '11', 'course_code' => 'MGA 201',
    'title' => 'Accounting', 'credits' => '3', 'status' => 'completed',
    'grade' => 'A', 'comments' => 'Taken in Fall 2025',
];
$course = flowsheetCourse($sample, flowsheetPersonalStatus($sample), true);
assertFlow($course['id'] === 11 && $course['status'] === 'completed', 'completed plan course appears in flowsheet');
assertFlow($course['grade'] === 'A' && $course['comments'] === 'Taken in Fall 2025', 'grade and comments accompany course');
assertFlow($course['scheduled'] === true, 'personal entry marked as planned in Flow');
assertFlow(flowsheetPersonalStatus(array_replace($sample, ['grade' => 'F'])) === 'failed', 'F does not count as completed credit');
assertFlow(flowsheetPersonalStatus(array_replace($sample, ['grade' => 'W'])) === 'failed', 'withdrawn grade does not count as completed credit');
assertFlow(flowsheetPersonalStatus(array_replace($sample, ['grade' => 'P'])) === 'completed', 'passing grade can earn credit');
assertFlow(flowsheetPersonalStatus(array_replace($sample, ['status' => 'in-progress', 'grade' => null])) === 'in-progress', 'in-progress status kept');
assertFlow(flowsheetTermKey(2, 'Fall') === 'year-2-fall', 'degree-program semester key remains stable');
exit($failures ? 1 : 0);
