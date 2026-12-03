<?php
// Notifications from other pages: a summary is published, a group meetup is published, a student becomes a
// group admin, and a course a student saved is edited.
require __DIR__ . '/../backend/features/meeting-records/advisor_records.php';
require __DIR__ . '/../backend/features/interest-groups/interest_group_meetups.php';
require __DIR__ . '/fixtures/meeting_records.php';
$failed = 0;
function evCheck(bool $ok, string $message): void { global $failed; echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n"; $failed += !$ok; }
function evThrows(callable $f, string $class, string $message): void {
    try { $f(); evCheck(false, $message); } catch (Throwable $e) { evCheck($e instanceof $class, $message); }
}
const EV_TABLE = "CREATE TABLE notifications(notification_id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,type TEXT NOT NULL,title TEXT NOT NULL,body TEXT NOT NULL DEFAULT '',link TEXT,dedupe_key TEXT,created_at TEXT NOT NULL,read_at TEXT,dismissed_at TEXT,UNIQUE(user_id,dedupe_key))";
// A notifications table with no link column: saving fails with a real error (a trigger would look like a duplicate).
const EV_BROKEN = "CREATE TABLE notifications(notification_id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,type TEXT NOT NULL,title TEXT NOT NULL,body TEXT NOT NULL DEFAULT '',dedupe_key TEXT,created_at TEXT NOT NULL,read_at TEXT,dismissed_at TEXT)";
function evBreak(PDO $p): void { $p->exec('DROP TABLE notifications'); $p->exec(EV_BROKEN); }
$rows = fn(PDO $p, int $user, string $type = '') => $p->query('SELECT * FROM notifications WHERE user_id=' . $user . ($type ? " AND type='$type'" : '') . ' ORDER BY notification_id')->fetchAll(PDO::FETCH_ASSOC);
$total = fn(PDO $p) => (int)$p->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
$quiet = fn(callable $f) => (function () use ($f) { $old = ini_set('error_log', '/dev/null'); try { return $f(); } finally { ini_set('error_log', $old === false ? '' : $old); } })();

// ================= 1. a meeting summary is published
$pdo = meetingFixture();
$pdo->exec(EV_TABLE);
$student = ['id' => 1, 'role' => 'student'];
$advisor = ['id' => 2, 'role' => 'advisor'];
$tomorrow = (new DateTimeImmutable('tomorrow', new DateTimeZone('America/New_York')))->format('Y-m-d');
$when = (new DateTimeImmutable("$tomorrow 09:00", new DateTimeZone('America/New_York')))->format('D, M j \a\t g:i A') . ' ET';
$draft = ['meetingId' => 101, 'action' => 'draft', 'revision' => 0, 'body' => 'Draft summary', 'actions' => 'Register for MGA 301'];
saveMeetingRecord($pdo, $advisor, $draft);
evCheck($total($pdo) === 0, 'saving a draft tells nobody');
saveMeetingRecord($pdo, $student, ['meetingId' => 101, 'action' => 'note', 'revision' => 0, 'body' => 'My private note']);
evCheck($total($pdo) === 0, 'a private note tells nobody');
evThrows(fn() => saveMeetingRecord($pdo, $advisor, ['meetingId' => 101, 'action' => 'publish', 'revision' => 1, 'body' => '   ', 'actions' => 'x']), InvalidArgumentException::class, 'publishing an empty summary is refused');
evCheck($total($pdo) === 0, 'and tells nobody');
saveMeetingRecord($pdo, $advisor, ['meetingId' => 101, 'action' => 'publish', 'revision' => 1, 'body' => 'Final summary', 'actions' => 'Register for MGA 301']);
$n = $rows($pdo, 1);
evCheck(count($n) === 1 && $n[0]['type'] === 'meeting-summary' && $n[0]['title'] === 'Meeting summary posted', 'publishing tells the student');
evCheck($n[0]['body'] === "testadvisor posted a summary of your meeting on $when." && $n[0]['link'] === '#/student-meeting-summary?id=101', 'it names the advisor and time and links to the summary');
evCheck($rows($pdo, 2) === [] && $rows($pdo, 3) === [] && $rows($pdo, 4) === [], 'nobody else is notified');
saveMeetingRecord($pdo, $advisor, ['meetingId' => 101, 'action' => 'publish', 'revision' => 2, 'body' => 'Edited summary', 'actions' => '']);
evCheck(count($rows($pdo, 1)) === 1, 'publishing the same meeting again does not notify twice');
evThrows(fn() => saveMeetingRecord($pdo, ['id' => 4, 'role' => 'advisor'], ['meetingId' => 101, 'action' => 'publish', 'revision' => 0, 'body' => 'x', 'actions' => '']), MeetingRecordMissing::class, "another advisor cannot publish for someone else's meeting");
evCheck($total($pdo) === 1, 'and that attempt tells nobody');
$p2 = meetingFixture();
$p2->exec(EV_BROKEN);
$quiet(fn() => saveMeetingRecord($p2, $advisor, ['meetingId' => 102, 'action' => 'publish', 'revision' => 0, 'body' => 'Still published', 'actions' => '']));
evCheck($p2->query("SELECT published_body FROM meeting_summaries WHERE meeting_id=102")->fetchColumn() === 'Still published' && !$p2->inTransaction(), 'a summary is still published when the notification cannot be saved');
$p3 = meetingFixture();
saveMeetingRecord($p3, $advisor, ['meetingId' => 101, 'action' => 'publish', 'revision' => 0, 'body' => 'No table yet', 'actions' => '']);
evCheck($p3->query("SELECT published_body FROM meeting_summaries WHERE meeting_id=101")->fetchColumn() === 'No table yet', 'publishing works before the notifications table exists');

// ================= 2. a group meetup is published, 3. someone becomes a group admin
function evGroups(): PDO {
    $p = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $p->exec('PRAGMA foreign_keys = ON');
    $p->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,email TEXT);
        CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE, first_name TEXT NOT NULL, last_name TEXT NOT NULL);
        CREATE TABLE interest_groups (group_id INTEGER PRIMARY KEY, group_name TEXT NOT NULL);
        CREATE TABLE interest_group_memberships (group_id INTEGER NOT NULL, student_id INTEGER NOT NULL, role TEXT NOT NULL, PRIMARY KEY (group_id, student_id),
            FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE, FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE);
        CREATE TABLE interest_group_meetup_slots (slot_id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, starts_at_utc TEXT NOT NULL, ends_at_utc TEXT NOT NULL,
            publication_state TEXT NOT NULL DEFAULT "proposed", created_by_student_id INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, starts_at_utc, ends_at_utc), UNIQUE (slot_id, group_id),
            FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE, CHECK (ends_at_utc > starts_at_utc));
        CREATE TABLE interest_group_meetups (meetup_id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, selected_slot_id INTEGER NOT NULL UNIQUE, title TEXT NOT NULL,
            version INTEGER NOT NULL DEFAULT 1, location TEXT NOT NULL, starts_at_utc TEXT NOT NULL, ends_at_utc TEXT NOT NULL, published_by_student_id INTEGER NULL, published_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE, FOREIGN KEY (selected_slot_id, group_id) REFERENCES interest_group_meetup_slots(slot_id, group_id) ON DELETE CASCADE, CHECK (ends_at_utc > starts_at_utc));
        INSERT INTO students (student_id, user_id, first_name, last_name) VALUES (101, 1, "Alice", "Doe"), (102, 2, "Bob", "Smith"), (103, 3, "Casey", "Jones"), (104, 4, "Dana", "Lee"), (105, NULL, "No", "Account");
        INSERT INTO interest_groups (group_id, group_name) VALUES (1, "Data People"), (2, "Art Group");
        INSERT INTO interest_group_memberships (group_id, student_id, role) VALUES (1, 101, "admin"), (1, 102, "member"), (1, 104, "member"), (2, 103, "admin");');
    $p->exec(EV_TABLE);
    $p->exec(file_get_contents(__DIR__.'/fixtures/meetup_publication_sqlite.sql'));
    return $p;
}
$g = evGroups();
$start = gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 10);
$end = gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 10 + 3600);
$slot = createInterestGroupMeetupSlot($g, 101, 1, $start, $end);
evCheck($total($g) === 0, 'proposing a time slot notifies nobody (only publishing does)');
$meetup = publishInterestGroupMeetup($g, 101, 1, $slot['slot_id'], 'Study session', 'Capen 101');
$expectWhen = (new DateTimeImmutable($start))->setTimezone(new DateTimeZone('America/New_York'))->format('D, M j \a\t g:i A') . ' ET';
$bob = $rows($g, 2);
evCheck(count($bob) === 1 && $bob[0]['type'] === 'group-meetup' && $bob[0]['title'] === 'New group meetup', 'a published meetup tells the group members');
evCheck($bob[0]['body'] === "Data People: Study session on $expectWhen at Capen 101." && $bob[0]['link'] === '#/interest-group?group_id=1&post_id='.$meetup['announcement']['post_id'], 'it names the group, title, time and place and links to the group');
evCheck(count($rows($g, 4)) === 1, 'every member gets one');
evCheck(count($rows($g, 1)) === 1, 'the publisher receives a notification');
evCheck($rows($g, 3) === [], 'members of other groups are not notified');
evCheck($total($g) === 3, 'every current account-backed member is notified');
$g->beginTransaction();
evCheck(notifyInterestGroupMeetup($g, $meetup['meetup_id'], 101) === 0 && $total($g) === 3, 'announcing the same meetup again sends nothing');
$g->commit();
$historical = $g->query('SELECT body, link FROM notifications ORDER BY notification_id')->fetchAll(PDO::FETCH_ASSOC);
manageInterestGroupMeetup($g, 101, 1, $meetup['meetup_id'], 1, null);
evCheck($g->query('SELECT body, link FROM notifications ORDER BY notification_id')->fetchAll(PDO::FETCH_ASSOC) === $historical,
    'meetup deletion preserves historical notification text and group links');
evCheck($historical[0]['link'] === '#/interest-group?group_id=1&post_id='.$meetup['announcement']['post_id'] && listInterestGroupMeetups($g,102,1) === [],
    'old publication link targets accessible group with no deleted meetup lookup');

evThrows(fn() => publishInterestGroupMeetup($g, 101, 1, $slot['slot_id'], 'Study session', 'Capen 101'), InterestGroupConflictException::class, 'publishing the same slot twice is refused');
evCheck($total($g) === 3, 'and does not notify again');
evThrows(fn() => publishInterestGroupMeetup($g, 102, 1, $slot['slot_id'], 'Sneaky', 'Nowhere'), InterestGroupAdminRequiredException::class, 'a regular member cannot publish a meetup');
evCheck($total($g) === 3, 'and that attempt notifies nobody');
$slot2 = createInterestGroupMeetupSlot($g, 101, 1, gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 12), gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 12 + 3600));
publishInterestGroupMeetup($g, 101, 1, $slot2['slot_id'], '<script>alert(1)</script>', "'; DROP TABLE notifications; --");
$latest = $rows($g, 2);
evCheck(count($latest) === 2 && str_contains(end($latest)['body'], '<script>alert(1)</script>') && $total($g) === 6, 'a second meetup notifies again, and attack text is only stored as text');
$g2 = evGroups();
evBreak($g2);
$s = createInterestGroupMeetupSlot($g2, 101, 1, $start, $end);
evThrows(fn() => publishInterestGroupMeetup($g2, 101, 1, $s['slot_id'], 'Not published', 'Capen 101'), PDOException::class, 'required notification failure is surfaced');
evCheck((int)$g2->query('SELECT COUNT(*) FROM interest_group_meetups')->fetchColumn() === 0 && (int)$g2->query('SELECT COUNT(*) FROM interest_group_posts')->fetchColumn() === 0 && !$g2->inTransaction(), 'notification failure rolls back meetup and announcement');
$big = evGroups();
for ($i = 1000; $i < 1250; $i++) {
    $big->exec("INSERT INTO students (student_id,user_id,first_name,last_name) VALUES ($i," . ($i + 5000) . ",'S$i','Member'); INSERT INTO interest_group_memberships VALUES (1,$i,'member')");
}
$bs = createInterestGroupMeetupSlot($big, 101, 1, $start, $end);
publishInterestGroupMeetup($big, 101, 1, $bs['slot_id'], 'Big group', 'Capen');
evCheck($total($big) === 253, 'all members of a group larger than 200 are notified');

// A legacy member without a login cannot silently be omitted from required fanout.
$legacy = evGroups();
$legacy->exec("INSERT INTO interest_group_memberships(group_id,student_id,role) VALUES(1,105,'member')");
$legacySlot = createInterestGroupMeetupSlot($legacy,101,1,$start,$end);
evThrows(fn()=>publishInterestGroupMeetup($legacy,101,1,$legacySlot['slot_id'],'Meetup','Room'),InterestGroupPublicationUnavailableException::class,'missing recipient account is an explicit publication error');
evCheck($total($legacy)===0 && (int)$legacy->query('SELECT COUNT(*) FROM interest_group_meetups')->fetchColumn()===0,'missing account rolls back publication instead of skipping a member');

// 3. group admin
$a = evGroups();
$a->exec("INSERT INTO interest_group_memberships(group_id,student_id,role) VALUES(1,105,'member')");
setInterestGroupMemberRole($a, 101, 1, 102, 'admin');
$n = $rows($a, 2);
evCheck(count($n) === 1 && $n[0]['type'] === 'group-admin' && $n[0]['title'] === 'You are now a group admin' && $n[0]['body'] === 'Alice Doe made you an admin of Data People.' && $n[0]['link'] === '#/interest-group?group_id=1', 'making someone an admin tells them who did it and which group');
evCheck($total($a) === 1, 'nobody else is notified');
setInterestGroupMemberRole($a, 101, 1, 102, 'admin');
evCheck($total($a) === 1, 'setting the role they already have notifies nobody');
setInterestGroupMemberRole($a, 101, 1, 102, 'member');
evCheck($total($a) === 1, 'removing admin rights sends nothing');
setInterestGroupMemberRole($a, 101, 1, 102, 'admin');
evCheck(count($rows($a, 2)) === 1, 'becoming admin again the same day does not repeat it');
setInterestGroupMemberRole($a, 102, 1, 102, 'admin');
evCheck($total($a) === 1, 'a self-change notifies nobody');
setInterestGroupMemberRole($a, 101, 1, 104, 'admin');
evCheck(count($rows($a, 4)) === 1 && $total($a) === 2, 'another member made admin gets their own');
setInterestGroupMemberRole($a, 104, 1, 105, 'admin');
evCheck($a->query('SELECT role FROM interest_group_memberships WHERE group_id=1 AND student_id=105')->fetchColumn() === 'admin' && $total($a) === 2, 'a newly made admin can promote others, and a member with no account gets nothing');
$d = evGroups();
$d->exec('UPDATE interest_group_memberships SET role="admin" WHERE group_id=1 AND student_id=104');
setInterestGroupMemberRole($d, 101, 1, 104, 'member');
evCheck($total($d) === 0, 'removing someone\'s admin rights, with nothing sent before, sends nothing');
evCheck(notifyGroupAdminGranted($d, 1, 101, 101) === null && $total($d) === 0, 'a person is never notified about their own change');
$b = evGroups();
evThrows(fn() => setInterestGroupMemberRole($b, 104, 1, 102, 'admin'), InterestGroupAdminRequiredException::class, 'a regular member cannot make someone an admin');
evCheck($total($b) === 0, 'and that attempt notifies nobody');
evThrows(fn() => setInterestGroupMemberRole($b, 101, 1, 103, 'admin'), InterestGroupMembershipNotFoundException::class, 'promoting someone who is not in the group is refused');
evCheck($total($b) === 0, 'and notifies nobody');
evBreak($b);
$quiet(fn() => setInterestGroupMemberRole($b, 101, 1, 102, 'admin'));
evCheck($b->query('SELECT role FROM interest_group_memberships WHERE group_id=1 AND student_id=102')->fetchColumn() === 'admin' && !$b->inTransaction(), 'the role still changes when the notification cannot be saved');

// ================= 4. a course a student saved is edited
function evCourses(): PDO {
    $p = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $p->exec('PRAGMA foreign_keys = ON');
    $p->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,email TEXT);
        CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE, first_name TEXT, last_name TEXT);
        CREATE TABLE courses (course_id INTEGER PRIMARY KEY AUTOINCREMENT, course_code TEXT NOT NULL UNIQUE, title TEXT NOT NULL, credits REAL NOT NULL, professor TEXT, meeting_time TEXT, location TEXT, description TEXT, created_by INTEGER);
        CREATE TABLE student_course_favorites (student_id INTEGER NOT NULL, course_id INTEGER NOT NULL REFERENCES courses(course_id) ON DELETE CASCADE, PRIMARY KEY(student_id,course_id));
        INSERT INTO students VALUES (101,1,'Alice','Doe'),(102,2,'Bob','Smith'),(103,3,'Casey','Jones'),(104,NULL,'No','Account');");
    $p->exec(EV_TABLE);
    return $p;
}
$base = ['courseCode' => 'MGA 301', 'title' => 'Accounting Information Systems', 'credits' => '3', 'professor' => 'Jane Smith', 'meetingTime' => 'MWF 9:00 AM', 'location' => 'Jacobs 101'];
$c = evCourses();
$cid = addCourse($c, validateCourse($base), 7)['id'];
$other = addCourse($c, validateCourse(array_replace($base, ['courseCode' => 'MGA 302', 'title' => 'Other'])), 7)['id'];
$c->exec("INSERT INTO student_course_favorites VALUES (101,$cid),(102,$cid),(104,$cid),(103,$other)");
updateCourse($c, $cid, validateCourse($base));
evCheck($total($c) === 0, 'saving a course without changing anything notifies nobody');
updateCourse($c, $cid, validateCourse(array_replace($base, ['description' => ''])));
evCheck($total($c) === 0, 'an empty description and no description count as the same');
updateCourse($c, $cid, validateCourse(array_replace($base, ['professor' => 'Alex Kim', 'credits' => '4'])));
$n1 = $rows($c, 1);
evCheck(count($n1) === 1 && $n1[0]['type'] === 'course-updated' && $n1[0]['title'] === 'A course you saved was updated', 'editing a course tells the students who saved it');
evCheck($n1[0]['body'] === 'MGA 301 Accounting Information Systems was updated: credits, professor.' && $n1[0]['link'] === '#/student-courses', 'it says which fields changed and links to the courses');
evCheck(count($rows($c, 2)) === 1, 'every student who saved it is told');
evCheck($rows($c, 3) === [], 'a student who saved a different course is not');
evCheck($total($c) === 2, 'a favorite with no account is skipped');
updateCourse($c, $cid, validateCourse(array_replace($base, ['professor' => 'Pat Lee', 'credits' => '4'])));
evCheck(count($rows($c, 1)) === 1, 'a second edit the same day does not send another');
$c2 = evCourses();
$id2 = addCourse($c2, validateCourse($base), 7)['id'];
updateCourse($c2, $id2, validateCourse(array_replace($base, ['courseCode' => 'MGA 399', 'title' => 'New title'])));
evCheck($total($c2) === 0, 'a course nobody saved notifies nobody');
$c2->exec("INSERT INTO student_course_favorites VALUES (101,$id2)");
updateCourse($c2, $id2, validateCourse(array_replace($base, ['courseCode' => 'MGA 399', 'title' => 'New title', 'location' => 'Alfiero 204'])));
evCheck($rows($c2, 1)[0]['body'] === 'MGA 399 New title was updated: location.', 'the new course ID and title are shown');
$c3 = evCourses();
$a3 = addCourse($c3, validateCourse($base), 7)['id'];
addCourse($c3, validateCourse(array_replace($base, ['courseCode' => 'MGA 302'])), 7);
$c3->exec("INSERT INTO student_course_favorites VALUES (101,$a3)");
evThrows(fn() => updateCourse($c3, $a3, validateCourse(array_replace($base, ['courseCode' => 'MGA 302']))), DuplicateCourseException::class, 'a refused edit (duplicate course ID) is refused as before');
evCheck($total($c3) === 0, 'and notifies nobody');
evThrows(fn() => updateCourse($c3, 9999, validateCourse($base)), CourseNotFoundException::class, 'editing a course that does not exist is refused as before');
$attack = addCourse($c3, validateCourse(array_replace($base, ['courseCode' => 'MGA 303'])), 7)['id'];
$c3->exec("INSERT INTO student_course_favorites VALUES (101,$attack)");
updateCourse($c3, $attack, validateCourse(array_replace($base, ['courseCode' => 'MGA 303', 'title' => "<img src=x onerror=alert(1)> '; DROP TABLE courses; --"])));
evCheck(str_contains($rows($c3, 1)[0]['body'], '<img src=x onerror=alert(1)>') && (int)$c3->query('SELECT COUNT(*) FROM courses')->fetchColumn() === 3, 'attack text in a title is stored as plain text and harms nothing');
$c4 = evCourses();
$id4 = addCourse($c4, validateCourse($base), 7)['id'];
$c4->exec("INSERT INTO student_course_favorites VALUES (101,$id4)");
evBreak($c4);
$quiet(fn() => updateCourse($c4, $id4, validateCourse(array_replace($base, ['title' => 'Edited anyway']))));
evCheck($c4->query("SELECT title FROM courses WHERE course_id=$id4")->fetchColumn() === 'Edited anyway', 'the course is still edited when the notification cannot be saved');
evCheck(changedCourseFields(['course_code' => 'A', 'title' => 'B', 'credits' => 3, 'professor' => 'P', 'meeting_time' => 'T', 'location' => 'L', 'description' => null],
    ['courseCode' => 'A2', 'title' => 'B2', 'credits' => 4, 'professor' => 'P2', 'meetingTime' => 'T2', 'location' => 'L2', 'description' => 'D']) === ['course ID', 'title', 'credits', 'professor', 'meeting time', 'location', 'description'], 'every kind of change is named, in a steady order');
$same = ['course_code' => 'A', 'title' => 'B', 'credits' => 3, 'professor' => 'P', 'meeting_time' => 'T', 'location' => 'L', 'description' => null];
evCheck(changedCourseFields($same, ['courseCode' => 'A', 'title' => 'B', 'credits' => '3.0', 'professor' => ' P ', 'meetingTime' => 'T', 'location' => 'L', 'description' => '']) === [], 'spacing, 3 versus 3.0 and an empty description are not changes');
evCheck(changedCourseFields($same, ['courseCode' => 'A', 'title' => 'B', 'credits' => 3, 'professor' => 'P', 'meetingTime' => 'T2', 'location' => 'L', 'description' => '']) === ['meeting time'] && changedCourseFields($same, ['courseCode' => 'A', 'title' => 'B', 'credits' => 3.5, 'professor' => 'P', 'meetingTime' => 'T', 'location' => 'L', 'description' => '']) === ['credits'], 'a single change is named alone');
exit($failed ? 1 : 0);
