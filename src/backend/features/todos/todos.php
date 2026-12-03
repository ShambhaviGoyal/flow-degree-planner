<?php
require_once __DIR__.'/../validation/policy.php';
/**
 * Student to-do planner. A student keeps their own tasks; an advisor can also assign a task to a student
 * they advise. A task the advisor assigned can be marked done by the student but not edited or deleted by
 * them. Every read and write is scoped to one user, and until migration 048 has run everything here
 * reports "unavailable" instead of breaking the page.
 */
require_once __DIR__ . '/../notifications/notifications.php';

class TodoRefused extends RuntimeException {}

function todosAvailable(PDO $pdo): bool
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        return (bool)$pdo->query("SHOW TABLES LIKE 'todos'")->fetch();
    }
    return (bool)$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='todos'")->fetch();
}

/** Today's date in Eastern time, the zone the whole site shows. */
function todoToday(?DateTimeImmutable $now = null): string
{
    return ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/New_York'))->format('Y-m-d');
}

/** Validated title, notes and due date. A due date, when given, must be a real date that is not in the past. */
function todoInput(array $input, ?DateTimeImmutable $now = null, ?string $savedDue = null): array
{
    $title = $input['title'] ?? '';
    $notes = $input['notes'] ?? '';
    $due = $input['dueDate'] ?? '';
    if (!is_string($title) || !is_string($notes) || !is_string($due)) throw new InvalidArgumentException('Enter a title for your task.');
    $title = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $title) ?? '') ?? '');
    $notes = trim(str_replace("\r\n", "\n", $notes));
    if ($title === '') throw new InvalidArgumentException('Enter a title for your task.');
    if (mb_strlen($title) > 150) throw new InvalidArgumentException('Use 150 characters or fewer for the title.');
    if (mb_strlen($notes) > 1000) throw new InvalidArgumentException('Use 1,000 characters or fewer for the notes.');
    $due = trim($due);
    if ($due !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
        if (!$d || $d->format('Y-m-d') !== $due) throw new InvalidArgumentException('Choose a valid due date.');
        flowDate($due,'Due date',$savedDue);
        if ($due !== $savedDue && $due < todoToday($now)) throw new InvalidArgumentException('Choose a due date that is today or later.');
    }
    return ['title' => $title, 'notes' => $notes, 'dueDate' => $due === '' ? null : $due];
}

function formatTodo(array $row): array
{
    return ['id' => (int)$row['todo_id'], 'title' => $row['title'], 'notes' => $row['notes'],
        'dueDate' => $row['due_date'], 'done' => $row['completed_at'] !== null,
        'source' => $row['source'], 'fromAdvisor' => $row['source'] === 'advisor',
        'createdAt' => str_replace(' ', 'T', $row['created_at']) . 'Z'];
}

/** Open tasks first (soonest due date first, tasks with no date last), then finished ones. */
function listStudentTodos(PDO $pdo, int $student): array
{
    if (!todosAvailable($pdo)) return ['available' => false, 'todos' => []];
    $q = $pdo->prepare('SELECT * FROM todos WHERE student_user_id=? ORDER BY (completed_at IS NOT NULL), (due_date IS NULL), due_date, todo_id');
    $q->execute([$student]);
    return ['available' => true, 'today' => todoToday(), 'todos' => array_map('formatTodo', $q->fetchAll(PDO::FETCH_ASSOC))];
}

function todoRequireTable(PDO $pdo): void
{
    if (!todosAvailable($pdo)) throw new TodoRefused('The planner is not available yet. Please try again later.');
}

/** The task when it belongs to this student, otherwise null (someone else's task looks like a missing one). */
function studentTodo(PDO $pdo, int $student, int $id, bool $lock = false): ?array
{
    $q = $pdo->prepare('SELECT * FROM todos WHERE todo_id=? AND student_user_id=?'.($lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : ''));
    $q->execute([$id, $student]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function createTodo(PDO $pdo, int $student, array $input, ?DateTimeImmutable $now = null): int
{
    todoRequireTable($pdo);
    $v = todoInput($input, $now);
    $q = $pdo->prepare("INSERT INTO todos(student_user_id,source,title,notes,due_date,created_at) VALUES(?,'self',?,?,?,?)");
    $q->execute([$student, $v['title'], $v['notes'], $v['dueDate'], gmdate('Y-m-d H:i:s')]);
    return (int)$pdo->lastInsertId();
}

/** Only the student's own tasks can be edited; a task from an advisor is read-only apart from marking it done. */
function updateTodo(PDO $pdo, int $student, int $id, array $input, ?DateTimeImmutable $now = null): void
{
    todoRequireTable($pdo);
    $owns=!$pdo->inTransaction();
    if ($owns) $pdo->beginTransaction();
    try {
        $todo = studentTodo($pdo, $student, $id, true);
        if (!$todo) throw new TodoRefused('Task not found.');
        if ($todo['source'] === 'advisor') throw new TodoRefused('Your advisor assigned this task, so you can mark it done but not change it.');
        $v = todoInput($input, $now, $todo['due_date']);
        $pdo->prepare('UPDATE todos SET title=?,notes=?,due_date=? WHERE todo_id=? AND student_user_id=?')->execute([$v['title'], $v['notes'], $v['dueDate'], $id, $student]);
        if ($owns) $pdo->commit();
    } catch (Throwable $error) {
        if ($owns && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

/** Marks a task done (or open again). The advisor who assigned it is told when it is finished. */
function setTodoDone(PDO $pdo, int $student, int $id, bool $done): void
{
    todoRequireTable($pdo);
    $todo = studentTodo($pdo, $student, $id);
    if (!$todo) throw new TodoRefused('Task not found.');
    $pdo->prepare('UPDATE todos SET completed_at=? WHERE todo_id=? AND student_user_id=?')->execute([$done ? ($todo['completed_at'] ?? gmdate('Y-m-d H:i:s')) : null, $id, $student]);
    if ($done && $todo['completed_at'] === null && $todo['assigned_by_user_id'] !== null) {
        notifyQuietly(fn() => notifyTodoCompleted($pdo, $todo));
    }
}

function deleteTodo(PDO $pdo, int $student, int $id): void
{
    todoRequireTable($pdo);
    $todo = studentTodo($pdo, $student, $id);
    if (!$todo) throw new TodoRefused('Task not found.');
    if ($todo['source'] === 'advisor') throw new TodoRefused('Your advisor assigned this task, so you can mark it done but not delete it.');
    $pdo->prepare('DELETE FROM todos WHERE todo_id=? AND student_user_id=?')->execute([$id, $student]);
}

/** A student's display name, falling back to the part of their email before the @. */
function todoStudentName(PDO $pdo, int $studentUserId): string
{
    $q = $pdo->prepare('SELECT u.email,s.first_name,s.last_name FROM users u LEFT JOIN students s ON s.user_id=u.id WHERE u.id=?');
    $q->execute([$studentUserId]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r) return 'A student';
    return trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: explode('@', (string)$r['email'])[0];
}

/**
 * The students an advisor may assign tasks to: students who have asked this advisor for a meeting that is
 * still pending or accepted. (When advisor changes get their own link between advisor and student, only this
 * function needs to change.)
 */
function advisorStudents(PDO $pdo, int $advisor): array
{
    $q = $pdo->prepare("SELECT DISTINCT r.student_user_id FROM appointment_requests r WHERE r.advisor_id=? AND r.status IN ('pending','accepted')");
    $q->execute([$advisor]);
    $students = [];
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) $students[] = ['id' => (int)$id, 'name' => todoStudentName($pdo, (int)$id)];
    usort($students, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return $students;
}

function advisorCanAssignTo(PDO $pdo, int $advisor, int $studentUserId): bool
{
    foreach (advisorStudents($pdo, $advisor) as $s) if ($s['id'] === $studentUserId) return true;
    return false;
}

function assignTodo(PDO $pdo, int $advisor, int $studentUserId, array $input, ?DateTimeImmutable $now = null): int
{
    todoRequireTable($pdo);
    $q = $pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='advisor'");
    $q->execute([$advisor]);
    if (!$q->fetchColumn()) throw new TodoRefused('Advisor account required.');
    if ($studentUserId < 1 || !advisorCanAssignTo($pdo, $advisor, $studentUserId)) throw new TodoRefused('You can only assign tasks to students who have requested a meeting with you.');
    $v = todoInput($input, $now);
    $pdo->prepare("INSERT INTO todos(student_user_id,source,assigned_by_user_id,title,notes,due_date,created_at) VALUES(?,'advisor',?,?,?,?,?)")
        ->execute([$studentUserId, $advisor, $v['title'], $v['notes'], $v['dueDate'], gmdate('Y-m-d H:i:s')]);
    $id = (int)$pdo->lastInsertId();
    notifyQuietly(fn() => notifyTodoAssigned($pdo, $id, $advisor, $studentUserId, $v));
    return $id;
}

/** The tasks this advisor assigned, newest first, with who they are for and whether they are done. */
function listAdvisorAssigned(PDO $pdo, int $advisor): array
{
    if (!todosAvailable($pdo)) return ['available' => false, 'students' => [], 'assigned' => []];
    $q = $pdo->prepare('SELECT * FROM todos WHERE assigned_by_user_id=? ORDER BY (completed_at IS NOT NULL), (due_date IS NULL), due_date, todo_id DESC');
    $q->execute([$advisor]);
    $assigned = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $assigned[] = formatTodo($row) + ['studentId' => (int)$row['student_user_id'], 'studentName' => todoStudentName($pdo, (int)$row['student_user_id'])];
    return ['available' => true, 'today' => todoToday(), 'students' => advisorStudents($pdo, $advisor), 'assigned' => $assigned];
}

/** An advisor can take back a task they assigned. */
function removeAssignedTodo(PDO $pdo, int $advisor, int $id): void
{
    todoRequireTable($pdo);
    $q = $pdo->prepare('DELETE FROM todos WHERE todo_id=? AND assigned_by_user_id=?');
    $q->execute([$id, $advisor]);
    if ($q->rowCount() < 1) throw new TodoRefused('Task not found.');
}

function todoDueText(?string $due): string
{
    return $due === null ? 'No due date' : 'Due ' . (new DateTimeImmutable($due))->format('D, M j, Y');
}

function notifyTodoAssigned(PDO $pdo, int $todoId, int $advisor, int $student, array $v): ?int
{
    $q = $pdo->prepare('SELECT email FROM users WHERE id=?');
    $q->execute([$advisor]);
    $name = explode('@', (string)$q->fetchColumn())[0] ?: 'Your advisor';
    return createNotification($pdo, $student, 'todo-assigned', "$name assigned you a task", $v['title'] . ' — ' . todoDueText($v['dueDate']), '#/planner', "todo-assigned:$todoId");
}

function notifyTodoCompleted(PDO $pdo, array $todo): ?int
{
    $name = todoStudentName($pdo, (int)$todo['student_user_id']);
    return createNotification($pdo, (int)$todo['assigned_by_user_id'], 'todo-completed', "$name finished a task", $todo['title'], '#/advisor-profile', 'todo-completed:' . $todo['todo_id']);
}

/**
 * "Due soon" notifications for a student: open tasks due today or tomorrow (Eastern). Generated when the
 * notifications list is opened, like the meeting reminders, because the site has no scheduled jobs. The
 * dedupe key includes the due date, so a task whose date is moved can remind again. Returns how many were new.
 */
function generateTodoDueNotifications(PDO $pdo, int $student, ?DateTimeImmutable $now = null): int
{
    if (!todosAvailable($pdo) || !notificationsAvailable($pdo)) return 0;
    $today = todoToday($now);
    $tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
    $q = $pdo->prepare('SELECT * FROM todos WHERE student_user_id=? AND completed_at IS NULL AND due_date IS NOT NULL AND due_date>=? AND due_date<=?');
    $q->execute([$student, $today, $tomorrow]);
    $made = 0;
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $t) {
        $when = $t['due_date'] === $today ? 'today' : 'tomorrow';
        if (createNotification($pdo, $student, 'todo-due', "Task due $when", $t['title'], '#/planner', 'todo-due:' . $t['todo_id'] . ':' . $t['due_date']) !== null) $made++;
    }
    return $made;
}
