<?php
require __DIR__ . '/../backend/features/courses/student_catalog.php';

$failures = 0;
function checkStudentCourse(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}

checkStudentCourse(studentCourseAccessStatus([]) === 401, 'requires a login');
checkStudentCourse(studentCourseAccessStatus(['user_id' => 7, 'role' => 'advisor']) === 403, 'rejects advisors');
checkStudentCourse(studentCourseAccessStatus(['user_id' => 7, 'role' => 'student']) === null, 'allows students');
checkStudentCourse(studentCourseAccessStatus(['user_id' => 'bad', 'role' => 'student']) === 401, 'requires a valid session user ID');
checkStudentCourse(studentCourseCsrfValid(['course_favorites_csrf' => 'token'], 'token'), 'accepts the catalog CSRF token');
checkStudentCourse(!studentCourseCsrfValid(['course_favorites_csrf' => 'token'], 'other'), 'rejects a wrong CSRF token');
foreach ([null, 0, '0', '-1', '1abc', '999999999999999999999999', ['1']] as $badId) {
    checkStudentCourse(parseStudentCourseId($badId) === null, 'rejects an invalid course ID');
}
checkStudentCourse(parseStudentCourseId('12') === 12, 'accepts a positive course ID');

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE NOT NULL);
    CREATE TABLE courses (course_id INTEGER PRIMARY KEY, course_code TEXT, title TEXT,
        credits INTEGER, professor TEXT, meeting_time TEXT, location TEXT, description TEXT);
    CREATE TABLE student_course_favorites (student_id INTEGER NOT NULL, course_id INTEGER NOT NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (student_id, course_id),
        FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
        FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE CASCADE);
    INSERT INTO students (student_id, user_id) VALUES (101, 7), (102, 8);
    INSERT INTO courses (course_id, course_code, title, credits, professor, meeting_time, location, description)
        VALUES (1, "CSE 115", "Intro", 4, "Prof A", "MWF", "Davis", NULL),
               (2, "MTH 141", "Calculus", 4, "Prof B", "TR", "Norton", "Limits and derivatives.");');

checkStudentCourse(studentIdForCourseUser($pdo, 7) === 101, 'resolves student ID through users.id');
checkStudentCourse(studentIdForCourseUser($pdo, 9) === null, 'does not select another student by fallback');
$courses = listStudentCourses($pdo, 101);
checkStudentCourse(count($courses) === 2 && $courses[0]['id'] === 1
    && $courses[0]['description'] === null && $courses[0]['isFavorite'] === false,
    'lists courses with a nullable description and initial favorite state');
checkStudentCourse($courses[1]['description'] === 'Limits and derivatives.', 'returns an existing description');

addStudentCourseFavorite($pdo, 101, 1);
$courses = listStudentCourses($pdo, 101);
checkStudentCourse($courses[0]['isFavorite'] === true && $courses[1]['isFavorite'] === false,
    'marks only the saved course as favorite');
checkStudentCourse(count(listStudentCourses($pdo, 101, true)) === 1
    && listStudentCourses($pdo, 101, true)[0]['id'] === 1,
    'filters to the current student favorites');
checkStudentCourse(count(listStudentCourses($pdo, 102, true)) === 0,
    'does not expose favorites to another student');

try {
    addStudentCourseFavorite($pdo, 101, 1);
    checkStudentCourse(false, 'rejects duplicate favorites');
} catch (StudentFavoriteConflictException $error) {
    checkStudentCourse(true, 'rejects duplicate favorites');
}
try {
    addStudentCourseFavorite($pdo, 101, 999);
    checkStudentCourse(false, 'rejects a missing course');
} catch (StudentCourseNotFoundException $error) {
    checkStudentCourse(true, 'rejects a missing course');
}

addStudentCourseFavorite($pdo, 102, 1);
removeStudentCourseFavorite($pdo, 101, 1);
checkStudentCourse(count(listStudentCourses($pdo, 101, true)) === 0
    && count(listStudentCourses($pdo, 102, true)) === 1,
    'removes only the current student favorite');
try {
    removeStudentCourseFavorite($pdo, 101, 1);
    checkStudentCourse(false, 'reports a missing favorite');
} catch (StudentFavoriteNotFoundException $error) {
    checkStudentCourse(true, 'reports a missing favorite');
}

$pdo->exec('DELETE FROM courses WHERE course_id = 1');
checkStudentCourse(count(listStudentCourses($pdo, 102, true)) === 0,
    'course deletion cascades to favorites');

echo $failures === 0 ? "All student course tests passed.\n" : "$failures student course test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
