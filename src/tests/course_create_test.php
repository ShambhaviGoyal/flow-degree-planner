<?php
require __DIR__ . '/../backend/features/courses/course_catalog.php';
$failures = 0;
function checkCourse(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}
function rejectsCourse(array $input): bool {
    try { validateCourse($input); return false; }
    catch (InvalidArgumentException $e) { return true; }
}
$input = ['courseCode'=>'CSE 115', 'title'=>'Introduction to Computer Science I', 'credits'=>'4',
    'professor'=>'Jane Smith', 'meetingTime'=>'MWF 9:00 AM', 'location'=>'Davis 101'];

// Bug: missing fields saved
foreach (array_keys($input) as $key) {
    checkCourse(rejectsCourse(array_replace($input, [$key=>'   '])), "rejects empty $key");
}
checkCourse(rejectsCourse(array_replace($input, ['title'=>['not', 'text']])), 'rejects non-text title');

// Bug: bad credits accepted
foreach (['abc', '0', '-3', '13', '4.5'] as $credits) {
    checkCourse(rejectsCourse(array_replace($input, ['credits'=>$credits])), "rejects credits \"$credits\"");
}
checkCourse(validateCourse($input)['credits'] === 4, 'accepts credits "4" as a number');

// Bug: bad course code accepted
checkCourse(rejectsCourse(array_replace($input, ['courseCode'=>'CSE115X!!'])), 'rejects course ID "CSE115X!!"');
checkCourse(validateCourse($input)['courseCode'] === 'CSE 115', 'accepts course ID "CSE 115"');
checkCourse(validateCourse(array_replace($input, ['courseCode'=>' cse115 ']))['courseCode'] === 'CSE 115', 'normalizes " cse115 " to "CSE 115"');

// Bug: too-long input saved
checkCourse(rejectsCourse(array_replace($input, ['title'=>str_repeat('x', 151)])), 'rejects a title over 150 characters');
checkCourse(!rejectsCourse(array_replace($input, ['title'=>str_repeat('x', 150)])), 'accepts a title of exactly 150 characters');

// Bug: description handled incorrectly
checkCourse(validateCourse($input)['description'] === '', 'accepts a course with no description');
checkCourse(rejectsCourse(array_replace($input, ['description'=>str_repeat('x', 2001)])), 'rejects a description over 2000 characters');
checkCourse(!rejectsCourse(array_replace($input, ['description'=>str_repeat('x', 2000)])), 'accepts a description of exactly 2000 characters');
checkCourse(rejectsCourse(array_replace($input, ['description'=>['not', 'text']])), 'rejects a non-text description');
checkCourse(validateCourse(array_replace($input, ['description'=>"  Line one.\nLine two.  "]))['description'] === "Line one.\nLine two.", 'trims a description but keeps its line breaks');

// Bug: only advisors and admins may manage courses
checkCourse(courseAccessStatus([]) === 401, 'returns 401 when nobody is logged in');
checkCourse(courseAccessStatus(['user_id'=>1, 'role'=>'student']) === 403, 'returns 403 for a student');
checkCourse(courseAccessStatus(['user_id'=>1, 'role'=>'advisor']) === null, 'allows an advisor');
checkCourse(courseAccessStatus(['user_id'=>1, 'role'=>'admin']) === null, 'allows an admin');

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE courses (course_id INTEGER PRIMARY KEY AUTOINCREMENT, course_code TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL, credits INTEGER NOT NULL, professor TEXT NOT NULL, meeting_time TEXT NOT NULL,
    location TEXT NOT NULL, description TEXT, created_by INTEGER)');

// Bug: course not stored
$course = addCourse($pdo, validateCourse($input), 7);
$row = $pdo->query('SELECT * FROM courses')->fetch(PDO::FETCH_ASSOC);
checkCourse((int)$pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() === 1, 'inserts exactly one row');
checkCourse($row['course_code'] === 'CSE 115' && $row['title'] === 'Introduction to Computer Science I'
    && (int)$row['credits'] === 4 && $row['professor'] === 'Jane Smith' && $row['meeting_time'] === 'MWF 9:00 AM'
    && $row['location'] === 'Davis 101' && (int)$row['created_by'] === 7, 'stores every field and the advisor who added it');
checkCourse($course['courseCode'] === 'CSE 115' && $course['id'] === (int)$row['course_id'], 'returns the saved course');
checkCourse(listCourses($pdo)[0]['title'] === 'Introduction to Computer Science I', 'lists the new course');

// Bug: duplicate course allowed
foreach (['CSE 115', 'cse 115'] as $code) {
    try {
        addCourse($pdo, validateCourse(array_replace($input, ['courseCode'=>$code])), 7);
        checkCourse(false, "rejects duplicate \"$code\"");
    } catch (DuplicateCourseException $e) {
        checkCourse($e->getMessage() === 'This course already exists.', "rejects duplicate \"$code\"");
    }
}
checkCourse((int)$pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() === 1, 'keeps one row after duplicates');

// Bug: SQL injection
$attack = "x'); DROP TABLE courses;--";
addCourse($pdo, validateCourse(array_replace($input, ['courseCode'=>'MTH 141', 'title'=>$attack])), 7);
$stored = $pdo->query("SELECT title FROM courses WHERE course_code = 'MTH 141'")->fetchColumn();
checkCourse($stored === $attack, 'stores an injection attempt as plain text');
checkCourse(count(listCourses($pdo)) === 2, 'courses table still exists after injection attempt');

// Bug: description not stored or listed
$description = 'Provides the fundamentals of computer science.';
$course = addCourse($pdo, validateCourse(array_replace($input, ['courseCode'=>'CSE 197', 'description'=>$description])), 7);
$stored = $pdo->query("SELECT description FROM courses WHERE course_code = 'CSE 197'")->fetchColumn();
checkCourse($stored === $description && $course['description'] === $description, 'stores and returns a description');
$listed = array_column(listCourses($pdo), 'description', 'courseCode');
checkCourse($listed['CSE 197'] === $description, 'lists a course with its description');
$stored = $pdo->query("SELECT description FROM courses WHERE course_code = 'CSE 115'")->fetchColumn();
checkCourse($stored === null && $listed['CSE 115'] === '', 'stores an empty description as NULL and lists it as ""');
$pdo->exec("INSERT INTO courses (course_code, title, credits, professor, meeting_time, location)
    VALUES ('MTH 142', 'Calculus II', 4, 'Old Row', 'TTh 1:00 PM', 'Capen 10')");
$listed = array_column(listCourses($pdo), 'description', 'courseCode');
checkCourse($listed['MTH 142'] === '', 'lists courses added before descriptions existed');

echo $failures === 0 ? "All course tests passed.\n" : "$failures course test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
