<?php
// Card #279: the student's open to-dos and advisor meetings, for Flow AI.
// Only what the student can already see on the planner and Meetings pages: task
// titles, due dates and who assigned them, and meeting times and online or in
// person. Task notes, meeting notes, advisor names and locations are never included.
// A server without the planner table (migration 048) or the meeting table just
// gives no data, and Flow AI says it does not have that information.
require_once __DIR__ . '/../todos/todos.php';
require_once __DIR__ . '/../appointments/block_scheduling.php';

const FLOW_AI_TODO_LIMIT = 12;
const FLOW_AI_TODO_TITLE_LIMIT = 100;
const FLOW_AI_MEETING_LIMIT = 3;

/** Unfinished tasks, soonest due date first. Null when the planner is not set up. */
function flowAiOpenTodos(PDO $pdo, int $userId, ?DateTimeImmutable $now = null): ?array
{
    try {
        $list = listStudentTodos($pdo, $userId);
    } catch (PDOException $error) {
        return null;
    }
    if (!$list['available']) return null;
    $today = todoToday($now);
    $open = array_values(array_filter($list['todos'], function ($todo) { return !$todo['done']; }));
    $items = [];
    foreach (array_slice($open, 0, FLOW_AI_TODO_LIMIT) as $todo) {
        $due = $todo['dueDate'];
        $items[] = [
            'title' => flowAiShortText($todo['title'], FLOW_AI_TODO_TITLE_LIMIT),
            'dueDate' => $due,
            'state' => $due === null ? 'none' : ($due < $today ? 'overdue' : ($due === $today ? 'today' : 'later')),
            'fromAdvisor' => (bool)$todo['fromAdvisor'],
        ];
    }
    return ['open' => count($open), 'items' => $items];
}

/** "Tue, Nov 17, 2026 at 9:00 AM ET" from a UTC ISO time such as 2026-11-17T14:00:00Z. */
function flowAiMeetingTime(string $startsAt): string
{
    $time = new DateTimeImmutable($startsAt, new DateTimeZone('UTC'));
    return $time->setTimezone(new DateTimeZone('America/New_York'))->format('D, M j, Y \a\t g:i A') . ' ET';
}

/** The next confirmed meeting and meeting requests still waiting for the advisor. Null when unavailable. */
function flowAiMeetings(PDO $pdo, int $userId, ?DateTimeImmutable $now = null): ?array
{
    $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $nowUtc = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $today = $now->setTimezone(new DateTimeZone('America/New_York'))->format('Y-m-d');
    try {
        $query = $pdo->prepare("SELECT * FROM appointment_requests WHERE student_user_id = ? AND status IN ('pending', 'accepted') AND meeting_date >= ? ORDER BY meeting_date, start_block");
        $query->execute([$userId, $today]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $error) {
        return null;
    }
    $next = null;
    $requested = [];
    foreach ($rows as $row) {
        try {
            [$start] = blockTimes($row['meeting_date'], (int)$row['start_block'], (int)$row['end_block']);
        } catch (Throwable $error) {
            continue;
        }
        // A meeting that has already started is not "next", and an old unanswered request is stale.
        if ($start <= $nowUtc) continue;
        $item = [
            'startsAt' => flowAiMeetingTime(str_replace(' ', 'T', $start) . 'Z'),
            'mode' => $row['meeting_mode'] === 'online' ? 'Online' : 'In person',
        ];
        if ($row['status'] === 'accepted' && $next === null) {
            $next = $item;
        } elseif ($row['status'] === 'pending' && count($requested) < FLOW_AI_MEETING_LIMIT) {
            $requested[] = $item;
        }
    }
    return ['next' => $next, 'requested' => $requested];
}

function flowAiDueDateText(string $date): string
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed ? $parsed->format('M j, Y') : $date;
}

function flowAiTodoText(array $todo): string
{
    $notes = [];
    if ($todo['state'] === 'overdue') $notes[] = 'overdue, was due ' . flowAiDueDateText($todo['dueDate']);
    elseif ($todo['state'] === 'today') $notes[] = 'due today';
    elseif ($todo['state'] === 'later') $notes[] = 'due ' . flowAiDueDateText($todo['dueDate']);
    else $notes[] = 'no due date';
    if ($todo['fromAdvisor']) $notes[] = 'assigned by your advisor';
    return $todo['title'] . ' (' . implode(', ', $notes) . ')';
}

/** Lines for the prompt. A missing part (null) adds no line at all. */
function flowAiPlannerLines(?array $todos, ?array $meetings): array
{
    $lines = [];
    if ($todos !== null) {
        if ($todos['open'] === 0) {
            $lines[] = 'Open to-do tasks: none';
        } else {
            $text = implode('; ', array_map('flowAiTodoText', $todos['items']));
            if ($todos['open'] > count($todos['items'])) $text .= '; and ' . ($todos['open'] - count($todos['items'])) . ' more';
            $lines[] = 'Open to-do tasks (' . $todos['open'] . '): ' . $text;
        }
    }
    if ($meetings !== null) {
        $format = function ($meeting) { return $meeting['startsAt'] . ', ' . strtolower($meeting['mode']); };
        $lines[] = 'Next confirmed advisor meeting: ' . ($meetings['next'] === null ? 'none' : $format($meetings['next']));
        if ($meetings['requested'] !== []) {
            $lines[] = 'Meeting requests waiting for the advisor to answer: ' . implode('; ', array_map($format, $meetings['requested']));
        }
    }
    return $lines;
}
