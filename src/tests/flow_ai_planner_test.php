<?php
// Card #279. No server: sqlite copies of the todos and appointment_requests tables.
require_once __DIR__ . '/../backend/features/flow-ai/student_summary.php';
$failures = 0;
function assertPlanner(bool $ok, string $label): void {
    global $failures;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . "\n";
    if (!$ok) $failures++;
}
function plannerDb(bool $todos = true, bool $meetings = true): PDO {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if ($todos) $pdo->exec("CREATE TABLE todos(todo_id INTEGER PRIMARY KEY AUTOINCREMENT,student_user_id INTEGER NOT NULL,source TEXT NOT NULL DEFAULT 'self',assigned_by_user_id INTEGER,title TEXT NOT NULL,notes TEXT NOT NULL DEFAULT '',due_date TEXT,created_at TEXT NOT NULL,completed_at TEXT)");
    if ($meetings) $pdo->exec("CREATE TABLE appointment_requests(request_id INTEGER PRIMARY KEY AUTOINCREMENT,advisor_id INTEGER,student_user_id INTEGER,meeting_date TEXT,start_block INTEGER,end_block INTEGER,meeting_mode TEXT,building TEXT,room TEXT,notes TEXT,status TEXT)");
    return $pdo;
}
$now = new DateTimeImmutable('2026-11-12 15:00:00', new DateTimeZone('UTC')); // Thu Nov 12, 10:00 AM Eastern
$pdo = plannerDb();
$todo = $pdo->prepare("INSERT INTO todos(student_user_id,source,title,notes,due_date,created_at,completed_at) VALUES(?,?,?,?,?,'2026-11-01 12:00:00',?)");
$todo->execute([2, 'advisor', 'Register for spring', 'SECRET-TODO-NOTE', '2026-11-20', null]);
$todo->execute([2, 'self', 'Update resume', '', null, null]);
$todo->execute([2, 'self', 'Email registrar', '', '2026-11-10', null]);
$todo->execute([2, 'self', 'Buy planner', '', '2026-11-12', null]);
$todo->execute([2, 'self', 'Already finished', '', '2026-11-05', '2026-11-06 12:00:00']);
$todo->execute([3, 'self', 'OTHER-STUDENT-TASK', '', '2026-11-13', null]);

// To-dos
$todos = flowAiOpenTodos($pdo, 2, $now);
assertPlanner($todos['open'] === 4 && count($todos['items']) === 4, 'only the 4 unfinished tasks are listed');
assertPlanner(array_column($todos['items'], 'title') === ['Email registrar', 'Buy planner', 'Register for spring', 'Update resume'], 'tasks are ordered by due date with undated tasks last');
assertPlanner(array_column($todos['items'], 'state') === ['overdue', 'today', 'later', 'none'], 'tasks are marked overdue, due today, later or undated');
assertPlanner($todos['items'][2]['fromAdvisor'] === true && $todos['items'][0]['fromAdvisor'] === false, 'a task the advisor assigned is marked');
$json = json_encode([$todos, flowAiPlannerLines($todos, null)]);
assertPlanner(strpos($json, 'SECRET-TODO-NOTE') === false, 'task notes are never included');
assertPlanner(strpos($json, 'OTHER-STUDENT-TASK') === false && strpos($json, 'Already finished') === false, 'other students\' tasks and finished tasks are left out');
assertPlanner(flowAiOpenTodos($pdo, 99, $now) === ['open' => 0, 'items' => []], 'a student with no tasks has an empty list, not a missing one');
$long = plannerDb();
$longInsert = $long->prepare("INSERT INTO todos(student_user_id,title,due_date,created_at) VALUES(2,?,?,'2026-11-01 12:00:00')");
for ($i = 1; $i <= 14; $i++) $longInsert->execute([$i === 1 ? str_repeat('x', 300) : 'Task ' . $i, '2026-11-' . sprintf('%02d', 12 + ($i % 10))]);
$many = flowAiOpenTodos($long, 2, $now);
assertPlanner($many['open'] === 14 && count($many['items']) === FLOW_AI_TODO_LIMIT, 'only the first 12 tasks are listed but all are counted');
assertPlanner(max(array_map(function ($t) { return mb_strlen($t['title']); }, $many['items'])) <= FLOW_AI_TODO_TITLE_LIMIT, 'long task titles are cut');
assertPlanner(strpos(implode("\n", flowAiPlannerLines($many, null)), '; and 2 more') !== false, 'the text says how many more tasks there are');
assertPlanner(flowAiOpenTodos(plannerDb(false), 2, $now) === null, 'without the planner table there is no to-do data');
assertPlanner(flowAiPlannerLines(['open' => 0, 'items' => []], null) === ['Open to-do tasks: none'], 'no open tasks says none');

// Meetings
$meet = $pdo->prepare("INSERT INTO appointment_requests(advisor_id,student_user_id,meeting_date,start_block,end_block,meeting_mode,building,room,notes,status) VALUES(1,?,?,?,?,?,?,?,?,?)");
$meet->execute([2, '2026-11-19', 4, 5, 'in_person', 'Jacobs', '101', 'SECRET-MEETING-NOTE', 'accepted']);
$meet->execute([2, '2026-11-17', 4, 5, 'online', null, null, '', 'accepted']);
$meet->execute([2, '2026-11-18', 6, 7, 'online', null, null, '', 'pending']);
$meet->execute([2, '2026-11-12', 2, 3, 'online', null, null, '', 'accepted']);   // 8:00 AM today, already over
$meet->execute([2, '2026-11-10', 4, 5, 'online', null, null, '', 'pending']);    // old unanswered request
$meet->execute([2, '2026-11-16', 4, 5, 'online', null, null, '', 'cancelled']);
$meet->execute([2, '2026-11-16', 6, 7, 'online', null, null, '', 'denied']);
$meet->execute([3, '2026-11-13', 4, 5, 'online', null, null, '', 'accepted']);   // another student
$meetings = flowAiMeetings($pdo, 2, $now);
assertPlanner($meetings['next'] === ['startsAt' => 'Tue, Nov 17, 2026 at 9:00 AM ET', 'mode' => 'Online'], 'the next confirmed meeting is the earliest future accepted one, in Eastern time');
assertPlanner($meetings['requested'] === [['startsAt' => 'Wed, Nov 18, 2026 at 10:00 AM ET', 'mode' => 'Online']], 'a request waiting for the advisor is listed separately; stale, cancelled and denied ones are not');
$json = json_encode($meetings);
assertPlanner(strpos($json, 'SECRET-MEETING-NOTE') === false && strpos($json, 'Jacobs') === false && strpos($json, 'advisor@') === false, 'meeting notes, locations and advisor details are never included');
assertPlanner(strpos($json, 'Nov 13') === false, 'another student\'s meeting is never included');
$none = flowAiMeetings($pdo, 99, $now);
assertPlanner($none === ['next' => null, 'requested' => []], 'a student with no meetings has an empty result');
assertPlanner(flowAiMeetings(plannerDb(true, false), 2, $now) === null, 'without the meeting table there is no meeting data');
$late = new DateTimeImmutable('2026-11-17 14:30:00', new DateTimeZone('UTC')); // 9:30 AM Eastern, the 9:00 meeting is under way
assertPlanner(flowAiMeetings($pdo, 2, $late)['next']['startsAt'] === 'Thu, Nov 19, 2026 at 9:00 AM ET', 'a meeting that has already started is not the next one');
assertPlanner(flowAiMeetings($pdo, 2, $late)['next']['mode'] === 'In person', 'in person meetings say in person');

$busy = plannerDb();
$busyInsert = $busy->prepare("INSERT INTO appointment_requests(advisor_id,student_user_id,meeting_date,start_block,end_block,meeting_mode,notes,status) VALUES(1,2,?,4,5,'online','','pending')");
foreach (['2026-11-20', '2026-11-16', '2026-11-18', '2026-11-19', '2026-11-17'] as $date) $busyInsert->execute([$date]);
$busyMeetings = flowAiMeetings($busy, 2, $now);
assertPlanner($busyMeetings['next'] === null && count($busyMeetings['requested']) === FLOW_AI_MEETING_LIMIT && $busyMeetings['requested'][0]['startsAt'] === 'Mon, Nov 16, 2026 at 9:00 AM ET', 'only the first 3 waiting requests are listed, earliest first');

// Prompt lines
$lines = flowAiPlannerLines($todos, $meetings);
assertPlanner($lines === [
    'Open to-do tasks (4): Email registrar (overdue, was due Nov 10, 2026); Buy planner (due today); Register for spring (due Nov 20, 2026, assigned by your advisor); Update resume (no due date)',
    'Next confirmed advisor meeting: Tue, Nov 17, 2026 at 9:00 AM ET, online',
    'Meeting requests waiting for the advisor to answer: Wed, Nov 18, 2026 at 10:00 AM ET, online',
], 'the prompt lines read as plain facts');
assertPlanner(flowAiPlannerLines(null, null) === [], 'with no planner data there are no lines');
assertPlanner(flowAiPlannerLines(null, $none) === ['Next confirmed advisor meeting: none'], 'no meeting says none');
$base = ['major' => null, 'earnedCredits' => 0, 'completed' => [], 'inProgress' => [], 'planned' => [], 'failedOrWithdrawn' => [], 'remainingRequired' => [], 'profile' => []];
$text = flowAiSummaryToText($base + ['todos' => $todos, 'meetings' => $meetings]);
assertPlanner(strpos($text, "Credits earned: 0\n") !== false && strpos($text, 'Open to-do tasks (4):') !== false && strpos($text, 'Next confirmed advisor meeting: Tue, Nov 17, 2026') !== false, 'the summary text includes the to-dos and meetings');
assertPlanner(strpos(flowAiSummaryToText($base), 'to-do') === false && strpos(flowAiSummaryToText($base), 'meeting') === false, 'a summary without planner data has no to-do or meeting lines');
exit($failures ? 1 : 0);
