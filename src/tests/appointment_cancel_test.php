<?php
// Cancelling meetings: who may cancel, what becomes free again, and what the endpoint requires.
require __DIR__ . '/../backend/features/appointments/scheduling.php';
require __DIR__ . '/../backend/features/meeting-records/records.php';
$failed = 0;
function cancelCheck(bool $ok, string $message): void { global $failed; echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n"; $failed += !$ok; }
function cancelThrows(callable $f, string $class, string $message): ?string {
    try { $f(); cancelCheck(false, $message); return null; }
    catch (Throwable $e) { cancelCheck($e instanceof $class, $message); return $e->getMessage(); }
}
function cancelSchema(bool $withCancelColumns): PDO {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $extra = $withCancelColumns ? ',cancelled_by TEXT,cancelled_at TEXT,cancel_reason TEXT' : '';
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,email TEXT);
        CREATE TABLE students(student_id INTEGER PRIMARY KEY,user_id INTEGER,first_name TEXT,last_name TEXT,preferred_name TEXT);
        CREATE TABLE advisor_availability(advisor_id INTEGER,available_date TEXT,block_index INTEGER,PRIMARY KEY(advisor_id,available_date,block_index));
        CREATE TABLE appointment_requests(request_id INTEGER PRIMARY KEY AUTOINCREMENT,advisor_id INTEGER,student_user_id INTEGER,meeting_date TEXT,start_block INTEGER,end_block INTEGER,meeting_mode TEXT,building TEXT,room TEXT,notes TEXT,status TEXT$extra);
        INSERT INTO users VALUES(1,'advisor','advisor@buffalo.edu'),(2,'student','student@buffalo.edu'),(3,'student','other@buffalo.edu'),(4,'advisor','otheradvisor@buffalo.edu');
        INSERT INTO students VALUES(1,2,'Alex','Student',NULL),(2,3,'Other','Student',NULL);");
    return $pdo;
}
$date = (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->modify('+3 days')->format('Y-m-d');
$slot = blockSlotId(1, $date, 4);
$book = fn(PDO $p, int $student) => requestAppointment($p, $student, ['slotId' => $slot, 'mode' => 'Online']);
$status = fn(PDO $p, int $id) => $p->query("SELECT status FROM appointment_requests WHERE request_id=$id")->fetchColumn();

// Bug: cancelling crashes on a database that has not had migration 027 yet
$old = cancelSchema(false);
publishAvailability($old, 1, [$date . ':4']);
$oldId = $book($old, 2);
cancelCheck(!supportsCancellation($old), 'detects a database without the cancellation columns');
$message = cancelThrows(fn() => cancelAppointment($old, 2, 'student', $oldId), InvalidArgumentException::class, 'reports that cancelling is not available yet');
cancelCheck($message === 'Cancelling meetings is not available yet.' && $status($old, $oldId) === 'pending', 'an old database is left untouched');

$pdo = cancelSchema(true);
publishAvailability($pdo, 1, [$date . ':4', $date . ':5']);
publishAvailability($pdo, 4, [$date . ':4']);
cancelCheck(supportsCancellation($pdo), 'detects the cancellation columns');

// Bug: a student cannot cancel their own pending request
$id = $book($pdo, 2);
$details = cancelAppointment($pdo, 2, 'student', $id, '  Class conflict  ');
$row = $pdo->query("SELECT * FROM appointment_requests WHERE request_id=$id")->fetch();
cancelCheck($row['status'] === 'cancelled' && $row['cancelled_by'] === 'student' && $row['cancel_reason'] === 'Class conflict' && $row['cancelled_at'] !== null, 'a student cancels their pending request and the reason is saved trimmed');
cancelCheck($details['advisorId'] === 1 && $details['studentUserId'] === 2 && $details['previousStatus'] === 'pending' && $details['cancelledBy'] === 'student', 'returns the details a notification will need');

// Bug: the cancelled time stays blocked, or the advisor still sees the request
cancelCheck(count(blockCalendarData($pdo, 1, 'advisor')['requests']) === 0, 'the advisor no longer sees a cancelled request');
cancelCheck(in_array($slot, array_column(blockCalendarData($pdo, 3, 'student')['slots'], 'id'), true), 'the time is open for booking again');
$rebooked = $book($pdo, 3);
cancelCheck($rebooked > $id && $status($pdo, $rebooked) === 'pending', 'another student can book the freed time');
cancelAppointment($pdo, 3, 'student', $rebooked);

// Bug: an advisor cannot cancel an accepted meeting, or the student is not told why
$accepted = $book($pdo, 2);
decideAppointment($pdo, 1, $accepted, 'Scheduled');
cancelAppointment($pdo, 1, 'advisor', $accepted, 'Out sick');
$meeting = array_values(array_filter(blockCalendarData($pdo, 2, 'student')['appointments'], fn($m) => $m['id'] === $accepted))[0];
cancelCheck($status($pdo, $accepted) === 'cancelled' && $meeting['status'] === 'Cancelled' && $meeting['cancelledBy'] === 'advisor' && $meeting['cancelReason'] === 'Out sick', 'an advisor cancels an accepted meeting and the student sees who and why');
cancelCheck(count(blockCalendarData($pdo, 1, 'advisor')['requests']) === 0, 'a cancelled accepted meeting leaves the advisor list');

// Bug: someone cancels a meeting that is not theirs, or learns that it exists
$mine = $book($pdo, 2);
decideAppointment($pdo, 1, $mine, 'Scheduled');
$m1 = cancelThrows(fn() => cancelAppointment($pdo, 3, 'student', $mine), AppointmentConflict::class, 'another student cannot cancel it');
$m2 = cancelThrows(fn() => cancelAppointment($pdo, 4, 'advisor', $mine), AppointmentConflict::class, 'another advisor cannot cancel it');
$m3 = cancelThrows(fn() => cancelAppointment($pdo, 2, 'advisor', $mine), AppointmentConflict::class, 'a student id cannot be used as an advisor');
$m4 = cancelThrows(fn() => cancelAppointment($pdo, 2, 'student', 9999), AppointmentConflict::class, 'a meeting that does not exist cannot be cancelled');
cancelCheck(count(array_unique([$m1, $m2, $m3, $m4])) === 1, 'not yours and does not exist give the same message');
cancelCheck($status($pdo, $mine) === 'accepted', 'the meeting is still accepted after those attempts');

// Bug: repeated or invalid cancellations change the record
cancelAppointment($pdo, 2, 'student', $mine);
cancelThrows(fn() => cancelAppointment($pdo, 2, 'student', $mine), AppointmentConflict::class, 'a cancelled meeting cannot be cancelled again');
cancelThrows(fn() => decideAppointment($pdo, 1, $mine, 'Scheduled'), AppointmentConflict::class, 'a cancelled request cannot be accepted');
$denied = $book($pdo, 2);
decideAppointment($pdo, 1, $denied, 'Denied');
cancelThrows(fn() => cancelAppointment($pdo, 2, 'student', $denied), AppointmentConflict::class, 'a denied request cannot be cancelled');
cancelThrows(fn() => cancelAppointment($pdo, 2, 'student', 0), InvalidArgumentException::class, 'rejects meeting id 0');
cancelThrows(fn() => cancelAppointment($pdo, 2, 'admin', $denied), InvalidArgumentException::class, 'rejects an unknown role');

// Bug: past meetings can be cancelled
$pdo->exec("INSERT INTO appointment_requests(advisor_id,student_user_id,meeting_date,start_block,end_block,meeting_mode,notes,status) VALUES(1,2,'2020-01-06',4,5,'online','','accepted')");
$past = (int)$pdo->lastInsertId();
cancelThrows(fn() => cancelAppointment($pdo, 2, 'student', $past), AppointmentConflict::class, 'a past meeting cannot be cancelled');
cancelCheck($status($pdo, $past) === 'accepted', 'a past meeting keeps its status');

// Bug: the reason is unsafe, too long, or mangled
$fresh = fn() => $book($pdo, 2);
foreach ([['<script>alert(1)</script>', '<script>alert(1)</script>'], ["'; DROP TABLE appointment_requests; --", "'; DROP TABLE appointment_requests; --"], ["a\x00b\x07c", 'abc'], ["line one\nline two", "line one\nline two"]] as [$input, $expected]) {
    $r = $fresh();
    cancelAppointment($pdo, 2, 'student', $r, $input);
    cancelCheck($pdo->query("SELECT cancel_reason FROM appointment_requests WHERE request_id=$r")->fetchColumn() === $expected, 'stores the reason as plain text: ' . json_encode($expected));
}
$r = $fresh();
cancelThrows(fn() => cancelAppointment($pdo, 2, 'student', $r, str_repeat('x', 501)), InvalidArgumentException::class, 'rejects a reason over 500 characters');
cancelThrows(fn() => cancelAppointment($pdo, 2, 'student', $r, ['x']), InvalidArgumentException::class, 'rejects a reason that is not text');
cancelThrows(fn() => cancelAppointment($pdo, 2, 'student', $r, "\xB1\x31"), InvalidArgumentException::class, 'rejects a reason that is not valid text encoding');
cancelCheck($status($pdo, $r) === 'pending', 'a rejected reason leaves the meeting unchanged');
cancelAppointment($pdo, 2, 'student', $r, '   ');
cancelCheck($pdo->query("SELECT cancel_reason FROM appointment_requests WHERE request_id=$r")->fetchColumn() === null, 'a blank reason is stored as nothing');
cancelCheck($pdo->query('SELECT COUNT(*) FROM appointment_requests')->fetchColumn() > 5, 'attack text in a reason never touched the table');

// Bug: a failed update leaves a half-cancelled meeting
$r = $fresh();
$pdo->exec("CREATE TRIGGER fail_cancel BEFORE UPDATE ON appointment_requests WHEN NEW.status='cancelled' BEGIN SELECT RAISE(ABORT,'forced failure'); END;");
cancelThrows(fn() => cancelAppointment($pdo, 2, 'student', $r), PDOException::class, 'reports an update failure');
cancelCheck(!$pdo->inTransaction() && $status($pdo, $r) === 'pending', 'rolls back and leaves the meeting pending');
$pdo->exec('DROP TRIGGER fail_cancel');
cancelAppointment($pdo, 2, 'student', $r);

// Bug: notes or summaries can be written on a cancelled meeting
$cancelledRecord = ownedMeetings($pdo, ['id' => 2, 'role' => 'student'], $mine);
cancelCheck($cancelledRecord[0]['status'] === 'Cancelled' && $cancelledRecord[0]['canWrite'] === false, 'meeting records treat a cancelled meeting as read-only');
$keep = $book($pdo, 2);
decideAppointment($pdo, 1, $keep, 'Scheduled');
cancelCheck(ownedMeetings($pdo, ['id' => 2, 'role' => 'student'], $keep)[0]['canWrite'] === true, 'a scheduled meeting is still writable');

// Bug: the cancel endpoint skips the session, role or CSRF checks (run as separate requests)
function cancelRequest(string $script, string $method, array $session, array $post, ?string $token): array {
    $file = realpath(__DIR__ . '/../backend/controllers/appointments/' . $script);
    $code = 'session_start();$_SESSION=' . var_export($session, true) . ';$_SERVER["REQUEST_METHOD"]=' . var_export($method, true)
        . ';$_SERVER["SCRIPT_FILENAME"]=' . var_export($file, true) . ';$_POST=' . var_export($post, true)
        . ($token !== null ? ';$_SERVER["HTTP_X_CSRF_TOKEN"]=' . var_export($token, true) : '')
        . ';register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();});require ' . var_export($file, true) . ';';
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -d ' . escapeshellarg('session.save_path=' . sys_get_temp_dir()) . ' -r ' . escapeshellarg($code), $lines, $exit);
    $parts = explode("\nSTATUS:", implode("\n", $lines));
    return ['body' => json_decode($parts[0], true) ?? [], 'status' => (int)($parts[1] ?? 0)];
}
$cancel = ['action' => 'cancel', 'appointmentId' => '1', 'reason' => 'x'];
$loggedOut = cancelRequest('student-appointments.php', 'POST', [], $cancel, null);
cancelCheck($loggedOut['status'] === 401, 'logged-out visitors get 401 when cancelling');
$studentOnAdvisor = cancelRequest('advisor-availability.php', 'POST', ['user_id' => 2, 'role' => 'student', 'appointments_csrf' => str_repeat('a', 64)], $cancel, str_repeat('a', 64));
cancelCheck($studentOnAdvisor['status'] === 403, 'a student cannot use the advisor endpoint to cancel');
$noToken = cancelRequest('student-appointments.php', 'POST', ['user_id' => 2, 'role' => 'student', 'appointments_csrf' => str_repeat('a', 64)], $cancel, null);
cancelCheck($noToken['status'] === 403 && ($noToken['body']['message'] ?? '') === 'Reload appointments before submitting.', 'cancelling with no CSRF token is refused');
$wrongToken = cancelRequest('advisor-availability.php', 'POST', ['user_id' => 1, 'role' => 'advisor', 'appointments_csrf' => str_repeat('a', 64)], $cancel, str_repeat('b', 64));
cancelCheck($wrongToken['status'] === 403, 'cancelling with a wrong CSRF token is refused');
$goodToken = cancelRequest('student-appointments.php', 'POST', ['user_id' => 2, 'role' => 'student', 'appointments_csrf' => str_repeat('a', 64)], $cancel, str_repeat('a', 64));
cancelCheck(!in_array($goodToken['status'], [401, 403], true), 'the right token and role get past the session and CSRF checks');
exit($failed ? 1 : 0);
