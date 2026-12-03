<?php
// Notifications: who sees what, links, duplicates, meeting events, the 24-hour reminder, and the endpoint's checks.
require __DIR__ . '/../backend/features/appointments/scheduling.php';
$failed = 0;
function nCheck(bool $ok, string $message): void { global $failed; echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n"; $failed += !$ok; }
function nThrows(callable $f, string $class, string $message): void {
    try { $f(); nCheck(false, $message); } catch (Throwable $e) { nCheck($e instanceof $class, $message); }
}
function nDb(bool $withTable = true): PDO {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,email TEXT);
        CREATE TABLE students(student_id INTEGER PRIMARY KEY,user_id INTEGER,first_name TEXT,last_name TEXT,preferred_name TEXT);
        CREATE TABLE advisor_availability(advisor_id INTEGER,available_date TEXT,block_index INTEGER,PRIMARY KEY(advisor_id,available_date,block_index));
        CREATE TABLE appointment_requests(request_id INTEGER PRIMARY KEY AUTOINCREMENT,advisor_id INTEGER,student_user_id INTEGER,meeting_date TEXT,start_block INTEGER,end_block INTEGER,meeting_mode TEXT,building TEXT,room TEXT,notes TEXT,status TEXT,cancelled_by TEXT,cancelled_at TEXT,cancel_reason TEXT,reschedule_requested INTEGER NOT NULL DEFAULT 0,rescheduled_from_request_id INTEGER);
        INSERT INTO users VALUES(1,'advisor','jordan@buffalo.edu'),(2,'student','alex@buffalo.edu'),(3,'student','other@buffalo.edu'),(4,'advisor','taylor@buffalo.edu');
        INSERT INTO students VALUES(1,2,'Alex','Student',NULL),(2,3,NULL,NULL,NULL);");
    if ($withTable) $pdo->exec("CREATE TABLE notifications(notification_id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,type TEXT NOT NULL,title TEXT NOT NULL,body TEXT NOT NULL DEFAULT '',link TEXT,dedupe_key TEXT,created_at TEXT NOT NULL,read_at TEXT,dismissed_at TEXT,UNIQUE(user_id,dedupe_key))");
    return $pdo;
}
$all = fn(PDO $p, int $user) => $p->query("SELECT * FROM notifications WHERE user_id=$user ORDER BY notification_id")->fetchAll();
$count = fn(PDO $p) => (int)$p->query('SELECT COUNT(*) FROM notifications')->fetchColumn();

// Bug: a database without the notifications table breaks the site
$none = nDb(false);
nCheck(!notificationsAvailable($none), 'detects that the notifications table is missing');
nCheck(createNotification($none, 2, 'x', 'Title') === null, 'creating does nothing without the table');
nCheck(listNotifications($none, 2) === ['available' => false, 'unreadCount' => 0, 'notifications' => []], 'listing returns an empty, unavailable result');
nCheck(markNotificationRead($none, 2, 1) === false && markAllNotificationsRead($none, 2) === 0 && dismissNotification($none, 2, 1) === false && unreadNotificationCount($none, 2) === 0, 'reading and changing do nothing');
nCheck(generateUpcomingMeetingNotifications($none, 2, 'student') === 0, 'the reminder does nothing');

$pdo = nDb();
nCheck(notificationsAvailable($pdo), 'detects the notifications table');

// Bug: text from users is stored unsafely or unbounded
$id = createNotification($pdo, 2, 'meeting-cancelled', "  Line one\nline\ttwo\x00\x07  ", "<script>alert(1)</script> '; DROP TABLE notifications; --", '#/student-appointments?view=meetings', 'k1');
$row = $pdo->query("SELECT * FROM notifications WHERE notification_id=$id")->fetch();
nCheck($row['title'] === 'Line one line two' && $row['body'] === "<script>alert(1)</script> '; DROP TABLE notifications; --", 'control characters become spaces and attack text is stored as plain text');
nCheck($count($pdo) === 1, 'the table is untouched by attack text');
$long = createNotification($pdo, 2, 'x', str_repeat('t', 400), str_repeat('b', 900));
$lr = $pdo->query("SELECT * FROM notifications WHERE notification_id=$long")->fetch();
nCheck(mb_strlen($lr['title']) === 150 && mb_strlen($lr['body']) === 500 && str_ends_with($lr['title'], '…'), 'long titles and bodies are shortened');
nThrows(fn() => createNotification($pdo, 2, 'x', '   '), InvalidArgumentException::class, 'an empty title is refused');
nThrows(fn() => createNotification($pdo, 2, '', 'Title'), InvalidArgumentException::class, 'an empty type is refused');
nCheck(createNotification($pdo, 0, 'x', 'Title') === null, 'an invalid user gets nothing');

// Bug: a notification can send someone to another website
foreach (['javascript:alert(1)', 'https://evil.example/', '//evil.example', 'HTTP://x', '#/ok" onclick="x', "#/page\nSet-Cookie: a=b", '#/' . str_repeat('a', 300), '', '#', 'student-appointments'] as $bad) {
    nCheck(notificationLink($bad) === null, 'refuses the link ' . json_encode(substr($bad, 0, 40)));
}
foreach (['#/student-appointments?view=meetings', '#/advisor-profile', '#/interest-group?group_id=42'] as $good) {
    nCheck(notificationLink($good) === $good, 'keeps the app link ' . $good);
}
nCheck(notificationLink(null) === null && notificationLink(['x']) === null, 'a missing or odd link is dropped');

// Bug: the same event notifies twice
$a = createNotification($pdo, 3, 'meeting-upcoming', 'Upcoming meeting', '', null, 'meeting-upcoming:5');
$b = createNotification($pdo, 3, 'meeting-upcoming', 'Upcoming meeting', '', null, 'meeting-upcoming:5');
nCheck($a > 0 && $b === null && count($all($pdo, 3)) === 1, 'the same key creates one notification');
nCheck(createNotification($pdo, 2, 'meeting-upcoming', 'Upcoming meeting', '', null, 'meeting-upcoming:5') > 0, 'another user can have a notification with that key');
createNotification($pdo, 3, 'x', 'Same', '', null, null);
createNotification($pdo, 3, 'x', 'Same', '', null, null);
nCheck(count($all($pdo, 3)) === 3, 'notifications without a key are never treated as duplicates');

// Bug: users see, read or remove each other's notifications
$pdo = nDb();
$mine = createNotification($pdo, 2, 'a', 'Mine one');
$mine2 = createNotification($pdo, 2, 'a', 'Mine two');
$theirs = createNotification($pdo, 3, 'a', 'Theirs');
$list = listNotifications($pdo, 2);
nCheck(array_column($list['notifications'], 'title') === ['Mine two', 'Mine one'] && $list['unreadCount'] === 2 && $list['available'] === true, 'a user sees only their own notifications, newest first');
nCheck(listNotifications($pdo, 4)['notifications'] === [] && unreadNotificationCount($pdo, 4) === 0, 'a user with none sees none');
nCheck(markNotificationRead($pdo, 3, $mine) === false && $pdo->query("SELECT read_at FROM notifications WHERE notification_id=$mine")->fetchColumn() === null, "another user cannot mark someone's notification read");
nCheck(dismissNotification($pdo, 3, $mine) === false && $pdo->query("SELECT dismissed_at FROM notifications WHERE notification_id=$mine")->fetchColumn() === null, "another user cannot dismiss someone's notification");
nCheck(markNotificationRead($pdo, 3, 9999) === false && dismissNotification($pdo, 3, 9999) === false, 'a notification that does not exist is refused the same way');
nCheck(markNotificationRead($pdo, 2, $mine) === true && unreadNotificationCount($pdo, 2) === 1, 'the owner marks one read and the count drops');
nCheck(markNotificationRead($pdo, 2, $mine) === true && unreadNotificationCount($pdo, 2) === 1, 'marking read twice is harmless');
$before = $pdo->query("SELECT read_at FROM notifications WHERE notification_id=$mine")->fetchColumn();
markNotificationRead($pdo, 2, $mine);
nCheck($pdo->query("SELECT read_at FROM notifications WHERE notification_id=$mine")->fetchColumn() === $before, 'the first read time is kept');
nCheck(markAllNotificationsRead($pdo, 2) === 1 && unreadNotificationCount($pdo, 2) === 0 && unreadNotificationCount($pdo, 3) === 1, 'mark all read only changes my own');
nCheck(dismissNotification($pdo, 2, $mine2) === true && array_column(listNotifications($pdo, 2)['notifications'], 'id') === [$mine], 'a dismissed notification leaves the list');
nCheck(createNotification($pdo, 2, 'a', 'Again', '', null, null) > 0, 'new ones still arrive after dismissing');
$item = listNotifications($pdo, 3)['notifications'][0];
nCheck(array_keys($item) === ['id', 'type', 'title', 'body', 'link', 'createdAt', 'read'] && $item['read'] === false && str_ends_with($item['createdAt'], 'Z'), 'the list has a stable shape with a UTC time and a read flag');
nCheck(notifyQuietly(fn() => 7) === 7, 'notifyQuietly returns the result');
$quiet = '';
$old = ini_set('error_log', '/dev/null');
nCheck(notifyQuietly(function () { throw new RuntimeException('boom'); }) === null, 'notifyQuietly swallows failures');
ini_set('error_log', $old === false ? '' : $old);

// ---------- meeting events
$date = (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->modify('+3 days')->format('Y-m-d');
$when = fn(int $row) => (new DateTimeImmutable("$date " . sprintf('%02d:%02d', 7 + intdiv($row, 2), ($row % 2) * 30), new DateTimeZone('America/New_York')))->format('D, M j \a\t g:i A') . ' ET';
$slot = fn(int $row, int $advisor = 1) => blockSlotId($advisor, $date, $row);
$ev = function () use ($date) {
    $p = nDb();
    publishAvailability($p, 1, [$date . ':4', $date . ':5', $date . ':6', $date . ':7']);
    return $p;
};
$p = $ev();
$m1 = requestAppointment($p, 2, ['slotId' => $slot(4), 'mode' => 'Online']);
$n = $all($p, 1);
nCheck(count($n) === 1 && $n[0]['type'] === 'meeting-requested' && $n[0]['body'] === 'Alex Student requested a meeting on ' . $when(4) . '.' && $n[0]['link'] === '#/advisor-profile', 'a request tells the advisor who asked and when');
nCheck($all($p, 2) === [], 'the student is not notified of their own request');
decideAppointment($p, 1, $m1, 'Scheduled');
$n = $all($p, 2);
nCheck(count($n) === 1 && $n[0]['type'] === 'meeting-accepted' && $n[0]['body'] === 'Your meeting with jordan on ' . $when(4) . ' is confirmed.' && $n[0]['link'] === '#/student-appointments?view=meetings', 'accepting tells the student');
$m2 = requestAppointment($p, 3, ['slotId' => $slot(5), 'mode' => 'Online']);
nCheck($all($p, 1)[1]['body'] === 'A student requested a meeting on ' . $when(5) . '.', 'a student with no name is shown as "A student"');
decideAppointment($p, 1, $m2, 'Denied');
$n = $all($p, 3);
nCheck(count($n) === 1 && $n[0]['type'] === 'meeting-denied' && str_contains($n[0]['body'], 'jordan could not meet on ' . $when(5)), 'declining tells the student');
nThrows(fn() => decideAppointment($p, 1, $m2, 'Scheduled'), AppointmentConflict::class, 'a repeated decision is refused');
nCheck(count($all($p, 3)) === 1, 'and sends nothing more');
cancelAppointment($p, 2, 'student', $m1, 'Exam that day');
$n = $all($p, 1);
nCheck(end($n)['type'] === 'meeting-cancelled' && end($n)['body'] === 'Alex Student cancelled the meeting on ' . $when(4) . '. Reason: Exam that day', 'a student cancelling tells the advisor, with the reason');
$m3 = requestAppointment($p, 2, ['slotId' => $slot(6), 'mode' => 'Online']);
decideAppointment($p, 1, $m3, 'Scheduled');
cancelAppointment($p, 1, 'advisor', $m3, 'Out sick');
$n = $all($p, 2);
nCheck(end($n)['type'] === 'meeting-cancelled' && end($n)['body'] === 'jordan cancelled your meeting on ' . $when(6) . '. Reason: Out sick', 'an advisor cancelling tells the student, with the reason');
$m4 = requestAppointment($p, 2, ['slotId' => $slot(7), 'mode' => 'Online']);
decideAppointment($p, 1, $m4, 'Scheduled');
cancelAppointment($p, 1, 'advisor', $m4, '', true);
$n = $all($p, 2);
nCheck(end($n)['type'] === 'meeting-reschedule-asked' && end($n)['title'] === 'Please choose a new time' && end($n)['body'] === 'jordan cancelled your meeting on ' . $when(7) . ' and asked you to choose a new time.', 'asking to reschedule tells the student to choose a new time');
$p2 = $ev();
$old = requestAppointment($p2, 2, ['slotId' => $slot(4), 'mode' => 'Online']);
decideAppointment($p2, 1, $old, 'Scheduled');
$new = rescheduleAppointment($p2, 2, $old, ['slotId' => $slot(5)])['newId'];
$n = $all($p2, 1);
nCheck(end($n)['type'] === 'meeting-rescheduled' && end($n)['body'] === 'Alex Student moved a meeting from ' . $when(4) . ' to ' . $when(5) . '. Please review the new time.', 'rescheduling tells the advisor the old and new times');
nCheck(count(array_filter($n, fn($x) => $x['type'] === 'meeting-cancelled')) === 0, 'a reschedule sends one notification, not also a cancellation');
nCheck(count($all($p2, 4)) === 0 && count($all($p2, 3)) === 0, 'people who are not part of the meeting hear nothing');

// Bug: failed actions notify, or a notification failure stops the action
$p3 = $ev();
$mine3 = requestAppointment($p3, 2, ['slotId' => $slot(4), 'mode' => 'Online']);
decideAppointment($p3, 1, $mine3, 'Scheduled');
$before = $count($p3);
try { cancelAppointment($p3, 3, 'student', $mine3); } catch (Throwable $e) {}
try { rescheduleAppointment($p3, 3, $mine3, ['slotId' => $slot(5)]); } catch (Throwable $e) {}
nCheck($count($p3) === $before, 'refused cancels and reschedules create no notifications');
// A table with no link column: saving fails with a real error (a trigger would look like a duplicate and be skipped).
$p3->exec('DROP TABLE notifications');
$p3->exec("CREATE TABLE notifications(notification_id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,type TEXT NOT NULL,title TEXT NOT NULL,body TEXT NOT NULL DEFAULT '',dedupe_key TEXT,created_at TEXT NOT NULL,read_at TEXT,dismissed_at TEXT)");
nThrows(fn() => createNotification($p3, 2, 'x', 'Proves saving really fails'), PDOException::class, 'with this table, saving a notification really fails');
$oldLog = ini_set('error_log', '/dev/null');
$booked = requestAppointment($p3, 2, ['slotId' => $slot(5), 'mode' => 'Online']);
nCheck($booked > 0 && $p3->query("SELECT status FROM appointment_requests WHERE request_id=$booked")->fetchColumn() === 'pending', 'a booking still succeeds when the notification cannot be saved');
cancelAppointment($p3, 2, 'student', $booked);
nCheck($p3->query("SELECT status FROM appointment_requests WHERE request_id=$booked")->fetchColumn() === 'cancelled' && !$p3->inTransaction(), 'so does a cancel');
ini_set('error_log', $oldLog === false ? '' : $oldLog);

// ---------- upcoming meeting reminders
$p4 = nDb();
publishAvailability($p4, 1, [$date . ':4', $date . ':5', $date . ':6']);
$r1 = requestAppointment($p4, 2, ['slotId' => $slot(4), 'mode' => 'Online']);
decideAppointment($p4, 1, $r1, 'Scheduled');
$r2 = requestAppointment($p4, 3, ['slotId' => $slot(5), 'mode' => 'Online']);
$r3 = requestAppointment($p4, 2, ['slotId' => $slot(6), 'mode' => 'Online']);
decideAppointment($p4, 1, $r3, 'Scheduled');
cancelAppointment($p4, 2, 'student', $r3);
$p4->exec('DELETE FROM notifications');
$start = blockTimes($date, 4, 5)[0];
$at = fn(int $hoursBefore) => gmdate('Y-m-d H:i:s', strtotime($start . ' UTC') - $hoursBefore * 3600);
nCheck(generateUpcomingMeetingNotifications($p4, 2, 'student', $at(30)) === 0, 'a meeting more than 24 hours away gets no reminder yet');
nCheck(generateUpcomingMeetingNotifications($p4, 2, 'student', $at(10)) === 1, 'a confirmed meeting within 24 hours gets a reminder');
$n = $all($p4, 2);
nCheck($n[0]['type'] === 'meeting-upcoming' && $n[0]['body'] === 'You meet with jordan on ' . $when(4) . '.' && $n[0]['link'] === '#/student-appointments?view=meetings', 'the student reminder names the advisor and time');
nCheck(generateUpcomingMeetingNotifications($p4, 2, 'student', $at(9)) === 0 && count($all($p4, 2)) === 1, 'opening the page again does not repeat it');
nCheck(generateUpcomingMeetingNotifications($p4, 1, 'advisor', $at(10)) === 1, 'the advisor gets one too');
nCheck($all($p4, 1)[count($all($p4, 1)) - 1]['body'] === 'You meet with Alex Student on ' . $when(4) . '.', 'the advisor reminder names the student');
nCheck(generateUpcomingMeetingNotifications($p4, 3, 'student', $at(10)) === 0, 'a pending request gets no reminder');
nCheck(generateUpcomingMeetingNotifications($p4, 2, 'student', gmdate('Y-m-d H:i:s', strtotime($start . ' UTC') + 600)) === 0, 'a meeting that already started gets no reminder');
nCheck(generateUpcomingMeetingNotifications($p4, 4, 'advisor', $at(10)) === 0, 'an unrelated advisor gets nothing');
nCheck(array_sum(array_map(fn($row) => str_contains($row['body'], $when(6)) ? 1 : 0, $all($p4, 2))) === 0, 'a cancelled meeting gets no reminder');

// Bug: the endpoint skips the session, role or CSRF checks (run as separate requests)
function nRequest(string $method, array $session, array $post, ?string $token): array {
    $file = realpath(__DIR__ . '/../backend/controllers/notifications/notifications.php');
    $code = 'session_start();$_SESSION=' . var_export($session, true) . ';$_SERVER["REQUEST_METHOD"]=' . var_export($method, true) . ';$_POST=' . var_export($post, true)
        . ($token !== null ? ';$_SERVER["HTTP_X_CSRF_TOKEN"]=' . var_export($token, true) : '')
        . ';register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();});require ' . var_export($file, true) . ';';
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -d ' . escapeshellarg('session.save_path=' . sys_get_temp_dir()) . ' -r ' . escapeshellarg($code), $lines);
    $parts = explode("\nSTATUS:", implode("\n", $lines));
    return ['status' => (int)($parts[1] ?? 0), 'body' => json_decode($parts[0], true) ?? []];
}
$csrf = str_repeat('a', 64);
$student = ['user_id' => 2, 'role' => 'student', 'notifications_csrf' => $csrf];
nCheck(nRequest('GET', [], [], null)['status'] === 401, 'logged-out visitors get 401');
nCheck(nRequest('GET', ['user_id' => 2, 'role' => 'guest'], [], null)['status'] === 403, 'an unknown role gets 403');
nCheck(nRequest('DELETE', $student, [], null)['status'] === 405, 'other methods get 405');
nCheck(nRequest('POST', $student, ['action' => 'mark-all-read'], null)['status'] === 403, 'changing without a CSRF token is refused');
nCheck(nRequest('POST', $student, ['action' => 'dismiss', 'notificationId' => '1'], str_repeat('b', 64))['status'] === 403, 'changing with a wrong CSRF token is refused');
nCheck(nRequest('POST', ['user_id' => 2, 'role' => 'student'], ['action' => 'mark-all-read'], '')['status'] === 403, 'an empty token is refused when the session has none');
$ok = nRequest('POST', $student, ['action' => 'mark-all-read'], $csrf);
nCheck(!in_array($ok['status'], [401, 403], true), 'the right token and a logged-in user get past the checks');
foreach (['advisor', 'admin'] as $r) {
    nCheck(!in_array(nRequest('POST', ['user_id' => 1, 'role' => $r, 'notifications_csrf' => $csrf], ['action' => 'mark-all-read'], $csrf)['status'], [401, 403], true), "the $r role is allowed");
}
exit($failed ? 1 : 0);
