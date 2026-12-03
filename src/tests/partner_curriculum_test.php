<?php
declare(strict_types=1);
require __DIR__.'/../backend/features/partner-curriculum/catalog.php';
function expectPartnerCatalog(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo "PASS: $message\n";
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE partner_courses (school_key TEXT, catalog_year INTEGER, course_code TEXT, title TEXT, credits REAL, source_url TEXT);
CREATE TABLE partner_degree_programs (school_key TEXT, catalog_year INTEGER, program_name TEXT, degree_type TEXT, source_url TEXT, definition_json TEXT);
CREATE TABLE partner_degree_course_layout (school_key TEXT, catalog_year INTEGER, course_code TEXT, year_number INTEGER, semester TEXT, placement_source TEXT);
INSERT INTO partner_courses VALUES ('buffalo-state',2026,'MAT 161','Buffalo State fixture',4,'https://example.com'),('stony-brook',2026,'MAT 161','Stony Brook fixture',3,'https://example.com'),('buffalo-state',2025,'MAT 999','Old edition fixture',3,'https://example.com');
INSERT INTO partner_degree_programs VALUES ('buffalo-state',2026,'Mathematics','BA','https://example.com','{}'),('stony-brook',2026,'Engineering','BE','https://example.com','{}');
INSERT INTO partner_degree_course_layout VALUES ('buffalo-state',2026,'MAT 161',1,'Fall','suggested'),('stony-brook',2026,'MAT 161',2,'Spring','official');");
$account = ['school_key'=>'buffalo-state','role'=>'student','backup_verified_at'=>100,'affiliation_approved_at'=>200];
$result = readPartnerCurriculum($pdo, $account, 2026);
expectPartnerCatalog(count($result['courses']) === 1 && $result['courses'][0]['title'] === 'Buffalo State fixture', 'same course code in another school and older year are excluded');
expectPartnerCatalog($result['program']['program_name'] === 'Mathematics' && count($result['placements']) === 1 && $result['placements'][0]['placement_source'] === 'suggested', 'program and placement remain in the same school scope');
foreach (['school_key'=>'ub', 'backup_verified_at'=>null, 'affiliation_approved_at'=>null] as $key=>$value) {
    try { readPartnerCurriculum($pdo, array_replace($account, [$key=>$value]), 2026); }
    catch (DomainException) { expectPartnerCatalog(true, "invalid $key rejected"); continue; }
    expectPartnerCatalog(false, "invalid $key rejected");
}
require __DIR__.'/../backend/features/partner-curriculum/review.php';
$pdo->exec("CREATE TABLE partner_curriculum_review (
 school_key TEXT, catalog_year INTEGER, course_code TEXT, title TEXT, credits REAL,
 suggested_year INTEGER, suggested_semester TEXT, note TEXT, verification_status TEXT, revision INTEGER);
 INSERT INTO partner_curriculum_review VALUES
 ('buffalo-state',2026,'MAT 161','Original',4,1,'Fall','','reviewed',0),
 ('stony-brook',2026,'MAT 161','Other school',3,1,'Spring','','reviewed',0)");
$draft = ['title'=>'Edited title','credits'=>4,'suggestedYear'=>2,'suggestedSemester'=>'Spring',
    'note'=>'Check the catalog','revision'=>0,'school_key'=>'stony-brook'];
try {
    savePartnerCourseReview($pdo, $account, 2026, 'MAT 161', $draft);
    expectPartnerCatalog(false, 'students cannot edit drafts');
} catch (DomainException) {
    expectPartnerCatalog(true, 'students cannot edit drafts');
}
$advisor = array_replace($account, ['role'=>'advisor']);
savePartnerCourseReview($pdo, $advisor, 2026, 'MAT 161', $draft);
$rows = $pdo->query('SELECT title,suggested_semester,verification_status,revision FROM partner_curriculum_review ORDER BY school_key')->fetchAll(PDO::FETCH_ASSOC);
expectPartnerCatalog($rows[0]['title']==='Edited title' && $rows[0]['suggested_semester']==='Spring' &&
    $rows[0]['verification_status']==='unverified' && $rows[0]['revision']===1, 'advisor saves only to an unverified draft');
expectPartnerCatalog($rows[1]['title']==='Other school' && $rows[1]['revision']===0, 'client cannot change the school being edited');
expectPartnerCatalog(readPartnerCurriculum($pdo, $account, 2026)['courses'][0]['title']==='Buffalo State fixture', 'draft edits do not change the live audit');
try {
    savePartnerCourseReview($pdo, $advisor, 2026, 'MAT 161', $draft);
    expectPartnerCatalog(false, 'stale draft update is rejected');
} catch (RuntimeException $e) {
    expectPartnerCatalog(str_contains($e->getMessage(), 'Reload'), 'stale draft update is rejected');
}
$manifest=json_decode(file_get_contents(__DIR__.'/../database/seed/partner-schools/curriculum-review-2026.json'),true,32,JSON_THROW_ON_ERROR);
$envi = array_column($manifest['binghamton']['courses'], 'verificationStatus', 'courseCode');
expectPartnerCatalog($envi['ENVI 328']==='unverified' && $envi['ENVI 382']==='unverified', 'conflicting ENVI candidates are retained without being approved');
require __DIR__.'/../backend/features/partner-curriculum/student_plan.php';
$pdo->exec('CREATE TABLE partner_student_plans (
 account_id TEXT, school_key TEXT, catalog_year INTEGER, placements_json TEXT, revision INTEGER,
 PRIMARY KEY (account_id, school_key, catalog_year))');
$student = $account + ['registration_id'=>str_repeat('a', 48)];
$studentTwo = array_replace($student, ['registration_id'=>str_repeat('b', 48)]);
$move = ['courseCode'=>'MAT 161','yearNumber'=>2,'semester'=>'Spring'];
$saved = savePartnerStudentPlan($pdo, $student, 2026, ['revision'=>0,'moves'=>[$move]]);
expectPartnerCatalog($saved === readPartnerStudentPlan($pdo, $student, 2026), 'student move persists in database');
expectPartnerCatalog(readPartnerStudentPlan($pdo, $studentTwo, 2026)['moves'] === [], 'another student cannot see personal moves');
expectPartnerCatalog(readPartnerCurriculum($pdo, $student, 2026)['placements'][0]['semester'] === 'Fall', 'personal move leaves degree template unchanged');
try {
    savePartnerStudentPlan($pdo, $student, 2026, ['revision'=>0,'moves'=>[]]);
    expectPartnerCatalog(false, 'stale plan save rejected');
} catch (PartnerPlanConflict) { expectPartnerCatalog(true, 'stale plan save rejected'); }
try {
    savePartnerStudentPlan($pdo, $student, 2026, ['revision'=>1,'moves'=>[array_replace($move, ['courseCode'=>'MAT 999'])]]);
    expectPartnerCatalog(false, 'course outside school catalog year rejected');
} catch (InvalidArgumentException) { expectPartnerCatalog(true, 'course outside school catalog year rejected'); }
require __DIR__.'/../backend/features/partner-curriculum/import_review.php';
$imports = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$imports->exec("CREATE TABLE partner_curriculum_review (
 school_key TEXT, catalog_year INTEGER, course_code TEXT, source_url TEXT, note TEXT,
 PRIMARY KEY(school_key,catalog_year,course_code));
 CREATE TABLE courses (id INTEGER PRIMARY KEY, title TEXT);
 INSERT INTO courses VALUES (1,'Existing UB course');");
$review = loadPartnerReviewManifest(__DIR__.'/../database/seed/partner-schools/curriculum-review-2026.json');
expectPartnerCatalog(importPartnerReview($imports, $review) === ['inserted'=>160,'unchanged'=>0], 'all 160 candidates import into review staging');
$imports->exec("UPDATE partner_curriculum_review SET note='Advisor note' WHERE school_key='buffalo-state' AND course_code='MAT 161'");
expectPartnerCatalog(importPartnerReview($imports, $review) === ['inserted'=>0,'unchanged'=>160], 'repeat import does not overwrite drafts');
expectPartnerCatalog($imports->query("SELECT note FROM partner_curriculum_review WHERE school_key='buffalo-state' AND course_code='MAT 161'")->fetchColumn()==='Advisor note', 'advisor note survives repeat import');
expectPartnerCatalog($imports->query('SELECT title FROM courses')->fetchColumn()==='Existing UB course', 'import leaves the existing UB catalog alone');
require __DIR__.'/../backend/features/partner-curriculum/publish_course.php';
$pdo->exec('ALTER TABLE partner_curriculum_review ADD COLUMN source_url TEXT');
$release = array_replace($draft, ['revision'=>1,'title'=>'Calculus I',
    'confirmed'=>true,'sourceUrl'=>'https://catalog.buffalostate.edu/courses/MAT161']);
foreach (['confirmed'=>false,'sourceUrl'=>'https://catalog.buffalostate.edu.example.org/MAT161'] as $field=>$value) {
    try {
        publishPartnerCourse($pdo, $advisor, 2026, 'MAT 161', array_replace($release, [$field=>$value]));
        expectPartnerCatalog(false, "publishing rejects invalid $field");
    } catch (InvalidArgumentException) { expectPartnerCatalog(true, "publishing rejects invalid $field"); }
}
publishPartnerCourse($pdo, $advisor, 2026, 'MAT 161', $release);
$published = readPartnerCurriculum($pdo, $account, 2026);
expectPartnerCatalog($published['courses'][0]['title']==='Calculus I' && $published['placements'][0]['semester']==='Spring', 'reviewed course and placement published together');
$other = readPartnerCurriculum($pdo, array_replace($account,['school_key'=>'stony-brook']), 2026);
expectPartnerCatalog($other['courses'][0]['title']==='Stony Brook fixture', 'publishing leaves other schools unchanged');
