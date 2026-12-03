<?php

require __DIR__ . '/../backend/features/student-transcript/transcript.php';
require __DIR__ . '/../backend/features/advisor-grades/advisor_grades.php';

$pdo = new PDO('sqlite::memory:');
$pdo->exec(<<<SQL
    CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER, first_name TEXT, last_name TEXT, university_id TEXT);
    CREATE TABLE courses (course_id INTEGER PRIMARY KEY, course_code TEXT, title TEXT, credits DECIMAL(4,1));
    CREATE TABLE student_degree_plan (student_id INTEGER, course_id INTEGER, term TEXT, year INTEGER, status TEXT, grade TEXT, comments TEXT);
    CREATE TABLE student_advisor_relationships (student_id INTEGER PRIMARY KEY, advisor_user_id INTEGER);
    CREATE TABLE advisor_final_grades (student_id INTEGER, course_id INTEGER, credits DECIMAL(4,1), advisor_user_id INTEGER);
    INSERT INTO students VALUES (1, 100, 'Test', 'Student', '00001234'), (2, 200, 'Other', 'Student', NULL);
    INSERT INTO student_advisor_relationships VALUES (1, 7);
    INSERT INTO courses VALUES (10, 'CSE 115', 'Intro', 3.5), (11, 'CSE 116', 'Programming', 4),
        (12, 'CSE 220', 'Systems', 4), (13, 'CSE 250', 'Algorithms', 4), (14, 'MTH 141', 'Calculus', 4);
    INSERT INTO student_degree_plan VALUES
        (1, 10, 'Spring', 2026, 'completed', 'A', 'Private note'),
        (1, 11, 'Fall', 2026, 'in-progress', NULL, NULL),
        (1, 12, 'Spring', 2027, 'planned', NULL, NULL),
        (1, 13, 'Spring', 2026, 'completed', 'A', NULL),
        (2, 14, 'Fall', 2026, 'in-progress', NULL, NULL);
    SQL);

finalizeAdvisorGrades($pdo, 7, 1, 'Spring', 2026, [['courseId' => '10', 'grade' => 'B']]);
$pdo->exec('UPDATE courses SET credits = 5 WHERE course_id = 10');

$expected = [
    'studentName' => 'Test Student',
    'studentUniversityId' => '00001234',
    'schoolName' => 'University at Buffalo',
    'terms' => [
        ['term' => 'Spring', 'year' => 2026, 'courses' => [
            ['id' => 10, 'courseCode' => 'CSE 115', 'title' => 'Intro', 'credits' => 3.5, 'status' => 'completed', 'grade' => 'B'],
        ]],
        ['term' => 'Fall', 'year' => 2026, 'courses' => [
            ['id' => 11, 'courseCode' => 'CSE 116', 'title' => 'Programming', 'credits' => 4, 'status' => 'in-progress', 'grade' => null],
        ]],
    ],
];
if (loadStudentTranscript($pdo, 100) !== $expected || loadStudentTranscript($pdo, 999) !== null) {
    throw new RuntimeException('Transcript must include only the student’s finalized grades and in-progress courses.');
}
echo "[PASS] Transcript scopes data to the session user and preserves finalized grades and credits.\n";
