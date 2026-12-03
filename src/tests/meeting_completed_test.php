<?php
require __DIR__ . '/../backend/features/appointments/scheduling.php';
$failed = 0;
function completedCheck(bool $ok, string $message): void { global $failed; echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n"; $failed += !$ok; }
function requestRow(string $status, string $date, int $start = 4, int $end = 5): array {
    return ['request_id' => 1, 'advisor_id' => 1, 'advisor_email' => 'a@buffalo.edu', 'status' => $status, 'meeting_date' => $date,
        'start_block' => $start, 'end_block' => $end, 'meeting_mode' => 'online', 'notes' => ''];
}
$eastern = new DateTimeZone('America/New_York');
$yesterday = (new DateTimeImmutable('now', $eastern))->modify('-1 day')->format('Y-m-d');
$tomorrow = (new DateTimeImmutable('now', $eastern))->modify('+1 day')->format('Y-m-d');
completedCheck(blockMeeting(requestRow('accepted', $yesterday))['status'] === 'Completed', 'an accepted meeting that already ended is Completed');
completedCheck(blockMeeting(requestRow('accepted', $tomorrow))['status'] === 'Scheduled', 'an accepted meeting in the future stays Scheduled');
completedCheck(blockMeeting(requestRow('pending', $yesterday))['status'] === 'Requested', 'a past request nobody accepted stays Requested');
completedCheck(blockMeeting(requestRow('denied', $yesterday))['status'] === 'Denied', 'a past denied meeting stays Denied');
completedCheck(blockMeeting(requestRow('cancelled', $yesterday))['status'] === 'Cancelled', 'a past cancelled meeting stays Cancelled');

// The advisor's meeting list keeps ended accepted meetings, as Completed, and drops stale requests.
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,email TEXT);CREATE TABLE students(student_id INTEGER PRIMARY KEY,user_id INTEGER,first_name TEXT,last_name TEXT);CREATE TABLE advisor_availability(advisor_id INTEGER,available_date TEXT,block_index INTEGER,PRIMARY KEY(advisor_id,available_date,block_index));CREATE TABLE appointment_requests(request_id INTEGER PRIMARY KEY AUTOINCREMENT,advisor_id INTEGER,student_user_id INTEGER,meeting_date TEXT,start_block INTEGER,end_block INTEGER,meeting_mode TEXT,building TEXT,room TEXT,notes TEXT,status TEXT);INSERT INTO users VALUES(1,'advisor','advisor@buffalo.edu'),(2,'student','student@buffalo.edu');INSERT INTO students VALUES(1,2,'Alex','Student');");
$insert = $pdo->prepare("INSERT INTO appointment_requests(advisor_id,student_user_id,meeting_date,start_block,end_block,meeting_mode,notes,status) VALUES(1,2,?,4,5,'online','',?)");
$insert->execute([$yesterday, 'accepted']);
$insert->execute([$yesterday, 'pending']);
$insert->execute([$tomorrow, 'accepted']);
$list = blockCalendarData($pdo, 1, 'advisor')['requests'];
$byStatus = array_count_values(array_column($list, 'status'));
completedCheck(count($list) === 2 && ($byStatus['Completed'] ?? 0) === 1 && ($byStatus['Scheduled'] ?? 0) === 1, 'advisor list has the ended meeting as Completed and the future one, but not the stale request');
exit($failed ? 1 : 0);
