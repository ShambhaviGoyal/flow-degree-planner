<?php
// To-do planner: input checks, who can see/change what, advisor assignment, notifications, and the missing-table case.
require __DIR__ . '/../backend/features/appointments/scheduling.php';
require __DIR__ . '/../backend/features/todos/todos.php';
$failed = 0;
function tCheck(bool $ok, string $message): void { global $failed; echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n"; $failed += !$ok; }
function tThrows(callable $f, string $class, string $message): void {
    try { $f(); tCheck(false, $message); } catch (Throwable $e) { tCheck($e instanceof $class, $message); }
}
function tDb(bool $withTable = true): PDO {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,email TEXT);
        CREATE TABLE students(student_id INTEGER PRIMARY KEY,user_id INTEGER,first_name TEXT,last_name TEXT);
        CREATE TABLE appointment_requests(request_id INTEGER PRIMARY KEY AUTOINCREMENT,advisor_id INTEGER,student_user_id INTEGER,status TEXT);
        CREATE TABLE notifications(notification_id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,type TEXT NOT NULL,title TEXT NOT NULL,body TEXT NOT NULL DEFAULT '',link TEXT,dedupe_key TEXT,created_at TEXT NOT NULL,read_at TEXT,dismissed_at TEXT,UNIQUE(user_id,dedupe_key));
        INSERT INTO users VALUES(1,'advisor','jordan@buffalo.edu'),(2,'student','alex@buffalo.edu'),(3,'student','other@buffalo.edu'),(4,'advisor','taylor@buffalo.edu'),(5,'student','denied@buffalo.edu');
        INSERT INTO students VALUES(1,2,'Alex','Student');
        INSERT INTO appointment_requests(advisor_id,student_user_id,status) VALUES(1,2,'accepted'),(1,3,'pending'),(1,5,'denied'),(4,3,'cancelled');");
    if ($withTable) $pdo->exec("CREATE TABLE todos(todo_id INTEGER PRIMARY KEY AUTOINCREMENT,student_user_id INTEGER NOT NULL,source TEXT NOT NULL DEFAULT 'self',assigned_by_user_id INTEGER,title TEXT NOT NULL,notes TEXT NOT NULL DEFAULT '',due_date TEXT,created_at TEXT NOT NULL,completed_at TEXT)");
    return $pdo;
}
$now = new DateTimeImmutable('2026-11-12 15:00:00', new DateTimeZone('UTC')); // Nov 12, 10:00 AM Eastern
$todos = fn(PDO $p, int $u) => $p->query("SELECT * FROM todos WHERE student_user_id=$u ORDER BY todo_id")->fetchAll();
$notes = fn(PDO $p, int $u) => $p->query("SELECT * FROM notifications WHERE user_id=$u ORDER BY notification_id")->fetchAll();

// Bug: a database without the todos table breaks the page
$none = tDb(false);
tCheck(!todosAvailable($none), 'detects that the todos table is missing');
tCheck(listStudentTodos($none, 2) === ['available' => false, 'todos' => []], 'listing a student returns an empty, unavailable result');
tCheck(listAdvisorAssigned($none, 1) === ['available' => false, 'students' => [], 'assigned' => []], 'listing an advisor returns an empty, unavailable result');
tThrows(fn() => createTodo($none, 2, ['title' => 'x']), TodoRefused::class, 'creating is refused without the table');
tCheck(generateTodoDueNotifications($none, 2, $now) === 0, 'due-soon reminders do nothing without the table');

$pdo = tDb();
tCheck(todosAvailable($pdo), 'detects the todos table');
tCheck(todoToday($now) === '2026-11-12', 'today is the Eastern date');

// Bug: bad input is stored
tThrows(fn() => todoInput(['title' => '   '], $now), InvalidArgumentException::class, 'an empty title is refused');
tThrows(fn() => todoInput(['title' => str_repeat('a', 151)], $now), InvalidArgumentException::class, 'a 151-character title is refused');
tThrows(fn() => todoInput(['title' => 'x', 'notes' => str_repeat('n', 1001)], $now), InvalidArgumentException::class, '1,001 characters of notes are refused');
tThrows(fn() => todoInput(['title' => ['a']], $now), InvalidArgumentException::class, 'a non-text title is refused');
foreach (['2026-02-30', 'tomorrow', '2026-13-01', '11/20/2026', '2026-11-11'] as $bad) tThrows(fn() => todoInput(['title' => 'x', 'dueDate' => $bad], $now), InvalidArgumentException::class, 'refuses the due date ' . $bad);
$v = todoInput(['title' => "  Read\n\tthe <b>catalog</b>\x00 ", 'notes' => "line1\r\nline2", 'dueDate' => '2026-11-12'], $now);
tCheck($v === ['title' => 'Read the <b>catalog</b>', 'notes' => "line1\nline2", 'dueDate' => '2026-11-12'], 'control characters become spaces; today is a valid due date');
tCheck(todoInput(['title' => 'No date'], $now)['dueDate'] === null, 'the due date is optional');

// A student's own tasks
$a = createTodo($pdo, 2, ['title' => 'Meet registrar', 'dueDate' => '2026-11-20'], $now);
$b = createTodo($pdo, 2, ['title' => 'No date task'], $now);
$c = createTodo($pdo, 2, ['title' => 'Soon', 'dueDate' => '2026-11-13'], $now);
$other = createTodo($pdo, 3, ['title' => 'Other student task'], $now);
$list = listStudentTodos($pdo, 2)['todos'];
tCheck(array_column($list, 'title') === ['Soon', 'Meet registrar', 'No date task'], 'open tasks list soonest due date first, undated last');
tCheck(count(listStudentTodos($pdo, 3)['todos']) === 1, 'a student only sees their own tasks');
updateTodo($pdo, 2, $a, ['title' => 'Meet the registrar', 'notes' => 'Bring forms', 'dueDate' => '2026-11-21'], $now);
tCheck($todos($pdo, 2)[0]['title'] === 'Meet the registrar' && $todos($pdo, 2)[0]['due_date'] === '2026-11-21', 'a student can edit their own task');
tThrows(fn() => updateTodo($pdo, 2, $other, ['title' => 'hijack'], $now), TodoRefused::class, 'a student cannot edit someone else\'s task');
tThrows(fn() => setTodoDone($pdo, 2, $other, true), TodoRefused::class, 'a student cannot finish someone else\'s task');
tThrows(fn() => deleteTodo($pdo, 2, $other), TodoRefused::class, 'a student cannot delete someone else\'s task');
tCheck(count($todos($pdo, 3)) === 1 && $todos($pdo, 3)[0]['title'] === 'Other student task', 'the other student\'s task is untouched');
setTodoDone($pdo, 2, $b, true);
tCheck(array_column(listStudentTodos($pdo, 2)['todos'], 'title') === ['Soon', 'Meet the registrar', 'No date task'] && listStudentTodos($pdo, 2)['todos'][2]['done'] === true, 'finished tasks move to the end');
setTodoDone($pdo, 2, $b, false);
tCheck(listStudentTodos($pdo, 2)['todos'][2]['done'] === false, 'a finished task can be reopened');
deleteTodo($pdo, 2, $b);
tCheck(count($todos($pdo, 2)) === 2, 'a student can delete their own task');

// Advisors: who can be assigned
tCheck(array_column(advisorStudents($pdo, 1), 'id') === [2, 3], 'advisor 1 can assign to students with a pending or accepted request (not denied)');
tCheck(array_column(advisorStudents($pdo, 4), 'id') === [], 'a cancelled request does not make someone your student');
tCheck(advisorStudents($pdo, 1)[0]['name'] === 'Alex Student' && advisorStudents($pdo, 1)[1]['name'] === 'other', 'names come from the student profile, else the email');
tThrows(fn() => assignTodo($pdo, 1, 5, ['title' => 'x'], $now), TodoRefused::class, 'cannot assign to a student whose request was denied');
tThrows(fn() => assignTodo($pdo, 4, 2, ['title' => 'x'], $now), TodoRefused::class, 'cannot assign to another advisor\'s student');
tThrows(fn() => assignTodo($pdo, 2, 3, ['title' => 'x'], $now), TodoRefused::class, 'a student cannot assign tasks');
tThrows(fn() => assignTodo($pdo, 1, 2, ['title' => ''], $now), InvalidArgumentException::class, 'an assigned task needs a title');
tCheck(count($todos($pdo, 5)) === 0 && count($todos($pdo, 3)) === 1, 'refused assignments create nothing');

// Assigning
$t = assignTodo($pdo, 1, 2, ['title' => 'Submit degree audit form', 'notes' => 'Bring it to our meeting', 'dueDate' => '2026-11-18'], $now);
$row = $pdo->query("SELECT * FROM todos WHERE todo_id=$t")->fetch();
tCheck($row['student_user_id'] == 2 && $row['source'] === 'advisor' && $row['assigned_by_user_id'] == 1, 'the task is stored for the student, marked as from the advisor');
$n = $notes($pdo, 2);
tCheck(count($n) === 1 && $n[0]['type'] === 'todo-assigned' && $n[0]['title'] === 'jordan assigned you a task' && $n[0]['link'] === '#/planner' && str_contains($n[0]['body'], 'Submit degree audit form') && str_contains($n[0]['body'], 'Due Wed, Nov 18, 2026'), 'the student is notified with a link to the planner');
tCheck(count($notes($pdo, 3)) === 0, 'nobody else is notified');
tCheck(listStudentTodos($pdo, 2)['todos'][1]['fromAdvisor'] === true, 'the student sees the task marked as from their advisor');

// Bug: a student changes or deletes a task their advisor assigned
tThrows(fn() => updateTodo($pdo, 2, $t, ['title' => 'Nothing to do'], $now), TodoRefused::class, 'a student cannot edit an advisor task');
tThrows(fn() => deleteTodo($pdo, 2, $t), TodoRefused::class, 'a student cannot delete an advisor task');
tCheck($pdo->query("SELECT title FROM todos WHERE todo_id=$t")->fetchColumn() === 'Submit degree audit form', 'the advisor task is unchanged');

// Finishing tells the advisor, once
setTodoDone($pdo, 2, $t, true);
$an = $notes($pdo, 1);
tCheck(count($an) === 1 && $an[0]['type'] === 'todo-completed' && $an[0]['title'] === 'Alex Student finished a task' && $an[0]['body'] === 'Submit degree audit form', 'the advisor is told when the student finishes');
setTodoDone($pdo, 2, $t, false); setTodoDone($pdo, 2, $t, true);
tCheck(count($notes($pdo, 1)) === 1, 'finishing again does not notify twice');
setTodoDone($pdo, 2, $a, true);
tCheck(count($notes($pdo, 1)) === 1, 'finishing the student\'s own task notifies nobody');

// The advisor's list
assignTodo($pdo, 1, 3, ['title' => 'Pick spring classes'], $now);
$assigned = listAdvisorAssigned($pdo, 1);
tCheck(count($assigned['assigned']) === 2 && $assigned['assigned'][0]['studentName'] === 'other' && $assigned['assigned'][0]['done'] === false && $assigned['assigned'][1]['done'] === true, 'the advisor sees what they assigned, open first, with who it is for');
tCheck(count(listAdvisorAssigned($pdo, 4)['assigned']) === 0, 'another advisor sees none of it');
tThrows(fn() => removeAssignedTodo($pdo, 4, $t), TodoRefused::class, 'another advisor cannot remove it');
removeAssignedTodo($pdo, 1, $t);
tCheck(count(listAdvisorAssigned($pdo, 1)['assigned']) === 1, 'the advisor can remove a task they assigned');
tThrows(fn() => removeAssignedTodo($pdo, 1, $a), TodoRefused::class, 'an advisor cannot remove a student\'s own task');

// Due-soon reminders
$p2 = tDb();
createTodo($p2, 2, ['title' => 'Due today', 'dueDate' => '2026-11-12'], $now);
createTodo($p2, 2, ['title' => 'Due tomorrow', 'dueDate' => '2026-11-13'], $now);
createTodo($p2, 2, ['title' => 'Due later', 'dueDate' => '2026-11-14'], $now);
createTodo($p2, 2, ['title' => 'No date'], $now);
$done = createTodo($p2, 2, ['title' => 'Already done', 'dueDate' => '2026-11-12'], $now); setTodoDone($p2, 2, $done, true);
createTodo($p2, 3, ['title' => 'Someone else due today', 'dueDate' => '2026-11-12'], $now);
tCheck(generateTodoDueNotifications($p2, 2, $now) === 2, 'only open tasks due today or tomorrow produce reminders');
$dn = $notes($p2, 2);
tCheck(array_column($dn, 'title') === ['Task due today', 'Task due tomorrow'] && $dn[0]['body'] === 'Due today' && $dn[0]['link'] === '#/planner', 'the reminders say today or tomorrow and link to the planner');
tCheck(generateTodoDueNotifications($p2, 2, $now) === 0 && count($notes($p2, 2)) === 2, 'opening the list again does not repeat them');
tCheck(count($notes($p2, 3)) === 0, 'another student gets nothing for this student');
$moved = createTodo($p2, 3, ['title' => 'Moved', 'dueDate' => '2026-11-12'], $now);
generateTodoDueNotifications($p2, 3, $now);
$p2->prepare('UPDATE todos SET due_date=? WHERE todo_id=?')->execute(['2026-11-13', $moved]);
tCheck(generateTodoDueNotifications($p2, 3, $now) === 1, 'a task whose due date moves can remind again');

// Bug: SQL text in a task changes the database
$evil = createTodo($pdo, 2, ['title' => "x'); DROP TABLE todos; --"], $now);
tCheck(todosAvailable($pdo) && $pdo->query("SELECT title FROM todos WHERE todo_id=$evil")->fetchColumn() === "x'); DROP TABLE todos; --", 'attack text is stored as plain text');

echo $failed ? "\n$failed check(s) failed\n" : "\nAll todo checks passed\n";
exit($failed ? 1 : 0);
