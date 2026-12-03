<?php
declare(strict_types=1);
require __DIR__.'/../backend/features/student-flowsheet/v5_student_plan.php';
require __DIR__.'/fixtures/relational_snapshot_schema.php';
function storageCheck(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('[FAIL] '.$label);
    echo '[PASS] '.$label."\n";
}
function storageRejects(callable $run,string $label): void {
    try { $run(); } catch (Throwable $e) { storageCheck(true,$label); return; }
    throw new RuntimeException('[FAIL] '.$label);
}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON;
CREATE TABLE students(student_id INTEGER PRIMARY KEY);
INSERT INTO students VALUES(1),(2),(3);
CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits REAL);
INSERT INTO courses VALUES(10,"CSE 115","Original intro",3.5),(20,"CSE 116","Original option",4);
CREATE TABLE student_flowsheet_snapshots(student_id INT,program_id INT,snapshot_json TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,plan_initialized_at TEXT DEFAULT NULL,PRIMARY KEY(student_id,program_id),FOREIGN KEY(student_id) REFERENCES students(student_id) ON DELETE CASCADE);
CREATE TABLE student_requirement_choices(student_id INT,program_id INT,requirement_key TEXT,course_id INT,PRIMARY KEY(student_id,program_id,requirement_key),FOREIGN KEY(student_id,program_id) REFERENCES student_flowsheet_snapshots(student_id,program_id) ON DELETE CASCADE);
CREATE TABLE advisor_final_grades (student_id INTEGER, course_id INTEGER, credits INTEGER);
    CREATE TABLE student_degree_plan(student_id INT,course_id INT,term TEXT,year INT,status TEXT,grade TEXT,comments TEXT,PRIMARY KEY(student_id,course_id));
INSERT INTO student_degree_plan VALUES(1,20,"Fall",2026,"completed","A","Keep this note");
CREATE TABLE student_flowsheet_preferences(student_id INT,admission_term TEXT,admission_year INT);
INSERT INTO student_flowsheet_preferences VALUES(1,"Spring",2026);');
installRelationalSnapshotSchema($pdo);
$option=['id'=>20,'courseCode'=>'CSE 116','title'=>'Original option','credits'=>4,'professor'=>'','meetingTime'=>'','location'=>'','description'=>'Frozen option description'];
$live=['courses'=>[['course_id'=>10,'course_code'=>'CSE 115','title'=>'Original intro','credits'=>3.5,'professor'=>null,'meeting_time'=>null,'location'=>null,'description'=>'Frozen intro','prerequisites'=>'CSE 100','created_by'=>7,'created_at'=>'2026-01-01 10:00:00','year_number'=>1,'semester'=>'Spring']],
    'requirements'=>[['id'=>'requirement-elective','requirementName'=>'Technical elective','description'=>'Keep the exact frozen option set','credits'=>null,'creditMinimum'=>3.5,'creditMaximum'=>4,'status'=>'required','yearNumber'=>2,'semester'=>'Fall','includedSpecificCourses'=>[$option],'excludedCourses'=>[],'eligibleCourses'=>[$option]]],
    'admissionTerm'=>'Spring'];
$saved=v5Snapshot($pdo,1,5,$live);
storageCheck($saved==$live,'New relational snapshot reconstructs all curriculum facts');
storageCheck($pdo->query('SELECT snapshot_json FROM student_flowsheet_snapshots WHERE student_id=1 AND program_id=5')->fetchColumn()===null,'New snapshot has no JSON document');
storageCheck((float)$pdo->query('SELECT credits FROM student_flowsheet_snapshot_courses WHERE course_id=10')->fetchColumn()===3.5,'Fractional credits are directly queryable');
storageCheck($pdo->query('SELECT name FROM student_flowsheet_snapshot_requirements')->fetchColumn()==='Technical elective','Requirement name is directly queryable');
storageCheck((int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshot_courses')->fetchColumn()===2,'Shared eligible/included facts are stored once per frozen course');
storageCheck((int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshot_options')->fetchColumn()===2,'Eligibility and explicit inclusion have separate queryable links');
storageCheck($saved['courses'][0]['professor']===null && array_key_exists('credits',$saved['requirements'][0]) && $saved['requirements'][0]['credits']===null,'Null facts remain distinguishable from missing fields');
$pdo->exec('UPDATE courses SET title="Changed by advisor"; DELETE FROM courses WHERE course_id=10');
storageCheck(v5Snapshot($pdo,1,5,['courses'=>[],'requirements'=>[]])==$live,'Catalog edits/deletions and changed templates do not rewrite frozen facts');
storageCheck(v5EnsurePlan($pdo,1,5,$saved,2026,'Spring'),'Relational snapshot seeds planned courses once');
$pdo->exec('DELETE FROM student_degree_plan WHERE student_id=1 AND course_id=10');
storageCheck(!v5EnsurePlan($pdo,1,5,$saved,2026,'Spring'),'Refresh does not recreate removed personal courses');
storageCheck($pdo->query('SELECT grade||comments FROM student_degree_plan WHERE course_id=20')->fetchColumn()==='AKeep this note','Seeding preserves personal grades and comments');
$empty=['courses'=>[],'requirements'=>[]];
storageCheck(v5Snapshot($pdo,2,5,$empty)===$empty && v5Snapshot($pdo,1,6,$empty)===$empty,'Students and programs have independent relational snapshots');
$legacyInsert=$pdo->prepare('INSERT INTO student_flowsheet_snapshots(student_id,program_id,snapshot_json,created_at,plan_initialized_at) VALUES(?,?,?,"2026-01-01","2026-02-01")');
$legacy=json_encode($live,JSON_THROW_ON_ERROR);
$legacyInsert->execute([1,7,$legacy]);
$pdo->exec("INSERT INTO student_requirement_choices VALUES(1,7,'requirement-elective',20)");
storageCheck(snapshotRead($pdo,1,7)===$live,'Legacy snapshot remains readable before conversion');
storageCheck(snapshotBackfill($pdo,1,7),'Legacy backfill converts the frozen snapshot');
storageCheck(snapshotRead($pdo,1,7)==$live,'Backfill round-trips admission, placements, descriptions, credits and option sets');
storageCheck(!snapshotBackfill($pdo,1,7),'Rerunning backfill is a no-op');
storageCheck($pdo->query('SELECT snapshot_json FROM student_flowsheet_snapshots WHERE program_id=7')->fetchColumn()===$legacy,'Original JSON remains intact for recovery');
storageCheck($pdo->query('SELECT created_at||plan_initialized_at FROM student_flowsheet_snapshots WHERE program_id=7')->fetchColumn()==='2026-01-012026-02-01','Conversion preserves creation and plan-initialization markers');
storageCheck(v5Choices($pdo,1,7)===['requirement-elective'=>20],'Conversion preserves elective selections');
storageCheck($pdo->query('SELECT admission_term||admission_year FROM student_flowsheet_preferences')->fetchColumn()==='Spring2026','Conversion leaves admission preferences untouched');
$pdo->exec('UPDATE student_flowsheet_snapshots SET snapshot_json="not json" WHERE program_id=7');
storageCheck(snapshotRead($pdo,1,7)==$live,'Converted reads depend on relational rows, not the legacy document');
$legacyInsert->execute([2,8,'not json']);
storageRejects(fn()=>snapshotBackfill($pdo,2,8),'Malformed legacy JSON is rejected without replacing it with a live template');
storageCheck($pdo->query('SELECT normalized_at FROM student_flowsheet_snapshots WHERE program_id=8')->fetchColumn()===null,'Malformed snapshot remains unconverted');
$unknown=$live; $unknown['unrecognizedField']='must not disappear';
$legacyInsert->execute([2,9,json_encode($unknown)]);
storageRejects(fn()=>snapshotBackfill($pdo,2,9),'Unknown legacy fields stop conversion rather than being silently discarded');
storageCheck((int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshot_courses WHERE program_id=9')->fetchColumn()===0,'Failed validation writes no child rows');
$conflict=$live; $conflict['requirements'][0]['eligibleCourses'][0]['title']='Different frozen title';
storageRejects(fn()=>v5Snapshot($pdo,2,10,$conflict),'Conflicting frozen course facts are rejected');
storageCheck((int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshots WHERE program_id=10')->fetchColumn()===0,'Failed create rolls back the header too');
$pdo->exec("CREATE TRIGGER snapshot_option_failure BEFORE INSERT ON student_flowsheet_snapshot_options WHEN NEW.program_id IN (11,12) BEGIN SELECT RAISE(ABORT,'forced option failure'); END;");
storageRejects(fn()=>v5Snapshot($pdo,2,11,$live),'Mid-write option failure aborts new snapshot');
storageCheck((int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshots WHERE program_id=11')->fetchColumn()===0 && (int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshot_courses WHERE program_id=11')->fetchColumn()===0,'Mid-write failure leaves no partial snapshot');
$legacyInsert->execute([2,12,$legacy]);
storageRejects(fn()=>snapshotBackfill($pdo,2,12),'Mid-backfill failure rolls back child rows');
storageCheck($pdo->query('SELECT normalized_at FROM student_flowsheet_snapshots WHERE program_id=12')->fetchColumn()===null && (int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshot_courses WHERE program_id=12')->fetchColumn()===0,'Legacy snapshot remains active after conversion failure');
$pdo->beginTransaction();
v5Snapshot($pdo,3,13,$live);
storageCheck($pdo->inTransaction(),'Snapshot create does not commit the caller transaction');
$pdo->rollBack();
storageCheck(snapshotRead($pdo,3,13)===null,'Outer transaction rollback removes the whole snapshot');
$pdo->beginTransaction();
storageRejects(fn()=>snapshotBackfill($pdo,2,12),'Failed conversion inside caller transaction rolls back to its savepoint');
storageCheck($pdo->inTransaction() && (int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshot_courses WHERE program_id=12')->fetchColumn()===0,'Nested conversion preserves caller transaction without partial rows');
$pdo->rollBack();
storageRejects(fn()=>$pdo->exec("INSERT INTO student_flowsheet_snapshot_options VALUES(2,5,'missing','eligible',0,20,1)"),'Foreign keys reject cross-snapshot/orphan option links');
$pdo->exec('DELETE FROM students WHERE student_id=1');
storageCheck((int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshot_courses WHERE student_id=1')->fetchColumn()===0 && (int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshot_requirements WHERE student_id=1')->fetchColumn()===0 && (int)$pdo->query('SELECT COUNT(*) FROM student_flowsheet_snapshot_options WHERE student_id=1')->fetchColumn()===0,'Student deletion cascades frozen rows and option links');
echo "All relational snapshot assertions passed.\n";
