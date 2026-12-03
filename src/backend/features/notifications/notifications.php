<?php
/**
 * In-app notifications. Event notifications are created when something happens (a meeting is requested,
 * accepted, cancelled...); "upcoming meeting" ones are generated when the list is opened, because the
 * site has no scheduled jobs. Every read and write is scoped to one user. Until migration 029 has run,
 * everything here quietly does nothing, so a missing table never breaks booking.
 */
function notificationsAvailable(PDO $pdo): bool
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        return (bool)$pdo->query("SHOW TABLES LIKE 'notifications'")->fetch();
    }
    return (bool)$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='notifications'")->fetch();
}

/** Plain single-line text with a maximum length, whatever was passed in. */
function notificationText($value, int $max): string
{
    $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$value);
    $clean = trim(preg_replace('/\s+/u', ' ', $clean ?? ''));
    return mb_strlen($clean) > $max ? rtrim(mb_substr($clean, 0, $max - 1)) . '…' : $clean;
}

/** Only links inside the app (#/page) are kept, so a notification can never point at another site. */
function notificationLink($link): ?string
{
    if (!is_string($link) || !preg_match('/\A#\/[A-Za-z0-9\/_?=&.-]{1,190}\z/', $link)) return null;
    return $link;
}

/**
 * Returns the new id, or null when the notifications table is missing or this user already has one with
 * the same dedupe key (so a repeated event or a repeated page load never notifies twice).
 * Required callers fail on missing storage/invalid recipients and suppress only verified duplicates.
 */
function createNotification(PDO $pdo, int $userId, string $type, string $title, string $body = '', ?string $link = null, ?string $dedupeKey = null, bool $required = false): ?int
{
    if ($userId < 1 || !notificationsAvailable($pdo)) {
        if ($required) throw new RuntimeException('Required notifications are unavailable.');
        return null;
    }
    $type = notificationText($type, 40);
    $title = notificationText($title, 150);
    if ($type === '' || $title === '') throw new InvalidArgumentException('A notification needs a type and a title.');
    $dedupeKey = $dedupeKey === null ? null : notificationText($dedupeKey, 120);
    if ($dedupeKey !== null) {
        $q = $pdo->prepare('SELECT notification_id FROM notifications WHERE user_id=? AND dedupe_key=?');
        $q->execute([$userId, $dedupeKey]);
        if ($q->fetchColumn() !== false) return null;
    }
    try {
        $q = $pdo->prepare('INSERT INTO notifications(user_id,type,title,body,link,dedupe_key,created_at) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$userId, $type, $title, notificationText($body, 500), notificationLink($link), $dedupeKey, gmdate('Y-m-d H:i:s')]);
    } catch (PDOException $e) {
        // Two requests created the same notification at once; the unique key kept one.
        if ($e->getCode() === '23000' && $dedupeKey !== null) {
            if (!$required) return null;
            $check = $pdo->prepare('SELECT notification_id FROM notifications WHERE user_id=? AND dedupe_key=?');
            $check->execute([$userId, $dedupeKey]);
            if ($check->fetchColumn() !== false) return null;
        }
        throw $e;
    }
    return (int)$pdo->lastInsertId();
}

/** Sending a notification must never stop the action that caused it. */
function notifyQuietly(callable $send): ?int
{
    try {
        return $send();
    } catch (Throwable $e) {
        error_log('Notification not sent: ' . $e->getMessage());
        return null;
    }
}

function formatNotification(array $row): array
{
    return ['id' => (int)$row['notification_id'], 'type' => $row['type'], 'title' => $row['title'], 'body' => $row['body'],
        'link' => $row['link'], 'createdAt' => str_replace(' ', 'T', $row['created_at']) . 'Z', 'read' => $row['read_at'] !== null];
}

function unreadNotificationCount(PDO $pdo, int $userId): int
{
    if (!notificationsAvailable($pdo)) return 0;
    $q = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL AND dismissed_at IS NULL');
    $q->execute([$userId]);
    return (int)$q->fetchColumn();
}

function listNotifications(PDO $pdo, int $userId, int $limit = 50): array
{
    if (!notificationsAvailable($pdo)) return ['available' => false, 'unreadCount' => 0, 'notifications' => []];
    $limit = max(1, min(100, $limit));
    $q = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? AND dismissed_at IS NULL ORDER BY created_at DESC,notification_id DESC LIMIT $limit");
    $q->execute([$userId]);
    return ['available' => true, 'unreadCount' => unreadNotificationCount($pdo, $userId),
        'notifications' => array_map('formatNotification', $q->fetchAll(PDO::FETCH_ASSOC))];
}

/** False when the notification does not exist or belongs to someone else; the two look the same. */
function notificationBelongsTo(PDO $pdo, int $userId, int $id): bool
{
    $q = $pdo->prepare('SELECT 1 FROM notifications WHERE notification_id=? AND user_id=?');
    $q->execute([$id, $userId]);
    return $q->fetchColumn() !== false;
}

function markNotificationRead(PDO $pdo, int $userId, int $id): bool
{
    if ($id < 1 || !notificationsAvailable($pdo) || !notificationBelongsTo($pdo, $userId, $id)) return false;
    $pdo->prepare('UPDATE notifications SET read_at=COALESCE(read_at,?) WHERE notification_id=? AND user_id=?')->execute([gmdate('Y-m-d H:i:s'), $id, $userId]);
    return true;
}

function markAllNotificationsRead(PDO $pdo, int $userId): int
{
    if (!notificationsAvailable($pdo)) return 0;
    $q = $pdo->prepare('UPDATE notifications SET read_at=? WHERE user_id=? AND read_at IS NULL AND dismissed_at IS NULL');
    $q->execute([gmdate('Y-m-d H:i:s'), $userId]);
    return $q->rowCount();
}

function dismissNotification(PDO $pdo, int $userId, int $id): bool
{
    if ($id < 1 || !notificationsAvailable($pdo) || !notificationBelongsTo($pdo, $userId, $id)) return false;
    $now = gmdate('Y-m-d H:i:s');
    $pdo->prepare('UPDATE notifications SET dismissed_at=COALESCE(dismissed_at,?),read_at=COALESCE(read_at,?) WHERE notification_id=? AND user_id=?')->execute([$now, $now, $id, $userId]);
    return true;
}

/** "Tue, Nov 10 at 9:30 AM ET" for a half-hour block (blocks are Eastern calendar dates). */
function meetingWhen(string $date, int $startBlock): string
{
    $utc = new DateTimeImmutable(blockTimes($date, $startBlock, $startBlock + 1)[0], new DateTimeZone('UTC'));
    return $utc->setTimezone(new DateTimeZone('America/New_York'))->format('D, M j \a\t g:i A') . ' ET';
}

function meetingParties(PDO $pdo, int $requestId): ?array
{
    $q = $pdo->prepare('SELECT r.*,u.email AS advisor_email,s.first_name,s.last_name FROM appointment_requests r JOIN users u ON u.id=r.advisor_id LEFT JOIN students s ON s.user_id=r.student_user_id WHERE r.request_id=?');
    $q->execute([$requestId]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    $row['advisorName'] = explode('@', (string)$row['advisor_email'])[0];
    $row['studentName'] = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: 'A student';
    $row['when'] = meetingWhen($row['meeting_date'], (int)$row['start_block']);
    return $row;
}

const STUDENT_MEETINGS_LINK = '#/student-appointments?view=meetings';
const ADVISOR_MEETINGS_LINK = '#/advisor-profile';

/**
 * Tells the other person about a meeting event: requested, accepted, denied, cancelled, rescheduled or a summary published.
 * Call it after the change is saved. $oldRequestId is the meeting a reschedule replaced.
 */
function notifyMeetingEvent(PDO $pdo, string $event, int $requestId, ?int $oldRequestId = null): void
{
    if (!notificationsAvailable($pdo) || !($m = meetingParties($pdo, $requestId))) return;
    $reason = !empty($m['cancel_reason']) ? ' Reason: ' . $m['cancel_reason'] : '';
    $advisor = (int)$m['advisor_id'];
    $student = (int)$m['student_user_id'];
    switch ($event) {
        case 'requested':
            createNotification($pdo, $advisor, 'meeting-requested', 'New meeting request', "{$m['studentName']} requested a meeting on {$m['when']}.", ADVISOR_MEETINGS_LINK, "meeting-requested:$requestId");
            break;
        case 'accepted':
            createNotification($pdo, $student, 'meeting-accepted', 'Meeting confirmed', "Your meeting with {$m['advisorName']} on {$m['when']} is confirmed.", STUDENT_MEETINGS_LINK, "meeting-accepted:$requestId");
            break;
        case 'denied':
            createNotification($pdo, $student, 'meeting-denied', 'Meeting request declined', "{$m['advisorName']} could not meet on {$m['when']}. You can request another time.", STUDENT_MEETINGS_LINK, "meeting-denied:$requestId");
            break;
        case 'cancelled':
            if (($m['cancelled_by'] ?? '') === 'student') {
                createNotification($pdo, $advisor, 'meeting-cancelled', 'Meeting cancelled', "{$m['studentName']} cancelled the meeting on {$m['when']}.$reason", ADVISOR_MEETINGS_LINK, "meeting-cancelled:$requestId");
            } elseif (!empty($m['reschedule_requested'])) {
                createNotification($pdo, $student, 'meeting-reschedule-asked', 'Please choose a new time', "{$m['advisorName']} cancelled your meeting on {$m['when']} and asked you to choose a new time.$reason", STUDENT_MEETINGS_LINK, "meeting-cancelled:$requestId");
            } else {
                createNotification($pdo, $student, 'meeting-cancelled', 'Meeting cancelled', "{$m['advisorName']} cancelled your meeting on {$m['when']}.$reason", STUDENT_MEETINGS_LINK, "meeting-cancelled:$requestId");
            }
            break;
        case 'summary-published':
            createNotification($pdo, $student, 'meeting-summary', 'Meeting summary posted', "{$m['advisorName']} posted a summary of your meeting on {$m['when']}.", "#/student-meeting-summary?id=$requestId", "meeting-summary:$requestId");
            break;
        case 'rescheduled':
            $old = $oldRequestId ? meetingParties($pdo, $oldRequestId) : null;
            $from = $old ? " from {$old['when']}" : '';
            createNotification($pdo, $advisor, 'meeting-rescheduled', 'Meeting rescheduled', "{$m['studentName']} moved a meeting$from to {$m['when']}. Please review the new time.", ADVISOR_MEETINGS_LINK, "meeting-rescheduled:$requestId");
            break;
    }
}

/**
 * Creates an "upcoming meeting" notification for each confirmed meeting that starts in the next 24 hours.
 * It runs when the notifications are opened, and the dedupe key keeps it to one per meeting.
 */
function generateUpcomingMeetingNotifications(PDO $pdo, int $userId, string $role, ?string $now = null): int
{
    if (!notificationsAvailable($pdo) || !usesBlockAvailability($pdo)) return 0;
    $now ??= gmdate('Y-m-d H:i:s');
    $until = gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') + 86400);
    $owner = $role === 'advisor' ? 'advisor_id' : 'student_user_id';
    $from = (new DateTimeImmutable($now, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/New_York'))->format('Y-m-d');
    $to = (new DateTimeImmutable($until, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/New_York'))->format('Y-m-d');
    $q = $pdo->prepare("SELECT request_id,meeting_date,start_block,end_block FROM appointment_requests WHERE $owner=? AND status='accepted' AND meeting_date>=? AND meeting_date<=?");
    $q->execute([$userId, $from, $to]);
    $created = 0;
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $start = blockTimes($row['meeting_date'], (int)$row['start_block'], (int)$row['end_block'])[0];
        if ($start <= $now || $start > $until) continue;
        $m = meetingParties($pdo, (int)$row['request_id']);
        if (!$m) continue;
        $other = $role === 'advisor' ? $m['studentName'] : $m['advisorName'];
        $link = $role === 'advisor' ? ADVISOR_MEETINGS_LINK : STUDENT_MEETINGS_LINK;
        if (createNotification($pdo, $userId, 'meeting-upcoming', 'Upcoming meeting', "You meet with $other on {$m['when']}.", $link, 'meeting-upcoming:' . $row['request_id'])) $created++;
    }
    return $created;
}
