<?php

declare(strict_types=1);
require_once __DIR__ . '/../backend/features/advisor-relationships/relationships.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "advisor relationships tests skipped (pdo_sqlite unavailable)\n";
    exit(0);
}

function arAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT NOT NULL, role TEXT NOT NULL);");
$pdo->exec("CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER, first_name TEXT, last_name TEXT, preferred_name TEXT, email TEXT);");
$pdo->exec("CREATE TABLE advisor_profiles (advisor_profile_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER UNIQUE, first_name TEXT, last_name TEXT, department TEXT, office_number TEXT);");
$pdo->exec("CREATE TABLE student_programs (program_id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER, program_type TEXT, program_name TEXT, status TEXT);");
$pdo->exec("CREATE TABLE student_advisor_requests (request_id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER NOT NULL, advisor_user_id INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'Pending', requested_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_at TEXT);");
$pdo->exec("CREATE TABLE student_advisor_relationships (student_id INTEGER PRIMARY KEY, advisor_user_id INTEGER NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);");

$pdo->exec("INSERT INTO users(id,email,role) VALUES (1,'student@buffalo.edu','student'),(10,'a@buffalo.edu','advisor'),(11,'b@buffalo.edu','advisor')");
$pdo->exec("INSERT INTO students(student_id,user_id,first_name,last_name,preferred_name,email) VALUES (4,1,'Maya','Chen','Maya','student@buffalo.edu')");
$pdo->exec("INSERT INTO advisor_profiles(user_id,first_name,last_name,department,office_number) VALUES (10,'Emily','Chen','School of Management','201'),(11,'Daniel','Smith','Finance','202')");
$pdo->exec("INSERT INTO student_programs(student_id,program_type,program_name,status) VALUES (4,'Major','Accounting','Active')");

arAssert(advisorRelationshipStudentId($pdo, 1) === 4, 'student identity should resolve');
arAssert(count(advisorRelationshipAvailableAdvisors($pdo)) === 2, 'two advisors should be available');

$requestA = advisorRelationshipCreateRequest($pdo, 4, 10);
arAssert($requestA > 0, 'student request should be created');
arAssert(advisorRelationshipPendingRequest($pdo, 4)['advisorId'] === 10, 'request should be pending for advisor A');
$arows = advisorRelationshipPendingForAdvisor($pdo, 10);
arAssert(count($arows) === 1 && $arows[0]['studentId'] === 4, 'advisor A should see only their pending request');
arAssert(count(advisorRelationshipPendingForAdvisor($pdo, 11)) === 0, 'advisor B should not see advisor A request');

$duplicateRejected = false;
try { advisorRelationshipCreateRequest($pdo, 4, 11); } catch (DomainException $e) { $duplicateRejected = true; }
arAssert($duplicateRejected, 'student should not create a second request while one is pending');

advisorRelationshipDecideRequest($pdo, 10, $requestA, 'accept');
$current = advisorRelationshipCurrentAdvisor($pdo, 4);
arAssert($current !== null && $current['id'] === 10, 'accept should create the active relationship');
arAssert(advisorCanViewStudentFlowsheet($pdo, 10, 4), 'accepted advisor should have flowsheet access');
arAssert(!advisorCanViewStudentFlowsheet($pdo, 11, 4), 'unrelated advisor should not have flowsheet access');
arAssert(count(advisorRelationshipCurrentStudents($pdo, 10)) === 1, 'accepted student should appear in current students');

$requestB = advisorRelationshipCreateRequest($pdo, 4, 11);
$wrongAdvisorRejected = false;
try { advisorRelationshipDecideRequest($pdo, 10, $requestB, 'accept'); } catch (OutOfBoundsException $e) { $wrongAdvisorRejected = true; }
arAssert($wrongAdvisorRejected, 'an advisor must not decide another advisor request');
advisorRelationshipDecideRequest($pdo, 11, $requestB, 'accept');
arAssert(advisorRelationshipCurrentAdvisor($pdo, 4)['id'] === 11, 'accepting a change should replace the old advisor');
arAssert(!advisorCanViewStudentFlowsheet($pdo, 10, 4), 'old advisor access should be revoked');
arAssert(advisorCanViewStudentFlowsheet($pdo, 11, 4), 'new advisor should have flowsheet access');

$requestC = advisorRelationshipCreateRequest($pdo, 4, 10);
advisorRelationshipDecideRequest($pdo, 10, $requestC, 'decline');
arAssert(advisorRelationshipCurrentAdvisor($pdo, 4)['id'] === 11, 'declining a change should preserve the current advisor');
arAssert(advisorRelationshipLatestRequest($pdo, 4)['status'] === 'Declined', 'declined request should remain visible as declined');

echo "advisor relationships tests passed\n";
