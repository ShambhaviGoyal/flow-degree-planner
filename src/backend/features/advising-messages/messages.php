<?php
declare(strict_types=1);

final class AdvisingMessageError extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}

function advisingMessageId(mixed $value): int
{
    if ((!is_int($value) && !is_string($value)) || !preg_match('/\A[1-9][0-9]{0,14}\z/D', (string)$value)) {
        throw new AdvisingMessageError(422, 'Select a valid message.');
    }
    return (int)$value;
}

/** Pair identity stays stable even before any message exists. The pair is not an authorization token. */
function advisingThreadId(int $student, int $advisor): string
{
    return 's' . $student . '-a' . $advisor;
}

function advisingThreadPair(mixed $value): array
{
    if (!is_string($value) || !preg_match('/\As([1-9][0-9]{0,14})-a([1-9][0-9]{0,14})\z/D', $value, $match)) {
        throw new AdvisingMessageError(422, 'Select a valid conversation.');
    }
    return [(int)$match[1], (int)$match[2]];
}

function advisingMessageBody(mixed $value): string
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        throw new AdvisingMessageError(422, 'Enter valid message text.');
    }
    // Match JavaScript String.trim(), retaining interior whitespace and line breaks.
    $value = preg_replace('/\A[\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+|[\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+\z/u', '', $value);
    if ($value === '' || mb_strlen($value, 'UTF-8') > 2000) {
        throw new AdvisingMessageError(422, 'Write a message from 1 to 2,000 characters.');
    }
    if (str_contains($value, "\0")) throw new AdvisingMessageError(422, 'Enter valid message text.');
    return $value;
}

function advisingRequestKey(mixed $value): string
{
    if (!is_string($value) || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $value)) {
        throw new AdvisingMessageError(422, 'Provide a valid message request key.');
    }
    return $value;
}

/** Validate identity against the school-scoped users table, never a client-supplied sender. */
function advisingActor(PDO $pdo, array $session): array
{
    $role = $session['role'] ?? '';
    if (!isset($session['user_id'])) throw new AdvisingMessageError(401, 'Please log in to use advising messages.');
    if (!in_array($role, ['student', 'advisor'], true)) throw new AdvisingMessageError(403, 'Use a student or advisor account.');
    $q = $pdo->prepare('SELECT id, role FROM users WHERE id=?');
    $q->execute([(int)$session['user_id']]);
    $user = $q->fetch(PDO::FETCH_ASSOC);
    if (!$user || $user['role'] !== $role) throw new AdvisingMessageError(403, 'This account cannot use advising messages.');
    return ['id' => (int)$user['id'], 'role' => $role];
}

function advisingLock(PDO $pdo): string
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
}

/** Current assignment is checked on every read, replay, send and edit. */
function advisingAuthorize(PDO $pdo, array $actor, int $student, int $advisor, bool $lock = false): array
{
    if ($lock) {
        $guard = $pdo->prepare('SELECT student_id FROM student_advisor_relationships WHERE student_id=? AND advisor_user_id=?' . advisingLock($pdo));
        $guard->execute([$student, $advisor]);
        if (!$guard->fetchColumn()) throw new AdvisingMessageError(404, 'Conversation not found or no longer available.');
    }
    $q = $pdo->prepare("SELECT r.student_id, r.advisor_user_id, s.user_id AS student_user_id,
        s.first_name, s.last_name, s.preferred_name, su.email AS student_email,
        ap.first_name AS advisor_first, ap.last_name AS advisor_last, au.email AS advisor_email
        FROM student_advisor_relationships r
        JOIN students s ON s.student_id=r.student_id
        JOIN users su ON su.id=s.user_id AND su.role='student'
        JOIN users au ON au.id=r.advisor_user_id AND au.role='advisor'
        JOIN advisor_profiles ap ON ap.user_id=au.id
        WHERE r.student_id=? AND r.advisor_user_id=?");
    $q->execute([$student, $advisor]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || ($actor['role'] === 'student' ? (int)$row['student_user_id'] !== $actor['id'] : $advisor !== $actor['id'])) {
        throw new AdvisingMessageError(404, 'Conversation not found or no longer available.');
    }
    return $row;
}

function advisingParticipant(array $row, string $role): array
{
    if ($role === 'student') {
        $name = trim($row['advisor_first'] . ' ' . $row['advisor_last']);
        return ['name' => $name ?: $row['advisor_email'], 'email' => $row['advisor_email'], 'role' => 'advisor'];
    }
    $name = trim((string)$row['preferred_name']) ?: trim($row['first_name'] . ' ' . $row['last_name']);
    return ['name' => $name ?: $row['student_email'], 'email' => $row['student_email'], 'role' => 'student'];
}

function advisingThreads(PDO $pdo, array $actor): array
{
    $where = $actor['role'] === 'student' ? 's.user_id=?' : 'r.advisor_user_id=?';
    $q = $pdo->prepare("SELECT r.student_id, r.advisor_user_id, s.first_name, s.last_name, s.preferred_name,
        su.email AS student_email, ap.first_name AS advisor_first, ap.last_name AS advisor_last, au.email AS advisor_email
        FROM student_advisor_relationships r JOIN students s ON s.student_id=r.student_id
        JOIN users su ON su.id=s.user_id AND su.role='student'
        JOIN users au ON au.id=r.advisor_user_id AND au.role='advisor'
        JOIN advisor_profiles ap ON ap.user_id=au.id WHERE $where ORDER BY s.last_name,s.first_name,r.student_id");
    $q->execute([$actor['id']]);
    return array_map(fn($row) => ['id' => advisingThreadId((int)$row['student_id'], (int)$row['advisor_user_id']),
        'participant' => advisingParticipant($row, $actor['role'])], $q->fetchAll(PDO::FETCH_ASSOC));
}

function advisingIso(string $value): string
{
    return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
}

function advisingMessageView(array $row, array $versions, array $actor, array $assignment): array
{
    $isStudent = (int)$row['sender_user_id'] === (int)$assignment['student_user_id'];
    $sender = advisingParticipant($assignment, $isStudent ? 'advisor' : 'student');
    return ['id' => (string)$row['message_id'], 'body' => $row['body'], 'sender_name' => $sender['name'],
        'created_at' => advisingIso($row['created_at']), 'mine' => (int)$row['sender_user_id'] === $actor['id'],
        'edited_at' => $row['edited_at'] === null ? null : advisingIso($row['edited_at']),
        'versions' => array_map(fn($v) => ['body' => $v['body'], 'created_at' => advisingIso($v['created_at'])], $versions)];
}

function advisingReadMessages(PDO $pdo, array $actor, mixed $thread): array
{
    [$student, $advisor] = advisingThreadPair($thread);
    $pdo->beginTransaction();
    try {
        // Hold the relationship while materializing message bodies/history so a concurrent reassignment cannot leak a read.
        $assignment = advisingAuthorize($pdo, $actor, $student, $advisor, true);
        $q = $pdo->prepare('SELECT * FROM advising_messages WHERE student_id=? AND advisor_user_id=? ORDER BY message_id');
        $q->execute([$student, $advisor]); $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $q = $pdo->prepare('SELECT v.* FROM advising_message_versions v JOIN advising_messages m ON m.message_id=v.message_id
            WHERE m.student_id=? AND m.advisor_user_id=? ORDER BY v.message_id,v.version_number');
        $q->execute([$student, $advisor]); $versions = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $v) $versions[$v['message_id']][] = $v;
        $result = array_map(fn($row) => advisingMessageView($row, $versions[$row['message_id']] ?? [], $actor, $assignment), $rows);
        $pdo->commit(); return $result;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function advisingOneMessage(PDO $pdo, array $actor, array $assignment, int $id): array
{
    $q = $pdo->prepare('SELECT * FROM advising_messages WHERE message_id=?'); $q->execute([$id]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Saved message unavailable.');
    $q = $pdo->prepare('SELECT * FROM advising_message_versions WHERE message_id=? ORDER BY version_number'); $q->execute([$id]);
    return advisingMessageView($row, $q->fetchAll(PDO::FETCH_ASSOC), $actor, $assignment);
}

function advisingWriteMessage(PDO $pdo, array $actor, string $operation, array $input): array
{
    [$student, $advisor] = advisingThreadPair($input['thread_id'] ?? null);
    $body = advisingMessageBody($input['body'] ?? null);
    $key = advisingRequestKey($input['request_key'] ?? null);
    $message = $operation === 'edit' ? advisingMessageId($input['message_id'] ?? null) : null;
    if (!in_array($operation, ['send', 'edit'], true)) throw new AdvisingMessageError(422, 'Choose a valid message action.');
    // A sender-scoped advisory mutex covers key reuse across different threads without
    // locking user rows referenced by foreign keys (which can deadlock opposing replies).
    $mutex = null;
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        $mutex = 'flow-msg-' . sha1($database) . '-' . $actor['id'];
        $q = $pdo->prepare('SELECT GET_LOCK(?,10)'); $q->execute([$mutex]);
        if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Message sender is busy.');
    }
    try {
        $pdo->beginTransaction();
        $assignment = advisingAuthorize($pdo, $actor, $student, $advisor, true);
        $q = $pdo->prepare('SELECT * FROM advising_message_requests WHERE sender_user_id=? AND request_key=?');
        $q->execute([$actor['id'], $key]); $prior = $q->fetch(PDO::FETCH_ASSOC);
        if ($prior) {
            if ($prior['operation'] !== $operation || (int)$prior['student_id'] !== $student || (int)$prior['advisor_user_id'] !== $advisor
                || $prior['body'] !== $body || ($message !== null && (int)$prior['message_id'] !== $message)) {
                throw new AdvisingMessageError(409, 'That request key was already used for a different message.');
            }
            $result = advisingOneMessage($pdo, $actor, $assignment, (int)$prior['message_id']);
            $pdo->commit(); return ['status' => 200, 'message' => $result];
        }
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        if ($operation === 'send') {
            $q = $pdo->prepare('INSERT INTO advising_messages(student_id,advisor_user_id,sender_user_id,body,created_at) VALUES(?,?,?,?,?)');
            $q->execute([$student, $advisor, $actor['id'], $body, $now]); $message = (int)$pdo->lastInsertId(); $version = 1;
        } else {
            $q = $pdo->prepare('SELECT * FROM advising_messages WHERE message_id=? AND student_id=? AND advisor_user_id=?' . advisingLock($pdo));
            $q->execute([$message, $student, $advisor]); $existing = $q->fetch(PDO::FETCH_ASSOC);
            if (!$existing) throw new AdvisingMessageError(404, 'Message not found.');
            if ((int)$existing['sender_user_id'] !== $actor['id']) throw new AdvisingMessageError(403, 'You can edit only your own messages.');
            $q = $pdo->prepare('SELECT MAX(version_number) FROM advising_message_versions WHERE message_id=?'); $q->execute([$message]);
            $version = (int)$q->fetchColumn() + 1;
            if ($version < 2) throw new RuntimeException('Original message version unavailable.');
            $q = $pdo->prepare('UPDATE advising_messages SET body=?,edited_at=? WHERE message_id=?'); $q->execute([$body, $now, $message]);
        }
        $q = $pdo->prepare('INSERT INTO advising_message_versions(message_id,version_number,body,created_at) VALUES(?,?,?,?)');
        $q->execute([$message, $version, $body, $now]);
        $q = $pdo->prepare('INSERT INTO advising_message_requests(sender_user_id,request_key,operation,student_id,advisor_user_id,message_id,body) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$actor['id'], $key, $operation, $student, $advisor, $message, $body]);
        $result = advisingOneMessage($pdo, $actor, $assignment, $message);
        $pdo->commit(); return ['status' => $operation === 'send' ? 201 : 200, 'message' => $result];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    finally {
        if ($mutex !== null) { $q = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$mutex]); }
    }
}
