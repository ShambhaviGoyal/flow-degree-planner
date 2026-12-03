<?php
/** Run locally: php src/tests/student_flowsheet_admission_publishing_test.php */
declare(strict_types=1);
require __DIR__.'/../backend/features/student-flowsheet/student_flowsheet.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] Install/enable PDO SQLite to run student admission integration tests.\n";
    exit(0);
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec(<<<'SQL'
CREATE TABLE courses(course_id INTEGER PRIMARY KEY, course_code TEXT, title TEXT, credits REAL,
    professor TEXT, meeting_time TEXT, location TEXT, description TEXT, prerequisites TEXT);
INSERT INTO courses VALUES
 (1,'CSE 115','Intro CS',4,'','','','',''),
 (2,'CSE 116','Intro II',4,'','','','','');
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY,program_name TEXT,degree_type TEXT,
    catalog_year INTEGER,status TEXT NOT NULL);
INSERT INTO degree_programs VALUES
 (10,'Computer Science','Bachelor of Science',2026,'published'),
 (11,'Computer Science','Bachelor of Science',2026,'draft'),
 (12,'Computer Science','Bachelor of Science',2027,'draft');
CREATE TABLE degree_program_courses(program_id INT,course_id INT,PRIMARY KEY(program_id,course_id));
INSERT INTO degree_program_courses VALUES(10,1),(11,2);
CREATE TABLE degree_program_builder(program_id INT PRIMARY KEY,definition_json TEXT);
INSERT INTO degree_program_builder VALUES(10,'{"requirements":[],"placements":[]}');
CREATE TABLE degree_program_admission_versions(program_id INT,admission_term TEXT,definition_json TEXT,PRIMARY KEY(program_id,admission_term));
INSERT INTO degree_program_admission_versions VALUES
 (10,'Fall','{"courseIds":[1],"requirements":[],"placements":[{"itemId":"course-1","yearNumber":1,"semester":"Fall"}]}'),
 (10,'Spring','{"courseIds":[2],"requirements":[],"placements":[{"itemId":"course-2","yearNumber":1,"semester":"Spring"}]}');
CREATE TABLE student_flowsheet_snapshots(student_id INT,program_id INT,snapshot_json TEXT,
 plan_initialized_at TEXT DEFAULT NULL,PRIMARY KEY(student_id,program_id));
SQL);
require_once __DIR__.'/fixtures/relational_snapshot_schema.php';
installRelationalSnapshotSchema($pdo);
function admissionTest(bool $truth, string $label): void {
    if (!$truth) throw new RuntimeException('[FAIL] '.$label);
    echo '[PASS] '.$label."\n";
}
$major = ['program_name' => 'Computer Science BS', 'catalog_year' => '2026'];
admissionTest(flowsheetDegreeProgramId($pdo,$major)===10, 'only published program resolves when drafts share identity');
admissionTest(flowsheetDegreeProgramId($pdo,['program_name'=>'Computer Science BS','catalog_year'=>'2027'])===null,
    'an unpublished year is invisible to the student');
$fall = flowsheetPublishedTemplate($pdo, 10, 'Fall');
$spring = flowsheetPublishedTemplate($pdo, 10, 'Spring');
admissionTest(count($fall['courses']) === 1 && (int)$fall['courses'][0]['course_id'] === 1,
    'Fall admission receives the Fall course');
admissionTest(count($spring['courses']) === 1 && (int)$spring['courses'][0]['course_id'] === 2,
    'Spring admission receives the separate Spring course');
admissionTest($fall['courses'][0]['semester'] === 'Fall' && $spring['courses'][0]['semester'] === 'Spring',
    'semester placements are read from the chosen admission definition');
try {
    flowsheetPublishedTemplate($pdo, 11, 'Spring');
    admissionTest(false, 'draft template cannot be served');
} catch (DegreeProgramNotFoundException $ignored) {
    admissionTest(true, 'draft template cannot be served');
}
admissionTest(flowsheetExistingSnapshot($pdo,7,10)===null,'unconfirmed student has no frozen snapshot');
$saved=v5Snapshot($pdo,7,10,$spring);
admissionTest((int)$saved['courses'][0]['course_id']===2,'Spring cohort snapshot is created');
admissionTest(flowsheetExistingSnapshot($pdo,7,10)===$saved,'snapshot is retrievable');
admissionTest(v5Snapshot($pdo,7,10,$fall)===$saved,'later Fall preview cannot replace frozen Spring snapshot');
echo "All admission publishing integration assertions passed.\n";
