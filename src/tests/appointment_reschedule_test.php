<?php
// Rescheduling: a student moves a meeting (all or nothing); an advisor asks a student to pick a new time.
require __DIR__ . '/../backend/features/appointments/scheduling.php';
$failed = 0;
function reCheck(bool $ok, string $message): void { global $failed; echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n"; $failed += !$ok; }
function reThrows(callable $f, string $class, string $message): ?string {
    try { $f(); reCheck(false, $message); return null; }
    catch (Throwable $e) { reCheck($e instanceof $class, $message); return $e->getMessage(); }
}
function reSchema(bool $with027, bool $with028): PDO {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $extra = ($with027 ? ',cancelled_by TEXT,cancelled_at TEXT,cancel_reason TEXT' : '') . ($with028 ? ',reschedule_requested INTEGER NOT NULL DEFAULT 0,rescheduled_from_request_id INTEGER' : '');
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,email TEXT);
        CREATE TABLE students(student_id INTEGER PRIMARY KEY,user_id INTEGER,first_name TEXT,last_name TEXT,preferred_name TEXT);
        CREATE TABLE advisor_availability(advisor_id INTEGER,available_date TEXT,block_index INTEGER,PRIMARY KEY(advisor_id,available_date,block_index));
        CREATE TABLE appointment_requests(request_id INTEGER PRIMARY KEY AUTOINCREMENT,advisor_id INTEGER,student_user_id INTEGER,meeting_date TEXT,start_block INTEGER,end_block INTEGER,meeting_mode TEXT,building TEXT,room TEXT,notes TEXT,status TEXT$extra);
        INSERT INTO users VALUES(1,'advisor','advisor@buffalo.edu'),(2,'student','student@buffalo.edu'),(3,'student','other@buffalo.edu'),(4,'advisor','otheradvisor@buffalo.edu');
        INSERT INTO students VALUES(1,2,'Alex','Student',NULL),(2,3,'Other','Student',NULL);");
    return $pdo;
}
$date = (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->modify('+3 days')->format('Y-m-d');
$slot = fn(int $row, int $advisor = 1) => blockSlotId($advisor, $date, $row);
$row = fn(PDO $p, int $id) => $p->query("SELECT * FROM appointment_requests WHERE request_id=$id")->fetch();
$count = fn(PDO $p) => (int)$p->query('SELECT COUNT(*) FROM appointment_requests')->fetchColumn();
$freshDb = function () use ($date) {
    $p = reSchema(true, true);
    publishAvailability($p, 1, [$date . ':4', $date . ':5', $date . ':6', $date . ':7']);
    publishAvailability($p, 4, [$date . ':4', $date . ':5']);
    return $p;
};

// Bug: rescheduling breaks a database that has not had migration 028 yet
foreach ([[false, false], [true, false]] as [$a, $b]) {
    $old = reSchema($a, $b);
    publishAvailability($old, 1, [$date . ':4', $date . ':5']);
    $oldId = requestAppointment($old, 2, ['slotId' => $slot(4), 'mode' => 'Online']);
    $msg = reThrows(fn() => rescheduleAppointment($old, 2, $oldId, ['slotId' => $slot(5)]), InvalidArgumentException::class, 'student reschedule reports it is not available yet (027=' . json_encode($a) . ')');
    reCheck($msg === 'Rescheduling meetings is not available yet.' && $row($old, $oldId)['status'] === 'pending' && $count($old) === 1, 'an old database is left untouched');
}
$onlyCancel = reSchema(true, false);
publishAvailability($onlyCancel, 1, [$date . ':4']);
$oc = requestAppointment($onlyCancel, 2, ['slotId' => $slot(4), 'mode' => 'Online']);
reThrows(fn() => cancelAppointment($onlyCancel, 1, 'advisor', $oc, '', true), InvalidArgumentException::class, 'asking to reschedule needs migration 028');
cancelAppointment($onlyCancel, 2, 'student', $oc);
reCheck($row($onlyCancel, $oc)['status'] === 'cancelled', 'plain cancelling still works with only migration 027');

// Bug: moving an accepted meeting loses it, or leaves two meetings
$pdo = $freshDb();
$first = requestAppointment($pdo, 2, ['slotId' => $slot(4), 'mode' => 'In person', 'building' => 'Alfiero', 'room' => '204', 'note' => 'Graduation check']);
decideAppointment($pdo, 1, $first, 'Scheduled');
$done = rescheduleAppointment($pdo, 2, $first, ['slotId' => $slot(5), 'reason' => '  Exam that day  ']);
$old = $row($pdo, $first);
$new = $row($pdo, $done['newId']);
reCheck($old['status'] === 'cancelled' && $old['cancelled_by'] === 'student' && $old['cancel_reason'] === 'Exam that day', 'the old meeting is cancelled by the student with the reason');
reCheck($new['status'] === 'pending' && (int)$new['start_block'] === 5 && (int)$new['rescheduled_from_request_id'] === $first, 'a new pending request is created and linked to the old meeting');
reCheck($new['meeting_mode'] === 'in-person' && $new['building'] === 'Alfiero' && $new['room'] === '204' && $new['notes'] === 'Graduation check', 'the new request keeps the old details when none are sent');
reCheck($done['cancelledId'] === $first && $done['advisorId'] === 1 && $done['previousStatus'] === 'accepted', 'returns the details a notification will need');
reCheck($count($pdo) === 2, 'there are exactly two rows: the cancelled one and the new one');
reCheck(in_array($slot(4), array_column(blockCalendarData($pdo, 3, 'student')['slots'], 'id'), true), 'the old time is open for other students');
reCheck(!in_array($slot(5), array_column(blockCalendarData($pdo, 3, 'student')['slots'], 'id'), true), 'the new time is reserved');
reThrows(fn() => requestAppointment($pdo, 3, ['slotId' => $slot(5), 'mode' => 'Online']), AppointmentConflict::class, 'another student cannot take the new time');
$meetings = blockCalendarData($pdo, 2, 'student')['appointments'];
$byId = array_column($meetings, null, 'id');
reCheck($byId[$first]['status'] === 'Cancelled' && $byId[$done['newId']]['status'] === 'Requested' && $byId[$done['newId']]['rescheduledFromId'] === $first, 'the student sees the old one as Cancelled and the new one as Requested, linked');
reCheck(count(blockCalendarData($pdo, 1, 'advisor')['requests']) === 1, 'the advisor now sees only the new request');

// Bug: details sent with the new time are ignored
$d2 = rescheduleAppointment($pdo, 2, $done['newId'], ['slotId' => $slot(6), 'mode' => 'Online', 'note' => 'Moved again']);
$n2 = $row($pdo, $d2['newId']);
reCheck($n2['meeting_mode'] === 'online' && $n2['building'] === null && $n2['notes'] === 'Moved again', 'a rescheduled request can be moved again and can change type and note');
reCheck($row($pdo, $done['newId'])['status'] === 'cancelled', 'a pending request can be rescheduled too');

// Bug: a failed reschedule loses the original meeting
$pdo = $freshDb();
$keep = requestAppointment($pdo, 2, ['slotId' => $slot(4), 'mode' => 'Online']);
decideAppointment($pdo, 1, $keep, 'Scheduled');
requestAppointment($pdo, 3, ['slotId' => $slot(5), 'mode' => 'Online']);
$before = $count($pdo);
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => $slot(5)]), AppointmentConflict::class, 'a time someone else holds is refused');
reCheck($row($pdo, $keep)['status'] === 'accepted' && $count($pdo) === $before, 'the original meeting stays accepted and nothing is added');
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => $slot(9)]), AppointmentConflict::class, 'a time the advisor has not published is refused');
reCheck($row($pdo, $keep)['status'] === 'accepted', 'the original meeting stays accepted after that too');
$pdo->exec("CREATE TRIGGER fail_new BEFORE INSERT ON appointment_requests BEGIN SELECT RAISE(ABORT,'forced failure'); END;");
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => $slot(6)]), PDOException::class, 'an insert failure is reported');
reCheck(!$pdo->inTransaction() && $row($pdo, $keep)['status'] === 'accepted' && $row($pdo, $keep)['cancelled_by'] === null, 'the cancel is rolled back with it');
$pdo->exec('DROP TRIGGER fail_new');

// Bug: invalid choices are accepted
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => $slot(4)]), InvalidArgumentException::class, 'moving to the same time is refused');
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => $slot(5, 4)]), InvalidArgumentException::class, 'moving to a different advisor at a different time is refused');
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => $slot(4, 4)]), InvalidArgumentException::class, 'moving to a different advisor at the same time is refused');
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => 'nonsense']), InvalidArgumentException::class, 'an invalid time is refused');
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => $slot(6), 'reason' => str_repeat('x', 501)]), InvalidArgumentException::class, 'a reason over 500 characters is refused');
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => $slot(6), 'mode' => 'In person', 'building' => 'Alfiero', 'room' => '']), InvalidArgumentException::class, 'an in-person meeting needs building and room');
reThrows(fn() => rescheduleAppointment($pdo, 2, 0, ['slotId' => $slot(6)]), InvalidArgumentException::class, 'meeting id 0 is refused');
reCheck($row($pdo, $keep)['status'] === 'accepted', 'every refusal leaves the meeting accepted');

// Bug: someone moves a meeting that is not theirs, or learns that it exists
$m1 = reThrows(fn() => rescheduleAppointment($pdo, 3, $keep, ['slotId' => $slot(6)]), AppointmentConflict::class, 'another student cannot reschedule it');
$m2 = reThrows(fn() => rescheduleAppointment($pdo, 2, 9999, ['slotId' => $slot(6)]), AppointmentConflict::class, 'a meeting that does not exist cannot be rescheduled');
reCheck($m1 === $m2, 'not yours and does not exist give the same message');
$m3 = reThrows(fn() => rescheduleAppointment($pdo, 3, $keep, ['slotId' => $slot(4)]), AppointmentConflict::class, 'another student gets the same refusal even when choosing the meeting\'s own time');
$m4 = reThrows(fn() => rescheduleAppointment($pdo, 3, $keep, ['slotId' => $slot(5, 4)]), AppointmentConflict::class, 'another student gets the same refusal even when choosing another advisor');
$m5 = reThrows(fn() => rescheduleAppointment($pdo, 3, 9999, ['slotId' => $slot(4)]), AppointmentConflict::class, 'a meeting that does not exist gives that refusal for the same choices');
reCheck($m3 === $m5 && $m4 === $m5 && $m1 === $m5, 'a stranger cannot tell a real meeting from a missing one by what the error says');

// Bug: cancelled, denied and past meetings can be moved
$cancelled = requestAppointment($pdo, 2, ['slotId' => $slot(7), 'mode' => 'Online']);
cancelAppointment($pdo, 2, 'student', $cancelled);
reThrows(fn() => rescheduleAppointment($pdo, 2, $cancelled, ['slotId' => $slot(6)]), AppointmentConflict::class, 'a cancelled meeting cannot be rescheduled');
$pdo->exec("INSERT INTO appointment_requests(advisor_id,student_user_id,meeting_date,start_block,end_block,meeting_mode,notes,status) VALUES(1,2,'2020-01-06',4,5,'online','','accepted')");
$past = (int)$pdo->lastInsertId();
reThrows(fn() => rescheduleAppointment($pdo, 2, $past, ['slotId' => $slot(6)]), AppointmentConflict::class, 'a past meeting cannot be rescheduled');
reThrows(fn() => rescheduleAppointment($pdo, 2, $keep, ['slotId' => blockSlotId(1, '2020-01-06', 6)]), AppointmentConflict::class, 'a time in the past is refused');

// Bug: an advisor cannot ask a student to pick a new time
$pdo = $freshDb();
$mine = requestAppointment($pdo, 2, ['slotId' => $slot(4), 'mode' => 'Online']);
decideAppointment($pdo, 1, $mine, 'Scheduled');
$ask = cancelAppointment($pdo, 1, 'advisor', $mine, 'Out sick', true);
$cancelledRow = $row($pdo, $mine);
reCheck($cancelledRow['status'] === 'cancelled' && $cancelledRow['cancelled_by'] === 'advisor' && (int)$cancelledRow['reschedule_requested'] === 1 && $cancelledRow['cancel_reason'] === 'Out sick', 'the meeting is cancelled by the advisor and marked as needing a new time');
reCheck($ask['rescheduleRequested'] === true && $count($pdo) === 1, 'no replacement request is created for the student');
$mine2 = array_values(array_filter(blockCalendarData($pdo, 2, 'student')['appointments'], fn($m) => $m['id'] === $mine))[0];
reCheck($mine2['status'] === 'Cancelled' && $mine2['rescheduleRequested'] === true && $mine2['cancelledBy'] === 'advisor', 'the student sees that the advisor asked for a new time');
reCheck(in_array($slot(4), array_column(blockCalendarData($pdo, 3, 'student')['slots'], 'id'), true), 'the time is open again');
$plain = requestAppointment($pdo, 2, ['slotId' => $slot(5), 'mode' => 'Online']);
cancelAppointment($pdo, 2, 'student', $plain);
reCheck((int)$row($pdo, $plain)['reschedule_requested'] === 0, 'an ordinary cancel does not ask for a new time');
$other = requestAppointment($pdo, 3, ['slotId' => $slot(6), 'mode' => 'Online']);
reThrows(fn() => cancelAppointment($pdo, 2, 'student', $other, '', true), InvalidArgumentException::class, 'a student cannot use the ask-to-reschedule option');
reThrows(fn() => cancelAppointment($pdo, 4, 'advisor', $other, '', true), AppointmentConflict::class, 'another advisor cannot ask to reschedule it');
reCheck($row($pdo, $other)['status'] === 'pending', 'those refusals leave the request pending');

// Bug: the endpoint skips the session, role or CSRF checks (run as separate requests)
function reRequest(string $script, array $session, array $post, ?string $token): array {
    $file = realpath(__DIR__ . '/../backend/controllers/appointments/' . $script);
    $code = 'session_start();$_SESSION=' . var_export($session, true) . ';$_SERVER["REQUEST_METHOD"]="POST";$_SERVER["SCRIPT_FILENAME"]=' . var_export($file, true) . ';$_POST=' . var_export($post, true)
        . ($token !== null ? ';$_SERVER["HTTP_X_CSRF_TOKEN"]=' . var_export($token, true) : '')
        . ';register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();});require ' . var_export($file, true) . ';';
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -d ' . escapeshellarg('session.save_path=' . sys_get_temp_dir()) . ' -r ' . escapeshellarg($code), $lines);
    $parts = explode("\nSTATUS:", implode("\n", $lines));
    return ['status' => (int)($parts[1] ?? 0), 'body' => json_decode($parts[0], true) ?? []];
}
$post = ['action' => 'reschedule', 'appointmentId' => '1', 'slotId' => '1:2030-01-01:5'];
reCheck(reRequest('student-appointments.php', [], $post, null)['status'] === 401, 'logged-out visitors get 401');
reCheck(reRequest('advisor-availability.php', ['user_id' => 2, 'role' => 'student', 'appointments_csrf' => str_repeat('a', 64)], $post, str_repeat('a', 64))['status'] === 403, 'a student cannot use the advisor endpoint');
$noToken = reRequest('student-appointments.php', ['user_id' => 2, 'role' => 'student', 'appointments_csrf' => str_repeat('a', 64)], $post, null);
reCheck($noToken['status'] === 403 && ($noToken['body']['message'] ?? '') === 'Reload appointments before submitting.', 'rescheduling with no CSRF token is refused');
reCheck(reRequest('advisor-availability.php', ['user_id' => 1, 'role' => 'advisor', 'appointments_csrf' => str_repeat('a', 64)], $post, str_repeat('b', 64))['status'] === 403, 'a wrong CSRF token is refused');
$ok = reRequest('student-appointments.php', ['user_id' => 2, 'role' => 'student', 'appointments_csrf' => str_repeat('a', 64)], $post, str_repeat('a', 64));
reCheck(!in_array($ok['status'], [401, 403], true), 'the right token and role get past the session and CSRF checks');
exit($failed ? 1 : 0);
