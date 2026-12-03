<?php
require __DIR__ . '/../backend/features/interest-groups/interest_group_meetups.php';

$failures = 0;
function checkMeetup(bool $condition, string $message): void
{
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}

function expectMeetupException(string $class, callable $action, string $message): void
{
    try {
        $action();
        checkMeetup(false, $message);
    } catch (Throwable $error) {
        checkMeetup($error instanceof $class, $message);
    }
}

checkMeetup(INTEREST_GROUP_MEETUP_DISPLAY_TIMEZONE === 'America/New_York',
    'display timezone contract is explicit');
foreach ([null, '2026-11-06 21:00:00', '2026-11-06T16:00:00-05:00',
    '2026-02-30T21:00:00Z', '2026-11-06T21:00Z'] as $value) {
    expectMeetupException(InvalidArgumentException::class,
        fn() => parseInterestGroupMeetupUtc($value), 'noncanonical or invalid UTC timestamp is rejected');
}
checkMeetup(parseInterestGroupMeetupAvailability('available') === 'available'
    && parseInterestGroupMeetupAvailability('maybe') === 'maybe'
    && parseInterestGroupMeetupAvailability('unavailable') === 'unavailable'
    && parseInterestGroupMeetupAvailability('yes') === null,
    'availability accepts only documented statuses');
foreach ([null, 0, -1, '0', '2x', '2147483648', []] as $value) {
    checkMeetup(parseInterestGroupId($value) === null, 'invalid group or slot ID is rejected');
}
$start = gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 10);
$end = gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 10 + 3600);
$otherStart = gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 11);
$otherEnd = gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 11 + 3600);
expectMeetupException(InvalidArgumentException::class,
    fn() => validateInterestGroupMeetupSlotTimes($end, $start), 'reversed time range is rejected');
expectMeetupException(InvalidArgumentException::class,
    fn() => validateInterestGroupMeetupSlotTimes($start, $start), 'zero-length time range is rejected');
expectMeetupException(InvalidArgumentException::class,
    fn() => validateInterestGroupMeetupSlotTimes('2020-01-01T12:00:00Z', '2020-01-01T13:00:00Z'),
    'past proposed slot is rejected');

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] Meetup database fixtures require PDO SQLite.\n";
    exit($failures === 0 ? 0 : 1);
}

// The in-memory fixture mirrors migration 019's keys without touching a shared database.
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE,
        first_name TEXT NOT NULL, last_name TEXT NOT NULL);
    CREATE TABLE interest_groups (group_id INTEGER PRIMARY KEY, group_name TEXT NOT NULL);
    CREATE TABLE interest_group_memberships (
        group_id INTEGER NOT NULL, student_id INTEGER NOT NULL, role TEXT NOT NULL,
        PRIMARY KEY (group_id, student_id),
        FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE);
    CREATE TABLE interest_group_meetup_slots (
        slot_id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL,
        starts_at_utc TEXT NOT NULL, ends_at_utc TEXT NOT NULL, publication_state TEXT NOT NULL DEFAULT "proposed",
        created_by_student_id INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (group_id, starts_at_utc, ends_at_utc), UNIQUE (slot_id, group_id),
        FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
        FOREIGN KEY (created_by_student_id) REFERENCES students(student_id) ON DELETE SET NULL,
        CHECK (ends_at_utc > starts_at_utc));
    CREATE TABLE interest_group_meetup_availability (
        slot_id INTEGER NOT NULL, group_id INTEGER NOT NULL, student_id INTEGER NOT NULL,
        status TEXT NOT NULL CHECK (status IN ("available", "maybe", "unavailable")),
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (slot_id, student_id),
        FOREIGN KEY (slot_id, group_id) REFERENCES interest_group_meetup_slots(slot_id, group_id) ON DELETE CASCADE,
        FOREIGN KEY (group_id, student_id) REFERENCES interest_group_memberships(group_id, student_id) ON DELETE CASCADE);
    CREATE TABLE interest_group_meetups (
        meetup_id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL,
        selected_slot_id INTEGER NOT NULL UNIQUE, title TEXT NOT NULL, location TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1,
        starts_at_utc TEXT NOT NULL, ends_at_utc TEXT NOT NULL,
        published_by_student_id INTEGER NULL, published_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
        FOREIGN KEY (selected_slot_id, group_id) REFERENCES interest_group_meetup_slots(slot_id, group_id) ON DELETE CASCADE,
        FOREIGN KEY (published_by_student_id) REFERENCES students(student_id) ON DELETE SET NULL,
        CHECK (ends_at_utc > starts_at_utc));
    INSERT INTO students (student_id, user_id, first_name, last_name) VALUES
        (101, 1, "Alice", "Doe"), (102, 2, "Bob", "Smith"), (103, 3, "Casey", "Jones");
    INSERT INTO interest_groups (group_id, group_name) VALUES (1, "Data People"), (2, "Art Group");
    INSERT INTO interest_group_memberships (group_id, student_id, role) VALUES
        (1, 101, "admin"), (1, 102, "member"), (2, 103, "admin");');

$pdo->exec(file_get_contents(__DIR__.'/fixtures/meetup_publication_sqlite.sql'));

checkMeetup(studentIdForCourseUser($pdo, 1) === 101, 'actor identity resolves from session user ID');
expectMeetupException(InterestGroupAdminRequiredException::class,
    fn() => createInterestGroupMeetupSlot($pdo, 102, 1, $start, $end), 'regular member cannot propose a slot');
expectMeetupException(InterestGroupMembershipRequiredException::class,
    fn() => createInterestGroupMeetupSlot($pdo, 103, 1, $start, $end), 'nonmember cannot propose a slot');
expectMeetupException(InterestGroupNotFoundException::class,
    fn() => createInterestGroupMeetupSlot($pdo, 101, 999, $start, $end), 'missing group is rejected');
expectMeetupException(InvalidArgumentException::class,
    fn() => createInterestGroupMeetupSlot($pdo, 101, 1, $end, $start), 'admin cannot create invalid time range');
expectMeetupException(InvalidArgumentException::class,
    fn() => createInterestGroupMeetupSlot($pdo, 101, 1, '2020-01-01T12:00:00Z', '2020-01-01T13:00:00Z'),
    'admin cannot create a past slot');
$slot = createInterestGroupMeetupSlot($pdo, 101, 1, $start, $end);
checkMeetup($slot['group_id'] === 1 && $slot['starts_at'] === $start
    && $slot['ends_at'] === $end && $slot['availability'] === null,
    'admin creates a future UTC slot');
expectMeetupException(InterestGroupConflictException::class,
    fn() => createInterestGroupMeetupSlot($pdo, 101, 1, $start, $end), 'duplicate exact slot is rejected');
checkMeetup(count(listInterestGroupMeetupSlots($pdo, 102, 1)) === 1
    && listInterestGroupMeetupSlots($pdo, 102, 1)[0]['availability'] === null,
    'member retrieves proposed slots without other members responses');
expectMeetupException(InterestGroupMembershipRequiredException::class,
    fn() => listInterestGroupMeetupSlots($pdo, 103, 1), 'nonmember cannot retrieve proposed slots');

$saved = saveInterestGroupMeetupAvailability($pdo, 102, 1, $slot['slot_id'], 'available');
checkMeetup($saved === ['slot_id' => $slot['slot_id'], 'group_id' => 1, 'status' => 'available'],
    'member submits own availability');
expectMeetupException(PDOException::class,
    fn() => $pdo->exec('INSERT INTO interest_group_meetup_availability
        (slot_id, group_id, student_id, status) VALUES (' . $slot['slot_id'] . ', 1, 102, "maybe")'),
    'database primary key prevents duplicate member responses');
saveInterestGroupMeetupAvailability($pdo, 102, 1, $slot['slot_id'], 'maybe');
checkMeetup(listInterestGroupMeetupSlots($pdo, 102, 1)[0]['availability'] === 'maybe'
    && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_availability')->fetchColumn() === 1,
    'member updates same response without a duplicate');
checkMeetup(listInterestGroupMeetupSlots($pdo, 101, 1)[0]['availability'] === null,
    'member slot listing never exposes another member response');
saveInterestGroupMeetupAvailability($pdo, 101, 1, $slot['slot_id'], 'available');
$review = listInterestGroupMeetupAvailability($pdo, 101, 1);
checkMeetup(count($review) === 1 && $review[0]['counts'] === [
    'available' => 1, 'maybe' => 1, 'unavailable' => 0]
    && $review[0]['responses'][0] === ['student_id' => 101, 'full_name' => 'Alice Doe', 'status' => 'available']
    && $review[0]['responses'][1] === ['student_id' => 102, 'full_name' => 'Bob Smith', 'status' => 'maybe'],
    'admin sees accurate counts and named responses');
expectMeetupException(InterestGroupAdminRequiredException::class,
    fn() => listInterestGroupMeetupAvailability($pdo, 102, 1),
    'regular member cannot review other members responses');
expectMeetupException(InterestGroupMembershipRequiredException::class,
    fn() => listInterestGroupMeetupAvailability($pdo, 103, 1),
    'nonmember cannot review availability');
expectMeetupException(InterestGroupMembershipRequiredException::class,
    fn() => saveInterestGroupMeetupAvailability($pdo, 103, 1, $slot['slot_id'], 'available'),
    'nonmember cannot submit availability');
expectMeetupException(InterestGroupMeetupSlotNotFoundException::class,
    fn() => saveInterestGroupMeetupAvailability($pdo, 102, 1, 999, 'available'),
    'missing slot is rejected');
expectMeetupException(InvalidArgumentException::class,
    fn() => saveInterestGroupMeetupAvailability($pdo, 102, 1, $slot['slot_id'], 'yes'),
    'invalid availability status is rejected');

$artSlot = createInterestGroupMeetupSlot($pdo, 103, 2, $start, $end);
checkMeetup(count(listInterestGroupMeetupSlots($pdo, 103, 2)) === 1
    && count(listInterestGroupMeetupSlots($pdo, 101, 1)) === 1,
    'same time may be proposed in separate groups without data leakage');
expectMeetupException(InterestGroupMeetupSlotNotFoundException::class,
    fn() => saveInterestGroupMeetupAvailability($pdo, 102, 1, $artSlot['slot_id'], 'available'),
    'slot from another group cannot accept availability');
expectMeetupException(PDOException::class,
    fn() => $pdo->exec('INSERT INTO interest_group_meetup_availability
        (slot_id, group_id, student_id, status) VALUES (' . $artSlot['slot_id'] . ', 1, 102, "available")'),
    'database rejects mismatched slot and group');
expectMeetupException(PDOException::class,
    fn() => $pdo->exec('INSERT INTO interest_group_meetup_availability
        (slot_id, group_id, student_id, status) VALUES (' . $artSlot['slot_id'] . ', 2, 102, "available")'),
    'database rejects availability from student outside group');

expectMeetupException(InterestGroupAdminRequiredException::class,
    fn() => publishInterestGroupMeetup($pdo, 102, 1, $slot['slot_id'], 'Study Meetup', 'Capen 210'),
    'regular member cannot publish');
expectMeetupException(InterestGroupMembershipRequiredException::class,
    fn() => publishInterestGroupMeetup($pdo, 103, 1, $slot['slot_id'], 'Study Meetup', 'Capen 210'),
    'nonmember cannot publish');
expectMeetupException(InterestGroupMeetupSlotNotFoundException::class,
    fn() => publishInterestGroupMeetup($pdo, 101, 1, $artSlot['slot_id'], 'Study Meetup', 'Capen 210'),
    'admin cannot publish another groups slot');
expectMeetupException(InvalidArgumentException::class,
    fn() => publishInterestGroupMeetup($pdo, 101, 1, $slot['slot_id'], '  ', 'Capen 210'),
    'blank meeting title is rejected');
expectMeetupException(InvalidArgumentException::class,
    fn() => publishInterestGroupMeetup($pdo, 101, 1, $slot['slot_id'], 'Study Meetup', str_repeat('x', 201)),
    'overlong location is rejected');
$meetup = publishInterestGroupMeetup($pdo, 101, 1, $slot['slot_id'], '  Study Meetup  ', '  Capen 210  ');
checkMeetup($meetup['slot_id'] === $slot['slot_id'] && $meetup['title'] === 'Study Meetup'
    && $meetup['location'] === 'Capen 210' && $meetup['starts_at'] === $start && $meetup['ends_at'] === $end,
    'admin publishes official meetup using immutable proposed times');
checkMeetup(listInterestGroupMeetups($pdo, 102, 1) === [array_diff_key($meetup, ['replayed'=>true])],
    'member sees published upcoming meetup');
checkMeetup(listInterestGroupMeetups($pdo, 103, 2) === [],
    'published meeting is isolated from another group');
expectMeetupException(InterestGroupConflictException::class,
    fn() => publishInterestGroupMeetup($pdo, 101, 1, $slot['slot_id'], 'Again', 'Capen 210'),
    'duplicate slot publication is rejected');
expectMeetupException(InterestGroupMembershipRequiredException::class,
    fn() => listInterestGroupMeetups($pdo, 103, 1), 'nonmember cannot view published meetup');
checkMeetup((int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetups')->fetchColumn() === 1,
    'failed publications leave only one persisted meeting');

$secondSlot = createInterestGroupMeetupSlot($pdo, 101, 1, $otherStart, $otherEnd);
$secondMeetup = publishInterestGroupMeetup($pdo, 101, 1, $secondSlot['slot_id'], 'Later', 'Library');
$pdo->exec('UPDATE interest_group_meetups SET starts_at_utc = "2020-01-01 12:00:00",
    ends_at_utc = "2020-01-01 13:00:00" WHERE meetup_id = ' . $secondMeetup['meetup_id']);
checkMeetup(listInterestGroupMeetups($pdo, 102, 1) === [array_diff_key($meetup, ['replayed'=>true])],
    'published GET excludes meetings whose start is in the past');
// Management uses the same source records and does not reinterpret availability.
checkMeetup(count(listInterestGroupMeetupSlots($pdo, 102, 1)) === 0 && count(listInterestGroupMeetupAvailability($pdo, 101, 1)) === 0, 'consumed proposals absent from both active lists, including past meetup');
expectMeetupException(InterestGroupConflictException::class, fn() => saveInterestGroupMeetupAvailability($pdo, 102, 1, $slot['slot_id'], 'available'), 'consumed proposal rejects availability');
$originalSlots = $pdo->query('SELECT * FROM interest_group_meetup_slots')->fetchAll(PDO::FETCH_ASSOC);
$originalResponses = $pdo->query('SELECT * FROM interest_group_meetup_availability')->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec('INSERT INTO interest_group_memberships (group_id,student_id,role) VALUES (1,103,"admin")');
$changes = ['title'=>'Corrected', 'location'=>'Room', 'starts_at'=>$meetup['starts_at'], 'ends_at'=>$meetup['ends_at']];
foreach ([102] as $actor) {
    expectMeetupException(InterestGroupAdminRequiredException::class, fn() => manageInterestGroupMeetup($pdo,$actor,1,$meetup['meetup_id'],1,$changes), 'nonadmin cannot edit');
    expectMeetupException(InterestGroupAdminRequiredException::class, fn() => manageInterestGroupMeetup($pdo,$actor,1,$meetup['meetup_id'],1,null), 'nonadmin cannot delete');
}
$edited = manageInterestGroupMeetup($pdo,103,1,$meetup['meetup_id'],1,$changes)['meetup'];
checkMeetup($edited['version'] === 2 && $edited['meetup_id'] === $meetup['meetup_id'] && $edited['slot_id'] === $meetup['slot_id'] && $edited['source_times_match'], 'different current admin can edit preserving identity and source');
expectMeetupException(InterestGroupConflictException::class, fn() => manageInterestGroupMeetup($pdo,101,1,$meetup['meetup_id'],1,$changes), 'stale edit conflicts');
expectMeetupException(InterestGroupConflictException::class, fn() => manageInterestGroupMeetup($pdo,101,1,$meetup['meetup_id'],1,null), 'stale deletion conflicts');
$edited = manageInterestGroupMeetup($pdo,103,1,$meetup['meetup_id'],2,$changes)['meetup'];
checkMeetup($edited['version'] === 3, 'unchanged save succeeds and advances version');
foreach ([['title'=>[]],['location'=>' '],['starts_at'=>null],['starts_at'=>'2099-02-30T12:00:00Z'],['ends_at'=>'2000-01-01T00:00:00Z'],['title'=>' '],['title'=>str_repeat('é',151)],['location'=>[]],['location'=>str_repeat('😀',201)],['starts_at'=>'bad'],['ends_at'=>$changes['starts_at']],['starts_at'=>'2020-01-01T12:00:00Z','ends_at'=>'2020-01-01T13:00:00Z']] as $invalid) {
    expectMeetupException(InvalidArgumentException::class, fn() => manageInterestGroupMeetup($pdo,101,1,$meetup['meetup_id'],3,array_replace($changes,$invalid)), 'invalid edit rejected without changing version');
}
$future = array_replace($changes,['title'=>str_repeat('é',150),'location'=>str_repeat('😀',200),'starts_at'=>'2099-06-01T12:00:00Z','ends_at'=>'2099-06-01T13:00:00Z']);
$meetup = manageInterestGroupMeetup($pdo,101,1,$meetup['meetup_id'],3,$future)['meetup'];
checkMeetup(!$meetup['source_times_match'] && listInterestGroupMeetups($pdo,102,1) === [$meetup], 'reschedule persists to member GET with false source comparison');
checkMeetup($pdo->query('SELECT * FROM interest_group_meetup_slots')->fetchAll(PDO::FETCH_ASSOC) === $originalSlots && $pdo->query('SELECT * FROM interest_group_meetup_availability')->fetchAll(PDO::FETCH_ASSOC) === $originalResponses, 'source times and availability unchanged');
$pdo->exec('UPDATE interest_group_memberships SET role="member" WHERE group_id=1 AND student_id=103');
expectMeetupException(InterestGroupAdminRequiredException::class, fn() => manageInterestGroupMeetup($pdo,103,1,$meetup['meetup_id'],4,null), 'demoted admin denied');
$pdo->exec('DELETE FROM interest_group_memberships WHERE group_id=1 AND student_id=103');
expectMeetupException(InterestGroupMembershipRequiredException::class, fn() => manageInterestGroupMeetup($pdo,103,1,$meetup['meetup_id'],4,null), 'departed admin denied');
expectMeetupException(InterestGroupMeetupNotFoundException::class, fn() => manageInterestGroupMeetup($pdo,103,2,$meetup['meetup_id'],4,null), 'wrong group association denied');
$past = ['title'=>'Past correction','location'=>'Past room','starts_at'=>'2020-01-01T12:00:00Z','ends_at'=>'2020-01-01T13:00:00Z'];
$pastMeetup = manageInterestGroupMeetup($pdo,101,1,$secondMeetup['meetup_id'],1,$past)['meetup'];
checkMeetup($pastMeetup['title'] === 'Past correction', 'past title/location correction allowed');
$removed = manageInterestGroupMeetup($pdo,101,1,$secondMeetup['meetup_id'],2,null);
checkMeetup($removed['source_slot_state'] === 'consumed' && $removed['source_slot_id'] === $secondSlot['slot_id'], 'past deletion reports permanently consumed source');
expectMeetupException(InterestGroupConflictException::class, fn() => publishInterestGroupMeetup($pdo,101,1,$secondSlot['slot_id'],'Again','Room'), 'deletion cannot reactivate publication');
checkMeetup(count(listInterestGroupMeetupSlots($pdo,102,1)) === 0, 'deleted meetup source remains absent after GET');

$pdo->exec('DELETE FROM interest_group_memberships WHERE group_id = 1 AND student_id = 102');
checkMeetup((int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_availability WHERE student_id = 102')->fetchColumn() === 0,
    'leaving the group cascades member availability');
expectMeetupException(InterestGroupMembershipRequiredException::class,
    fn() => listInterestGroupMeetups($pdo, 102, 1), 'former member loses meetup access');
$pdo->exec('DELETE FROM interest_groups WHERE group_id = 1');
checkMeetup((int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_slots WHERE group_id = 1')->fetchColumn() === 0
    && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetups WHERE group_id = 1')->fetchColumn() === 0,
    'group deletion cascades slots and published meetups');

$migration = file_get_contents(__DIR__ . '/../database/migrations/019_create_interest_group_meetups.sql');
checkMeetup(str_contains($migration, 'fk_interest_group_meetup_availability_member')
    && str_contains($migration, 'UNIQUE KEY uq_interest_group_meetups_slot')
    && str_contains($migration, 'uq_interest_group_meetup_slots_time'),
    'migration contains membership enforcement and duplicate guards');

echo $failures === 0 ? "All interest group meetup tests passed.\n"
    : "$failures interest group meetup test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
