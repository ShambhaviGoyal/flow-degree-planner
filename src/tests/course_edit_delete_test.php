<?php
require __DIR__ . '/../backend/features/courses/course_catalog.php';
$failures = 0;
function checkEdit(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}
function throwsWhile(callable $action, string $class): ?string {
    try { $action(); return null; }
    catch (Throwable $e) { return $e instanceof $class ? $e->getMessage() : null; }
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE courses (course_id INTEGER PRIMARY KEY AUTOINCREMENT, course_code TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL, credits INTEGER NOT NULL, professor TEXT NOT NULL, meeting_time TEXT NOT NULL,
    location TEXT NOT NULL, description TEXT, created_by INTEGER);
CREATE TABLE student_course_favorites (student_id INTEGER, course_id INTEGER NOT NULL
    REFERENCES courses (course_id) ON DELETE CASCADE);
CREATE TABLE degree_program_courses (program_id INTEGER, course_id INTEGER NOT NULL
    REFERENCES courses (course_id) ON DELETE CASCADE)');
$input = ['courseCode'=>'CSE 115', 'title'=>'Introduction to Computer Science I', 'credits'=>'4',
    'professor'=>'Jane Smith', 'meetingTime'=>'MWF 9:00 AM', 'location'=>'Davis 101'];
$cse115 = addCourse($pdo, validateCourse($input), 7)['id'];
$mth141 = addCourse($pdo, validateCourse(array_replace($input, ['courseCode'=>'MTH 141', 'title'=>'Calculus I'])), 7)['id'];

// Bug: invalid course chosen
foreach (['', 'abc', '0', '-2', '1.5', ['1']] as $bad) {
    $label = is_array($bad) ? 'a list' : "\"$bad\"";
    checkEdit(throwsWhile(function () use ($bad) { parseCourseId($bad); }, InvalidArgumentException::class) !== null, "rejects course choice $label");
}
checkEdit(parseCourseId((string)$cse115) === $cse115, 'accepts a real course number');

// Bug: edits not saved
$updated = updateCourse($pdo, $cse115, validateCourse(array_replace($input, ['title'=>'Intro to CS I',
    'credits'=>'3', 'professor'=>'Henry Smith', 'meetingTime'=>'TTh 1:00 PM', 'location'=>'Knox 20',
    'description'=>'Programming basics.'])));
$row = $pdo->query("SELECT * FROM courses WHERE course_id = $cse115")->fetch(PDO::FETCH_ASSOC);
checkEdit($row['title'] === 'Intro to CS I' && (int)$row['credits'] === 3 && $row['professor'] === 'Henry Smith'
    && $row['meeting_time'] === 'TTh 1:00 PM' && $row['location'] === 'Knox 20'
    && $row['description'] === 'Programming basics.', 'saves every edited field');
checkEdit($updated['title'] === 'Intro to CS I' && $updated['id'] === $cse115, 'returns the edited course');
checkEdit((int)$row['created_by'] === 7, 'keeps the advisor who originally added the course');
updateCourse($pdo, $cse115, validateCourse(array_replace($input, ['description'=>''])));
checkEdit($pdo->query("SELECT description FROM courses WHERE course_id = $cse115")->fetchColumn() === null, 'clearing the description stores it as empty');
checkEdit(updateCourse($pdo, $cse115, validateCourse($input))['courseCode'] === 'CSE 115', 'saving without changing the course ID works');
updateCourse($pdo, $cse115, validateCourse(array_replace($input, ['courseCode'=>'cse116'])));
checkEdit($pdo->query("SELECT course_code FROM courses WHERE course_id = $cse115")->fetchColumn() === 'CSE 116', 'changes and normalizes the course ID');
updateCourse($pdo, $cse115, validateCourse($input));

// Bug: edit creates a duplicate
$message = throwsWhile(function () use ($pdo, $cse115, $input) {
    updateCourse($pdo, $cse115, validateCourse(array_replace($input, ['courseCode'=>'mth 141'])));
}, DuplicateCourseException::class);
checkEdit($message === 'Another course already uses this course ID.', 'rejects changing to another course\'s ID');
checkEdit($pdo->query("SELECT course_code FROM courses WHERE course_id = $cse115")->fetchColumn() === 'CSE 115', 'leaves the course unchanged after a rejected edit');

// Bug: editing a course that is gone
$message = throwsWhile(function () use ($pdo, $input) { updateCourse($pdo, 9999, validateCourse($input)); }, CourseNotFoundException::class);
checkEdit($message === 'This course no longer exists.', 'rejects editing a course that does not exist');
checkEdit((int)$pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() === 2, 'editing a missing course adds nothing');

// Bug: SQL injection through an edit
$attack = "x'); DROP TABLE courses;--";
updateCourse($pdo, $mth141, validateCourse(array_replace($input, ['courseCode'=>'MTH 141', 'title'=>$attack])));
checkEdit($pdo->query("SELECT title FROM courses WHERE course_id = $mth141")->fetchColumn() === $attack, 'stores an injection attempt in an edit as plain text');

// Bug: delete removes the wrong data or leaves links behind
$pdo->exec("INSERT INTO student_course_favorites VALUES (1, $cse115), (1, $mth141)");
$pdo->exec("INSERT INTO degree_program_courses VALUES (1, $cse115), (1, $mth141)");
deleteCourse($pdo, $cse115);
checkEdit($pdo->query("SELECT COUNT(*) FROM courses WHERE course_id = $cse115")->fetchColumn() == 0, 'deletes the chosen course');
checkEdit(listCourses($pdo)[0]['courseCode'] === 'MTH 141' && count(listCourses($pdo)) === 1, 'keeps every other course');
checkEdit($pdo->query("SELECT COUNT(*) FROM student_course_favorites WHERE course_id = $cse115")->fetchColumn() == 0
    && $pdo->query("SELECT COUNT(*) FROM student_course_favorites")->fetchColumn() == 1, 'removes the deleted course from student favorites only');
checkEdit($pdo->query("SELECT COUNT(*) FROM degree_program_courses WHERE course_id = $cse115")->fetchColumn() == 0
    && $pdo->query("SELECT COUNT(*) FROM degree_program_courses")->fetchColumn() == 1, 'removes the deleted course from degree programs only');
$message = throwsWhile(function () use ($pdo, $cse115) { deleteCourse($pdo, $cse115); }, CourseNotFoundException::class);
checkEdit($message === 'This course no longer exists.', 'deleting the same course twice reports it no longer exists');

echo $failures === 0 ? "All course edit and delete tests passed.\n" : "$failures course edit and delete test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
