<?php
/**
 * Notifications for events on other pages: group meetups, group admin roles and changes to courses a
 * student saved. Meetup publication requires atomic fanout inside its transaction. Other events
 * remain best-effort through notifyQuietly(). Appointment events live in notifications.php.
 */
require_once __DIR__ . '/notifications.php';

/** "Tue, Nov 10 at 9:30 AM ET" from a UTC "Y-m-d H:i:s" time. */
function notificationUtcWhen(string $utc): string
{
    $time = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $time->setTimezone(new DateTimeZone('America/New_York'))->format('D, M j \a\t g:i A') . ' ET';
}

function notificationStudentName(PDO $pdo, int $studentId): string
{
    $q = $pdo->prepare('SELECT first_name,last_name FROM students WHERE student_id=?');
    $q->execute([$studentId]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return $row ? (trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: 'A student') : 'A student';
}

/** Required publication fanout, inside the caller's group-locked transaction. */
function notifyInterestGroupMeetup(PDO $pdo, int $meetupId, int $publisherStudentId): int
{
    if (!$pdo->inTransaction()) throw new LogicException('Meetup notifications require the publication transaction.');
    $q = $pdo->prepare('SELECT m.meetup_id,m.group_id,m.title,m.location,m.starts_at_utc,g.group_name
        FROM interest_group_meetups m JOIN interest_groups g ON g.group_id=m.group_id WHERE m.meetup_id=?');
    $q->execute([$meetupId]); $meetup = $q->fetch(PDO::FETCH_ASSOC);
    $announcement = interestGroupAnnouncement($pdo, 'meetup_id', $meetupId);
    if (!$meetup || !$announcement) throw new RuntimeException('Required meetup announcement is missing.');
    $q = $pdo->prepare('SELECT DISTINCT s.user_id FROM interest_group_memberships mem
        LEFT JOIN students s ON s.student_id=mem.student_id WHERE mem.group_id=? ORDER BY s.user_id');
    $q->execute([(int)$meetup['group_id']]); $recipients = $q->fetchAll(PDO::FETCH_COLUMN);
    foreach ($recipients as $user) {
        if (!$user || (int)$user < 1) throw new InterestGroupPublicationUnavailableException('A current member has no linked account. Resolve group membership before publishing.');
    }
    $body = "{$meetup['group_name']}: {$meetup['title']} on " . notificationUtcWhen($meetup['starts_at_utc']) . " at {$meetup['location']}.";
    $sent = 0;
    foreach ($recipients as $userId) {
        if (createNotification($pdo, (int)$userId, 'group-meetup', 'New group meetup', $body,
            interestGroupAnnouncementDestination((int)$meetup['group_id'], (int)$announcement['post_id']),
            'group-meetup:' . $meetupId, true)) $sent++;
    }
    return $sent;
}

/** Tells a student they were made an admin of a group. At most one per group and day. */
function notifyGroupAdminGranted(PDO $pdo, int $groupId, int $targetStudentId, int $actorStudentId): ?int
{
    if (!notificationsAvailable($pdo) || $targetStudentId === $actorStudentId) return null;
    $q = $pdo->prepare('SELECT user_id FROM students WHERE student_id=?');
    $q->execute([$targetStudentId]);
    $userId = $q->fetchColumn();
    $q = $pdo->prepare('SELECT group_name FROM interest_groups WHERE group_id=?');
    $q->execute([$groupId]);
    $group = $q->fetchColumn();
    if (!$userId || $group === false) return null;
    $actor = notificationStudentName($pdo, $actorStudentId);
    return createNotification($pdo, (int)$userId, 'group-admin', 'You are now a group admin', "$actor made you an admin of $group.", '#/interest-group?group_id=' . $groupId, "group-admin:$groupId:$targetStudentId:" . gmdate('Ymd'));
}

/** The names of the fields that really changed between the saved course and the new details, in a steady order. */
function changedCourseFields(array $before, array $after): array
{
    $fields = ['course ID' => ['course_code', 'courseCode'], 'title' => ['title', 'title'], 'credits' => ['credits', 'credits'],
        'professor' => ['professor', 'professor'], 'meeting time' => ['meeting_time', 'meetingTime'],
        'location' => ['location', 'location'], 'description' => ['description', 'description']];
    $changed = [];
    foreach ($fields as $label => [$old, $new]) {
        $differs = $label === 'credits'
            ? (float)($before[$old] ?? 0) !== (float)($after[$new] ?? 0)
            : trim((string)($before[$old] ?? '')) !== trim((string)($after[$new] ?? ''));
        if ($differs) $changed[] = $label;
    }
    return $changed;
}

/** Tells the students who saved a course that it was edited. At most one per course and day. */
function notifyFavoritedCourseUpdated(PDO $pdo, int $courseId, array $before, array $after): int
{
    if (!notificationsAvailable($pdo)) return 0;
    $changed = changedCourseFields($before, $after);
    if (!$changed) return 0;
    $q = $pdo->prepare('SELECT s.user_id FROM student_course_favorites f JOIN students s ON s.student_id=f.student_id WHERE f.course_id=? AND s.user_id IS NOT NULL');
    $q->execute([$courseId]);
    $body = "{$after['courseCode']} {$after['title']} was updated: " . implode(', ', $changed) . '.';
    $sent = 0;
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $userId) {
        if (createNotification($pdo, (int)$userId, 'course-updated', 'A course you saved was updated', $body, '#/student-courses', "course-updated:$courseId:" . gmdate('Ymd'))) $sent++;
    }
    return $sent;
}
