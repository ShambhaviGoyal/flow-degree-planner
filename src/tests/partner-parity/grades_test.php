<?php
require_once __DIR__ . '/../../backend/features/advisor-grades/advisor_grades.php';
require_once __DIR__ . '/../../backend/features/school-runtime/database.php';

// Exercise canonical grade functions against three namespaces in one test database.
class GradesSchoolFixture extends PDO
{
    public function __construct(private string $school) { parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }
    public function prepare(string $query, array $options = []): PDOStatement|false { return parent::prepare(schoolRuntimeSql($query, $this->school), $options); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
        $query = schoolRuntimeSql($query, $this->school);
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
}
function gradesCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
foreach (array_keys(FLOW_SCHOOL_DIRECTORY) as $school) {
    $pdo = new GradesSchoolFixture($school);
    foreach (array_keys(FLOW_SCHOOL_DIRECTORY) as $other) {
        $prefix = schoolRuntimeTablePrefix($other);
        $pdo->exec("CREATE TABLE {$prefix}students (student_id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT);
          CREATE TABLE {$prefix}student_advisor_relationships (student_id INTEGER, advisor_user_id INTEGER);
          CREATE TABLE {$prefix}courses (course_id INTEGER, course_code TEXT, title TEXT, credits REAL);
          CREATE TABLE {$prefix}student_degree_plan (student_id INTEGER, course_id INTEGER, term TEXT, year INTEGER, status TEXT, grade TEXT, comments TEXT);
          CREATE TABLE {$prefix}advisor_final_grades (student_id INTEGER, course_id INTEGER, credits REAL, advisor_user_id INTEGER);
          INSERT INTO {$prefix}students VALUES (1, '$other', 'Student');
          INSERT INTO {$prefix}student_advisor_relationships VALUES (1, 7);
          INSERT INTO {$prefix}courses VALUES (10, 'TEST 101', 'Test course', 3);
          INSERT INTO {$prefix}student_degree_plan VALUES (1, 10, 'Spring', 2026, 'in-progress', NULL, 'Preserve this note');");
    }
    gradesCheck(advisorGradeStudents($pdo, 7)[0]['name'] === "$school Student", 'Student list crossed school boundary');
    try { advisorGradeEntries($pdo, 8, 1); throw new LogicException('Wrong advisor was allowed'); }
    catch (AdvisorGradeAccessException $expected) {}
    finalizeAdvisorGrades($pdo, 7, 1, 'Spring', 2026, [['courseId' => '10', 'grade' => 'A']]);
    foreach (array_keys(FLOW_SCHOOL_DIRECTORY) as $other) {
        $prefix = schoolRuntimeTablePrefix($other);
        // Raw read is deliberate: inspect all namespaces without the application's mapper.
        $raw = new ReflectionMethod(PDO::class, 'query');
        $grade = $raw->invoke($pdo, "SELECT grade FROM {$prefix}student_degree_plan")->fetchColumn();
        gradesCheck($grade === ($other === $school ? 'A' : null), 'Grade save crossed school boundary');
    }
    gradesCheck(listDegreePlan($pdo, 1)[0]['gradeLocked'] === true, 'Final grade not locked');
    echo "[PASS] $school: assigned students, advisor access, final grade, lock and three-school isolation\n";
}
