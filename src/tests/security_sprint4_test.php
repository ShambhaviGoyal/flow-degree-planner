<?php
// Card #294: security checks for the features added in Sprint 4 and for school sign-in.
//   1. Passwords are hashed and salted, never stored or compared as plain text.
//   2. SQL built from variables is reviewed: a new variable inside SQL text must be approved below.
//   3. A student's own pages take no user id from the request, and the access-control suites pass.
//   4. A school session cannot be used on the main Flow site, and the reverse.
//   5. A link that opens a new tab cannot reach back into Flow.
// SQL injection and script text in forms are covered by security_injection_test.php (card #161).
require __DIR__ . '/../backend/features/student-registration/account.php';
require __DIR__ . '/../backend/features/school-runtime/scope.php';

$failures = 0;
function check294(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}
function throws294(callable $action, string $class): bool {
    try { $action(); } catch (Throwable $error) { return $error instanceof $class; }
    return false;
}
function files294(string $root, array $extensions): array {
    $found = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!in_array($file->getExtension(), $extensions, true)) continue;
        $found[substr($file->getPathname(), strlen($root) + 1)] = file_get_contents($file->getPathname());
    }
    ksort($found);
    return $found;
}
function remove294(string $path): void {
    if (is_link($path) || is_file($path)) { @unlink($path); return; }
    if (!is_dir($path)) return;
    foreach (scandir($path) as $entry) if ($entry !== '.' && $entry !== '..') remove294($path . '/' . $entry);
    @rmdir($path);
}

$backend = realpath(__DIR__ . '/../backend');
$frontend = realpath(__DIR__ . '/../frontend');
$sources = files294($backend, ['php']);

// ---- 1. Passwords -------------------------------------------------------------------------
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE, password_hash TEXT, role TEXT);
CREATE TABLE students (student_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER UNIQUE, first_name TEXT, last_name TEXT, preferred_name TEXT, university_id TEXT UNIQUE, email TEXT UNIQUE, class_year TEXT, expected_graduation_term TEXT, profile_summary TEXT, career_goals TEXT, additional_comments TEXT, password_hash TEXT);
CREATE TABLE student_programs (program_id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER, program_type TEXT, program_name TEXT, department TEXT, catalog_year TEXT);
CREATE TABLE student_interests (student_id INTEGER, interest_name TEXT);
CREATE TABLE student_career_tags (student_id INTEGER, tag_name TEXT);
CREATE TABLE student_notes (student_id INTEGER, note_text TEXT);');
$signup = ['firstName' => 'Alex', 'lastName' => 'Student', 'universityId' => '12345678', 'email' => 'a294@buffalo.edu',
    'classYear' => 'Junior', 'graduationSeason' => 'Spring', 'graduationYear' => '2028',
    'programs' => [['type' => 'Major', 'name' => 'Business Administration']], 'interests' => ['Market research'],
    'careerInterests' => ['Consulting'], 'summary' => 'Hello', 'comments' => 'Advisor meeting', 'password' => 'SecurePass123!'];
createStudentAccount($pdo, $signup);
createStudentAccount($pdo, array_replace($signup, ['email' => 'b294@buffalo.edu', 'universityId' => '87654321']));
$hashes = $pdo->query('SELECT password_hash FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
check294(count($hashes) === 2 && !in_array('SecurePass123!', $hashes, true), 'a new account does not store the password as typed');
check294(str_starts_with($hashes[0], '$2y$') && strlen($hashes[0]) >= 60, 'the stored password is a bcrypt hash');
check294(password_verify('SecurePass123!', $hashes[0]) && !password_verify('SecurePass123?', $hashes[0]), 'the hash accepts only the right password');
check294($hashes[0] !== $hashes[1], 'two accounts with the same password get different hashes (each hash has its own salt)');
$dump = json_encode([$pdo->query('SELECT * FROM users')->fetchAll(), $pdo->query('SELECT * FROM students')->fetchAll()]);
check294(strpos($dump, 'SecurePass123!') === false, 'the typed password appears nowhere in the saved account rows');

$hashCalls = 0;
$unsafeHash = [];
$weakHash = [];
foreach ($sources as $name => $code) {
    if (preg_match_all('/\bpassword_hash\s*\(/', $code, $calls, PREG_OFFSET_CAPTURE)) {
        foreach ($calls[0] as $call) {
            $hashCalls++;
            if (!preg_match('/PASSWORD_(DEFAULT|BCRYPT|ARGON2ID?)/', substr($code, $call[1], 160))) $unsafeHash[] = $name;
        }
    }
    foreach (explode("\n", $code) as $number => $line) {
        $weak = preg_match('/\b(md5|sha1|crypt|base64_encode)\s*\(/', $line) || preg_match('/\bhash\s*\(\s*[\'"](md5|sha1)[\'"]/', $line);
        if ($weak && preg_match('/\b(pass(word|wd)?|otp|secret)/i', $line)) $weakHash[] = $name . ':' . ($number + 1);
    }
}
check294($hashCalls >= 8, "found $hashCalls password_hash calls in the backend");
check294($unsafeHash === [], 'every password_hash call uses bcrypt or argon2 (PASSWORD_DEFAULT)' . ($unsafeHash ? ': ' . implode(', ', $unsafeHash) : ''));
check294($weakHash === [], 'no password, one-time code or secret goes through md5, sha1, crypt or base64' . ($weakHash ? ': ' . implode(', ', $weakHash) : ''));
foreach (['controllers/auth/login.php', 'features/partner-auth/sign_in.php'] as $login) {
    check294(strpos($sources[$login] ?? '', 'password_verify(') !== false, "$login checks the password with password_verify");
}

// ---- 2. SQL built from variables must be reviewed -----------------------------------------------
function sqlVariables294(string $code): array {
    $names = [];
    if (!preg_match_all('/->\s*(?:prepare|query|exec)\s*\(([^;]*)/s', $code, $calls)) return [];
    foreach ($calls[1] as $arg) {
        if (preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/s', $arg, $strings)) {
            foreach ($strings[1] as $text) {
                if (preg_match_all('/\{\$(\w+)|\$(\w+)/', $text, $vars, PREG_SET_ORDER)) {
                    foreach ($vars as $var) $names[($var[1] ?? '') !== '' ? $var[1] : $var[2]] = true;
                }
            }
        }
        if (preg_match_all('/[\'"]\s*\.\s*\$(\w+)/', $arg, $found)) foreach ($found[1] as $name) $names[$name] = true;
        if (preg_match_all('/\$(\w+)\s*\.\s*[\'"]/', $arg, $found)) foreach ($found[1] as $name) $names[$name] = true;
    }
    $names = array_keys($names);
    sort($names);
    return $names;
}
// Reviewed in card #294: every value below is a fixed string, a name picked from a fixed list, the
// user's role, a clamped number or a list of ? placeholders. Request input is only ever bound with ?.
$approvedSql = [
    'controllers/courses/requirements.php' => ['lock'],
    'controllers/degree-program-editor/degree_programs.php' => ['lock'],
    'features/advising-messages/messages.php' => ['where'],
    'features/advising-messages/schema.php' => ['prefix', 'table'],
    'features/advisor-availability/availability.php' => ['column'],
    'features/advisor-grades/advisor_grades.php' => ['lock'],
    'features/advisor-profile/profile.php' => ['lock'],
    'features/appointments/block_scheduling.php' => ['column', 'flag', 'lock', 'owner'],
    'features/appointments/scheduling.php' => ['lock'],
    'features/courses/csv_import.php' => ['lock'],
    'features/degree-plan/degree_plan.php' => ['lock'],
    'features/degree-programs/admission_versions.php' => ['lock'],
    'features/degree-programs/degree_programs.php' => ['lock'],
    'features/degree-programs/imported_editor.php' => ['draftOnly', 'lock'],
    'features/degree-programs/publishing.php' => ['lock'],
    'features/interest-groups/interest_group_meetups.php' => ['lock'],
    'features/interest-groups/interest_groups.php' => ['filter', 'lock', 'page'],
    'features/interest-groups/meetup_announcements.php' => ['key'],
    'features/interest-groups/post_attachments.php' => ['column', 'legacy', 'length'],
    'features/interest-groups/post_interactions.php' => ['lock'],
    'features/notifications/notifications.php' => ['limit', 'owner'],
    'features/partner-auth/http.php' => ['upsert'],
    'features/partner-curriculum/advising.php' => ['column', 'lock'],
    'features/school-runtime/legacy.php' => ['table'],
    'features/school-runtime/provision.php' => ['column', 'table'],
    'features/student-flowsheet/snapshot_storage.php' => ['columns', 'suffix', 'table'],
    'features/student-flowsheet/student_flowsheet.php' => ['params', 'publishedOnly'],
    'features/student-flowsheet/v5_student_plan.php' => ['lock'],
    'features/student-profile/experience.php' => ['lock'],
    'features/student-profile/profile.php' => ['col', 'column', 'lock', 'table'],
    'features/student-registration/registration.php' => ['column', 'lock', 'table'],
];
$dynamicFiles = 0;
foreach ($sources as $name => $code) {
    $names = sqlVariables294($code);
    if (!$names) continue;
    $dynamicFiles++;
    $unreviewed = array_values(array_diff($names, $approvedSql[$name] ?? []));
    check294($unreviewed === [], "$name: SQL text only contains reviewed variables" . ($unreviewed
        ? ' (new: $' . implode(', $', $unreviewed) . '. Make sure it never comes from a request, bind request values with ?, then add it to $approvedSql in this test)'
        : ''));
}
check294($dynamicFiles >= 25, "checked $dynamicFiles files that build SQL text from variables");

// ---- 3. A student's own pages take no user id from the request ------------------------------------
check294(!preg_match('/\$_(GET|POST|REQUEST)\b/', $sources['controllers/student-transcript/transcript.php'] ?? '$_GET'),
    'the transcript page shows the logged-in student only and reads no student id from the request');
// These suites already prove that one user cannot read or change another user's data.
foreach (['todos_test', 'notifications_test', 'advising_messages_test', 'advisor_final_grades_test',
    'student_profile_experience_test', 'student_transcript_test', 'advisor_relationships_test'] as $suite) {
    $output = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . "/$suite.php") . ' 2>&1', $output, $code);
    check294($code === 0, "access-control suite passes: $suite");
}

// ---- 4. School sessions are kept apart from the main site -----------------------------------------
$tmp = sys_get_temp_dir() . '/flow294-' . bin2hex(random_bytes(4));
$ubFolder = $tmp . '/ub';
mkdir($ubFolder, 0700, true);
$child = $tmp . '/child.php';
file_put_contents($child, <<<'PHP'
<?php
// Plays one request. Arguments: mode backend base school store sid cookie-name
[$self, $mode, $backend, $base, $school, $store, $sid, $name] = $argv + array_fill(0, 8, '');
require $backend . '/features/school-runtime/scope.php';
require $backend . '/features/courses/student_catalog.php';
if ($mode === 'flow') {
    // School sign-in and sign-out in the order controllers/school-runtime/entry.php and logout.php do them.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_probability', '0'); // a server that cleans the default folder with a cron job
    session_save_path($store);
    session_name('FLOWPARTNERSESSID');
    session_start();
    $_SESSION = ['flow_partner_session' => true];
    $partnerId = session_id();
    session_write_close();
    schoolRuntimeUseSessionStorage($school, $base);
    $gcForSchool = ini_get('session.gc_probability');
    session_id('');
    session_name(schoolRuntimeSessionName($school));
    session_start();
    session_regenerate_id(true);
    $_SESSION = ['user_id' => 7, 'role' => 'student', 'school' => $school];
    $schoolId = session_id();
    $schoolFolder = session_save_path();
    session_write_close();
    $report = [
        'partnerInCentral' => is_file($store . '/sess_' . $partnerId),
        'schoolNotInCentral' => !is_file($store . '/sess_' . $schoolId),
        'schoolInOwnFolder' => is_file($schoolFolder . '/sess_' . $schoolId),
        'schoolFolderIsCleaned' => $gcForSchool === '1',
    ];
    session_name(schoolRuntimeSessionName($school));
    session_id($schoolId);
    session_start();
    $_SESSION = [];
    session_destroy();
    schoolRuntimeRestoreSessionStorage();
    // A browser sends the partner cookie; the command line cannot, so the ID is given directly.
    // What is tested is which folder PHP looks in.
    session_id($partnerId);
    session_name('FLOWPARTNERSESSID');
    session_start();
    $report['logoutFindsPartnerSession'] = ($_SESSION['flow_partner_session'] ?? false) === true;
    $report['centralCleanupUnchanged'] = ini_get('session.gc_probability') === '0';
    clearstatcache();
    $report['schoolSessionGone'] = !is_file($schoolFolder . '/sess_' . $schoolId);
    session_destroy();
    echo json_encode($report);
    exit;
}
if ($store === 'school') schoolRuntimeUseSessionStorage($school, $base); else session_save_path($store);
if ($mode === 'write') {
    session_name(schoolRuntimeSessionName($school));
    session_start();
    $_SESSION = ['user_id' => 7, 'role' => 'student', 'email' => 'student@school.edu', 'school' => $school];
    $id = session_id();
    session_write_close();
    echo $id;
    exit;
}
session_name($name);
session_id($sid);
session_start();
echo json_encode(['session' => $_SESSION, 'access' => studentCourseAccessStatus($_SESSION)]);
PHP);
function child294(string $script, array $args): string {
    $command = escapeshellarg(PHP_BINARY) . ' -d display_errors=0 ' . escapeshellarg($script);
    foreach ($args as $argument) $command .= ' ' . escapeshellarg($argument);
    return trim((string)shell_exec($command . ' 2>/dev/null'));
}
$school = 'buffalo-state';
$schoolCookie = schoolRuntimeSessionName($school);

// The problem this card fixes: when UB and the school share one folder, the school session works as a UB login.
$sid = child294($child, ['write', $backend, $tmp, $school, $ubFolder, '', '']);
$seen = json_decode(child294($child, ['read', $backend, $tmp, $school, $ubFolder, $sid, 'PHPSESSID']), true);
check294(is_array($seen) && ($seen['session']['user_id'] ?? null) === 7 && array_key_exists('access', $seen) && $seen['access'] === null,
    'control: with one shared session folder (the old behaviour) a school session passes as a UB student login');

// The fix.
$sid = child294($child, ['write', $backend, $tmp, $school, 'school', '', '']);
check294(preg_match('/^[A-Za-z0-9,-]{20,}$/', $sid) === 1, 'school sign-in still creates a session');
$ub = json_decode(child294($child, ['read', $backend, $tmp, $school, $ubFolder, $sid, 'PHPSESSID']), true);
check294(is_array($ub) && $ub['session'] === [] && $ub['access'] === 401, 'a school session ID sent to the main site as PHPSESSID is empty and not logged in');
$own = json_decode(child294($child, ['read', $backend, $tmp, $school, 'school', $sid, $schoolCookie]), true);
check294(is_array($own) && ($own['session']['user_id'] ?? null) === 7 && ($own['session']['school'] ?? null) === $school,
    'the school itself still reads its own session back');
$other = json_decode(child294($child, ['read', $backend, $tmp, 'stony-brook', 'school', $sid, schoolRuntimeSessionName('stony-brook')]), true);
check294(is_array($other) && $other['session'] === [], 'another school cannot open it');

// The folder is private and the switch back works (logout needs the central partner session).
$flow = json_decode(child294($child, ['flow', $backend, $tmp, $school, $ubFolder, '', '']), true);
check294(is_array($flow) && ($flow['partnerInCentral'] ?? false) && ($flow['schoolNotInCentral'] ?? false) && ($flow['schoolInOwnFolder'] ?? false),
    'school sign-in keeps the central partner login where it was and saves the school session in the school folder');
check294(is_array($flow) && ($flow['logoutFindsPartnerSession'] ?? false) && ($flow['schoolSessionGone'] ?? false),
    'school logout still ends the school session and finds the central partner login');
check294(is_array($flow) && ($flow['schoolFolderIsCleaned'] ?? false) && ($flow['centralCleanupUnchanged'] ?? false),
    'old school session files are cleaned up, and logout puts the central folder cleanup setting back as it was');
$owner = (int)(function_exists('posix_geteuid') ? posix_geteuid() : getmyuid());
$folder = $tmp . '/flow-school-sessions-' . $owner . '/' . $school;
try { schoolRuntimeSessionDirectory($school, $tmp); } catch (Throwable $error) { }
clearstatcache();
check294(is_dir($folder) && (fileperms($folder) & 0077) === 0, 'the school session folder is private to the server account');
@chmod($folder, 0777);
clearstatcache();
try { schoolRuntimeSessionDirectory($school, $tmp); } catch (Throwable $error) { }
clearstatcache();
check294(is_dir($folder) && (fileperms($folder) & 0077) === 0, 'a folder that was left open to others is made private again');
check294(schoolRuntimeSessionDirectory('stony-brook', $tmp) !== $folder, 'each school has its own session folder');
mkdir($tmp . '/linked');
mkdir($tmp . '/elsewhere');
symlink($tmp . '/elsewhere', $tmp . '/linked/flow-school-sessions-' . $owner);
check294(throws294(fn() => schoolRuntimeSessionDirectory($school, $tmp . '/linked'), RuntimeException::class), 'a session folder that is a link to somewhere else is refused');
check294(throws294(fn() => schoolRuntimeSessionDirectory('not-a-school', $tmp), InvalidArgumentException::class), 'an unknown school gets no session folder');
check294(throws294(fn() => schoolRuntimeSessionDirectory($school, $tmp . '/missing/deeper/than/one'), RuntimeException::class), 'a session folder that cannot be created stops the request instead of using the shared folder');

// Every place that opens a school session must use the school folder.
foreach ($sources as $name => $code) {
    if (strpos($code, 'session_name(schoolRuntimeSessionName(') === false) continue;
    check294(strpos($code, 'schoolRuntimeUseSessionStorage(') !== false, "$name opens its school session in the school folder");
}
$logout = $sources['features/school-runtime/logout.php'] ?? '';
$restore = strpos($logout, 'schoolRuntimeRestoreSessionStorage(');
$partner = strpos($logout, "session_name('FLOWPARTNERSESSID')");
check294($restore !== false && $partner !== false && $restore < $partner, 'school logout switches back to the central folder before it opens the partner session');
check294(strpos($sources['features/school-runtime/bootstrap.php'] ?? '', 'schoolRuntimeUseSessionStorage(') !== false
    && strpos($sources['controllers/school-runtime/entry.php'] ?? '', 'schoolRuntimeUseSessionStorage(') !== false, 'school pages and school sign-in both choose the school folder');
remove294($tmp);

// ---- 5. Links that open a new tab ---------------------------------------------------------------
$tabs = 0;
foreach (files294($frontend, ['js', 'jsx']) as $name => $code) {
    if (preg_match_all('/target=(?:"|\{")_blank/', $code, $links, PREG_OFFSET_CAPTURE)) {
        foreach ($links[0] as $link) {
            $tabs++;
            $around = substr($code, max(0, $link[1] - 400), 800);
            check294((bool)preg_match('/rel=\{?["\'][^"\']*(noopener|noreferrer)/', $around), "$name: a link that opens a new tab has rel noopener or noreferrer");
        }
    }
    if (preg_match_all('/window\.open\s*\(([^)]*)\)/', $code, $opens)) {
        foreach ($opens[1] as $arguments) check294(strpos($arguments, 'noopener') !== false, "$name: window.open uses noopener");
    }
}
check294($tabs >= 4, "checked $tabs links that open a new tab");

exit($failures === 0 ? 0 : 1);
