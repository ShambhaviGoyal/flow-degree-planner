<?php
require __DIR__ . '/../backend/features/degree-plan/degree_plan.php';
$failed = 0;
function checkPlan(bool $ok, string $message): void {
    global $failed;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$ok) $failed++;
}
function planThrows(callable $run, string $class, string $message): void {
    try { $run(); checkPlan(false, $message); }
    catch (Throwable $error) { checkPlan($error instanceof $class, $message); }
}
$valid = ['courseId' => '1', 'term' => 'Fall', 'year' => '2025', 'status' => 'completed', 'grade' => 'A-', 'comments' => 'Completed successfully'];
checkPlan(validateDegreePlanEntry($valid) === [1, 'Fall', 2025, 'completed', 'A-', 'Completed successfully'], 'accepts past semester completion');
foreach (['courseId' => [null, '0', '-1', '1abc', ['1']], 'term' => ['', 'Autumn', ['Fall']], 'year' => ['', '1899', '2201', '2025abc', ['2025']], 'status' => ['', 'passed', ['completed']], 'grade' => ['Z', ['A']], 'comments' => [new stdClass(), str_repeat('a', 2001)]] as $key => $values) {
    foreach ($values as $value) planThrows(fn() => validateDegreePlanEntry(array_replace($valid, [$key => $value])), InvalidArgumentException::class, "rejects invalid $key");
}
foreach (['planned', 'in-progress'] as $status) {
    $input = array_replace($valid, ['status' => $status, 'grade' => '', 'year' => '2027']);
    checkPlan(validateDegreePlanEntry($input)[3] === $status, "accepts $status with empty grade");
}
foreach (['', '   ', null] as $missingGrade) {
    planThrows(
        fn() => validateDegreePlanEntry(array_replace($valid, ['grade' => $missingGrade])),
        InvalidArgumentException::class,
        'rejects completed course without a final grade'
    );
}
checkPlan(validateDegreePlanEntry($valid)[4] === 'A-', 'accepts completed course with a final grade');
planThrows(fn() => validateDegreePlanEntry(array_replace($valid, ['status' => 'planned'])), InvalidArgumentException::class, 'rejects a grade for planned courses');
checkPlan(validateDegreePlanEntry(array_replace($valid, ['comments' => '课程很好']))[5] === '课程很好', 'accepts Unicode comments');
checkPlan(validateDegreePlanEntry(array_replace($valid, ['grade' => 'a+']))[4] === 'A+', 'normalizes letter grade');
checkPlan(degreePlanCsrfValid(['degree_plan_csrf' => 'token'], 'token'), 'accepts matching CSRF token');
checkPlan(!degreePlanCsrfValid([], 'token') && !degreePlanCsrfValid(['degree_plan_csrf' => 'token'], 'wrong'), 'rejects absent or wrong CSRF');
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE);
    CREATE TABLE courses (course_id INTEGER PRIMARY KEY, course_code TEXT, title TEXT, credits INTEGER, professor TEXT, meeting_time TEXT, location TEXT, description TEXT);
    CREATE TABLE advisor_final_grades (student_id INTEGER, course_id INTEGER, credits INTEGER);
    CREATE TABLE student_degree_plan (student_id INTEGER, course_id INTEGER, term TEXT, year INTEGER, status TEXT, grade TEXT NULL, comments TEXT NULL,
        PRIMARY KEY(student_id, course_id), FOREIGN KEY(student_id) REFERENCES students(student_id) ON DELETE CASCADE, FOREIGN KEY(course_id) REFERENCES courses(course_id) ON DELETE CASCADE);
    INSERT INTO students VALUES (101, 7), (102, 8);
    INSERT INTO courses VALUES (1, "CSE 115", "Intro", 4, "Prof", "MWF", "Davis", NULL),
        (2, "MTH 141", "Calculus", 4, "Prof B", "TR", "Norton", NULL);');
checkPlan(studentIdForCourseUser($pdo, 7) === 101 && studentIdForCourseUser($pdo, 9) === null, 'resolves only session-linked student');
checkPlan(listDegreePlan($pdo, 101) === [], 'new student has empty plan');
saveDegreePlanEntry($pdo, 101, validateDegreePlanEntry($valid), false);
$entries = listDegreePlan($pdo, 101);
checkPlan(count($entries) === 1 && $entries[0]['courseCode'] === 'CSE 115' && $entries[0]['status'] === 'completed' && $entries[0]['year'] === 2025 && $entries[0]['grade'] === 'A-' && $entries[0]['comments'] === 'Completed successfully', 'saved course and past semester persist on read');
checkPlan(listDegreePlan($pdo, 102) === [], 'another student cannot read the course');
planThrows(fn() => saveDegreePlanEntry($pdo, 101, validateDegreePlanEntry($valid), false), DegreePlanConflictException::class, 'duplicate rejected');
checkPlan(count(listDegreePlan($pdo, 101)) === 1, 'duplicate leaves one record');
planThrows(fn() => saveDegreePlanEntry($pdo, 102, [1, 'Fall', 2026, 'planned'], true), DegreePlanNotFoundException::class, 'cannot update another student plan');
planThrows(fn() => removeDegreePlanEntry($pdo, 102, 1), DegreePlanNotFoundException::class, 'cannot remove another student course');
saveDegreePlanEntry($pdo, 102, [1, 'Fall', 2026, 'planned'], false);
checkPlan(count(listDegreePlan($pdo, 102)) === 1, 'different students may plan the same course');
saveDegreePlanEntry($pdo, 101, [1, 'Fall', 2027, 'in-progress', null, 'Taking it now'], true);
saveDegreePlanEntry($pdo, 101, [1, 'Fall', 2027, 'in-progress', null, 'Taking it now'], true);
$entries = listDegreePlan($pdo, 101);
checkPlan($entries[0]['year'] === 2027 && $entries[0]['status'] === 'in-progress' && $entries[0]['grade'] === null && $entries[0]['comments'] === 'Taking it now', 'update, cleared grade and notes persist');
saveDegreePlanEntry($pdo, 101, [2, 'Spring', 2027, 'completed', 'F', 'Retake next term'], false);
$entries = listDegreePlan($pdo, 101);
checkPlan($entries[0]['id'] === 2 && $entries[1]['id'] === 1, 'same-year semesters returned chronologically');
checkPlan($entries[0]['grade'] === 'F' && $entries[0]['comments'] === 'Retake next term', 'failed grade and comments persist');
planThrows(fn() => saveDegreePlanEntry($pdo, 101, [999, 'Fall', 2026, 'planned'], false), StudentCourseNotFoundException::class, 'missing course rejected');
removeDegreePlanEntry($pdo, 101, 1);
checkPlan(count(listDegreePlan($pdo, 101)) === 1 && count(listDegreePlan($pdo, 102)) === 1, 'removal affects only owner');
planThrows(fn() => removeDegreePlanEntry($pdo, 101, 1), DegreePlanNotFoundException::class, 'repeated removal reports missing entry');
$pdo->exec('DELETE FROM courses WHERE course_id = 1');
checkPlan(listDegreePlan($pdo, 102) === [], 'catalog deletion cascades to plan');
$pdo->exec('DELETE FROM students WHERE student_id = 101');
checkPlan(listDegreePlan($pdo, 101) === [], 'student deletion cascades to plan');
exit($failed ? 1 : 0);
