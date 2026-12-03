<?php
require __DIR__ . '/../backend/features/degree-plan/degree_plan.php';

function checkGpaData(bool $matches, string $description): void
{
    if (!$matches) {
        throw new RuntimeException($description);
    }
    echo "[PASS] $description\n";
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec(<<<SQL
    CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER);
    CREATE TABLE courses (course_id INTEGER PRIMARY KEY, course_code TEXT, title TEXT, credits INTEGER);
    CREATE TABLE advisor_final_grades (student_id INTEGER, course_id INTEGER, credits INTEGER);
    CREATE TABLE student_degree_plan (student_id INTEGER, course_id INTEGER, term TEXT, year INTEGER, status TEXT, grade TEXT, comments TEXT);
    INSERT INTO students VALUES (101, 7), (102, 8), (103, 9);
    INSERT INTO courses VALUES (1, 'CSE 115', 'Intro', 4), (2, 'CSE 116', 'Computer Science II', 3);
    INSERT INTO student_degree_plan VALUES
        (101, 1, 'Spring', 2026, 'completed', 'F', NULL),
        (101, 2, 'Fall', 2026, 'in-progress', NULL, NULL),
        (102, 1, 'Fall', 2026, 'planned', NULL, NULL);
    SQL);

$fields = ['id' => true, 'courseCode' => true, 'credits' => true, 'term' => true, 'year' => true, 'status' => true, 'grade' => true];
$read = fn(int $userId): array => array_map(
    fn(array $course): array => array_intersect_key($course, $fields),
    listDegreePlan($pdo, studentIdForCourseUser($pdo, $userId))
);

checkGpaData($read(7) === [
    ['id' => 1, 'courseCode' => 'CSE 115', 'credits' => 4, 'term' => 'Spring', 'year' => 2026, 'status' => 'completed', 'grade' => 'F'],
    ['id' => 2, 'courseCode' => 'CSE 116', 'credits' => 3, 'term' => 'Fall', 'year' => 2026, 'status' => 'in-progress', 'grade' => null],
], 'GPA inputs preserve credits, terms, status, and recorded grades');
checkGpaData($read(8) === [
    ['id' => 1, 'courseCode' => 'CSE 115', 'credits' => 4, 'term' => 'Fall', 'year' => 2026, 'status' => 'planned', 'grade' => null],
], 'A different student sees only their own plan');
checkGpaData($read(9) === [], 'A student with no plan receives an empty list');
