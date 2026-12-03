<?php
declare(strict_types=1);
require __DIR__.'/../backend/features/student-flowsheet/v5_student_plan.php';
require __DIR__.'/../backend/features/degree-plan/degree_plan.php';
$fail = 0;
function v5Check(bool $ok, string $description): void {
    global $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ').$description."\n";
    if (!$ok) $fail++;
}
function v5Throws(callable $run, string $description): void {
    try { $run(); v5Check(false, $description); }
    catch (InvalidArgumentException) { v5Check(true, $description); }
}
v5Check(v5TermYear(2025,'Spring',1,'Spring')===2025 && v5TermYear(2025,'Spring',1,'Fall')===2025 && v5TermYear(2025,'Fall',1,'Spring')===2026,'Spring/Fall admission mapping');
$requirements = [
    ['id'=>'requirement-one','eligibleCourses'=>[['id'=>20],['id'=>21]]],
    ['id'=>'requirement-two','eligibleCourses'=>[['id'=>21],['id'=>22]]],
];
v5Check(v5ValidateChoices(['requirement-one'=>20],$requirements,[],[]) === ['requirement-one'=>20], 'eligible requirement choice is accepted');
v5Throws(fn()=>v5ValidateChoices(['requirement-one'=>99],$requirements,[],[]), 'unknown eligible-course ID rejected');
v5Throws(fn()=>v5ValidateChoices(['requirement-one'=>20,'requirement-two'=>20],$requirements,[],[]), 'duplicate choice rejected');
v5Throws(fn()=>v5ValidateChoices(['requirement-one'=>20],$requirements,[],[['course_id'=>20]]), 'choice cannot double-count mapped course');
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) {
    echo '[SKIP] SQLite integration: PDO SQLite unavailable on this machine. Run on Mac.\n';
    exit($fail ? 1 : 0);
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec('CREATE TABLE students(student_id INTEGER PRIMARY KEY);
CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits INT);
CREATE TABLE student_flowsheet_snapshots(student_id INT,program_id INT,snapshot_json TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,plan_initialized_at TEXT DEFAULT NULL,PRIMARY KEY(student_id,program_id),FOREIGN KEY(student_id) REFERENCES students(student_id) ON DELETE CASCADE);
CREATE TABLE student_requirement_choices(student_id INT,program_id INT,requirement_key TEXT,course_id INT,PRIMARY KEY(student_id,program_id,requirement_key),FOREIGN KEY(student_id,program_id) REFERENCES student_flowsheet_snapshots(student_id,program_id) ON DELETE CASCADE,FOREIGN KEY(course_id) REFERENCES courses(course_id));
CREATE TABLE advisor_final_grades (student_id INTEGER, course_id INTEGER, credits INTEGER);
    CREATE TABLE student_degree_plan(student_id INT,course_id INT,term TEXT,year INT,status TEXT,grade TEXT NULL,comments TEXT NULL,PRIMARY KEY(student_id,course_id),FOREIGN KEY(student_id) REFERENCES students(student_id),FOREIGN KEY(course_id) REFERENCES courses(course_id));
INSERT INTO students VALUES(1),(2);
INSERT INTO courses VALUES(10,"MGA 201","Accounting",3),(20,"ECO 181","Economics",3),(21,"MGQ 201","Stats",3);
');
require_once __DIR__.'/fixtures/relational_snapshot_schema.php';
installRelationalSnapshotSchema($pdo);
$live = ['courses'=>[['course_id'=>10,'year_number'=>1,'semester'=>'Spring']], 'requirements'=>$requirements];
$stored = v5Snapshot($pdo,1,15,$live);
v5Check($stored===$live,'student snapshot created');
v5Check(v5Snapshot($pdo,1,15,['courses'=>[],'requirements'=>[]])===$live,'advisor edits do not overwrite existing snapshot');
v5Check(v5Snapshot($pdo,1,16,['courses'=>[],'requirements'=>[]])!==$live,'switching programs uses independent snapshot');
v5Check(v5Snapshot($pdo,2,15,['courses'=>[],'requirements'=>[]])!==$live,'different student has independent snapshot');
v5Check(v5EnsurePlan($pdo,1,15,$stored,2025,'Spring'),'first load seeds mapped course');
$rows=$pdo->query('SELECT course_id,term,year FROM student_degree_plan WHERE student_id=1')->fetchAll(PDO::FETCH_ASSOC);
v5Check(count($rows)===0,'initialization does not invent a past planned Spring 2025 course');
$pdo->exec('DELETE FROM student_degree_plan WHERE student_id=1 AND course_id=10');
v5Check(!v5EnsurePlan($pdo,1,15,$stored,2025,'Spring') && (int)$pdo->query('SELECT COUNT(*) FROM student_degree_plan WHERE student_id=1')->fetchColumn()===0,'refresh does not resurrect manually deleted course');
$pdo->prepare('INSERT INTO student_requirement_choices VALUES(?,?,?,?)')->execute([1,15,'requirement-one',20]);
v5Check(v5Choices($pdo,1,15)===['requirement-one'=>20] && v5Choices($pdo,1,16)===[] && v5Choices($pdo,2,15)===[],'choices isolated by student and program');
exit($fail ? 1 : 0);
