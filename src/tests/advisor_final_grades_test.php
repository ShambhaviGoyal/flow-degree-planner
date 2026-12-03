<?php
require __DIR__ . '/../backend/features/advisor-grades/advisor_grades.php';
require __DIR__ . '/../backend/features/student-flowsheet/student_flowsheet.php';

function checkFinalGrade(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
    echo "[PASS] $message\n";
}

function rejectFinalGrade(callable $action, string $expected): void
{
    try {
        $action();
    } catch (Throwable $error) {
        if (!$error instanceof $expected) throw $error;
        return;
    }
    throw new RuntimeException("Expected $expected");
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec(<<<SQL
    PRAGMA foreign_keys = ON;
    CREATE TABLE students (student_id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT);
    CREATE TABLE courses (course_id INTEGER PRIMARY KEY, course_code TEXT, title TEXT, credits DECIMAL(4,1));
    CREATE TABLE student_degree_plan (student_id INTEGER, course_id INTEGER, term TEXT, year INTEGER, status TEXT, grade TEXT, comments TEXT, PRIMARY KEY (student_id, course_id), FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE CASCADE);
    CREATE TABLE student_course_schedule (student_id INTEGER, course_id INTEGER, term_label TEXT, academic_year INTEGER);
    CREATE TABLE student_advisor_relationships (student_id INTEGER PRIMARY KEY, advisor_user_id INTEGER);
    CREATE TABLE advisor_final_grades (student_id INTEGER, course_id INTEGER, credits DECIMAL(4,1), advisor_user_id INTEGER, PRIMARY KEY (student_id, course_id), FOREIGN KEY (student_id, course_id) REFERENCES student_degree_plan(student_id, course_id) ON DELETE RESTRICT, FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE RESTRICT);
    INSERT INTO students VALUES (1, 'Test', 'Student'), (2, 'Other', 'Student');
    INSERT INTO student_advisor_relationships VALUES (1, 7), (2, 8);
    INSERT INTO courses VALUES (10, 'CSE 115', 'Intro', 3.5), (11, 'MTH 141', 'Calculus', 3);
    INSERT INTO student_degree_plan VALUES
        (1, 10, 'Fall', 2026, 'completed', 'A', 'Student note'),
        (1, 11, 'Spring', 2026, 'in-progress', NULL, NULL),
        (2, 10, 'Fall', 2026, 'in-progress', NULL, NULL);
    SQL);

$grade = ['courseId' => '10', 'grade' => 'B'];
checkFinalGrade(array_column(advisorGradeStudents($pdo, 7), 'id') === [1], 'Advisor lists only assigned students');
rejectFinalGrade(fn() => advisorGradeEntries($pdo, 7, 2), AdvisorGradeAccessException::class);
rejectFinalGrade(fn() => finalizeAdvisorGrades($pdo, 8, 1, 'Fall', 2026, [$grade]), AdvisorGradeAccessException::class);
rejectFinalGrade(fn() => finalizeAdvisorGrades($pdo, 7, 1, 'Fall', 2026, [$grade, ['courseId' => '11', 'grade' => 'A']]), DegreePlanConflictException::class);
checkFinalGrade($pdo->query('SELECT COUNT(*) FROM advisor_final_grades')->fetchColumn() === 0, 'A mismatched semester rolls back the entire submission');

finalizeAdvisorGrades($pdo, 7, 1, 'Fall', 2026, [$grade]);
$pdo->exec('UPDATE courses SET credits = 5 WHERE course_id = 10');
$byId = array_column(listDegreePlan($pdo, 1), null, 'id');
$entry = $byId[10];
checkFinalGrade($entry['grade'] === 'B' && $entry['gradeLocked'] && $entry['credits'] === 3.5 && $entry['comments'] === 'Student note', 'Final grade and original credits reach Degree Plan, Courses, and GPA Calculator');

$flowRows = array_column(flowsheetStudentPlans($pdo, 1), null, 'course_id');
$tile = flowsheetCourse($flowRows[10], flowsheetPersonalStatus($flowRows[10]), true);
checkFinalGrade($tile['gradeLocked'] && $tile['grade'] === 'B' && $tile['credits'] === 3.5, 'Flowsheet uses the same final grade and credits');

rejectFinalGrade(fn() => saveDegreePlanEntry($pdo, 1, [10, 'Spring', 2027, 'completed', 'A', ''], true), DegreePlanGradeLockedException::class);
rejectFinalGrade(fn() => removeDegreePlanEntry($pdo, 1, 10), DegreePlanGradeLockedException::class);
rejectFinalGrade(fn() => finalizeAdvisorGrades($pdo, 7, 1, 'Fall', 2026, [['courseId' => '10', 'grade' => 'A']]), DegreePlanGradeLockedException::class);
rejectFinalGrade(fn() => $pdo->exec('DELETE FROM courses WHERE course_id = 10'), PDOException::class);
checkFinalGrade(listDegreePlan($pdo, 2)[0]['gradeLocked'] === false, 'Finalization affects only the intended student');
checkFinalGrade(array_column(listDegreePlan($pdo, 1), 'grade', 'id')[10] === 'B', 'Rejected edits, moves, and deletes preserve the final grade');

$pdo->exec('UPDATE student_advisor_relationships SET advisor_user_id = 8 WHERE student_id = 1');
checkFinalGrade(advisorGradeStudents($pdo, 7) === [], 'Changing advisors removes the student from the previous advisor’s list');
rejectFinalGrade(fn() => advisorGradeEntries($pdo, 7, 1), AdvisorGradeAccessException::class);
rejectFinalGrade(fn() => finalizeAdvisorGrades($pdo, 7, 1, 'Spring', 2026, [['courseId' => '11', 'grade' => 'A']]), AdvisorGradeAccessException::class);
finalizeAdvisorGrades($pdo, 8, 1, 'Spring', 2026, [['courseId' => '11', 'grade' => 'A']]);
checkFinalGrade(array_column(listDegreePlan($pdo, 1), 'grade', 'id') === [11 => 'A', 10 => 'B'], 'The new advisor can finalize outstanding grades and earlier final grades are preserved');
