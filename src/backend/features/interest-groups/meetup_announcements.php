<?php
/** Publication metadata only. Ordinary posts continue working before migration 055. */
class InterestGroupPublicationUnavailableException extends RuntimeException {}

function interestGroupAnnouncementSchemaAvailable(PDO $pdo): bool
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        return (bool)$pdo->query("SHOW TABLES LIKE 'interest_group_meetup_announcements'")->fetch();
    }
    return (bool)$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='interest_group_meetup_announcements'")->fetch();
}

function interestGroupAnnouncement(PDO $pdo, string $key, int $id): ?array
{
    if (!in_array($key, ['post_id','meetup_id','source_slot_id'], true)) throw new LogicException('Invalid announcement lookup.');
    if (!interestGroupAnnouncementSchemaAvailable($pdo)) return null;
    $q = $pdo->prepare("SELECT * FROM interest_group_meetup_announcements WHERE $key=?");
    $q->execute([$id]);
    $row=$q->fetch(PDO::FETCH_ASSOC) ?: null;
    return $row ? hydrateInterestGroupAnnouncement($pdo,$row) : null;
}

/** Nullable snapshots support pre-056 rows; recover old cancelled server-generated bodies read-only. */
function hydrateInterestGroupAnnouncement(PDO $pdo,array $row): array
{
    if (!empty($row['starts_at_utc'])) return $row;
    if ($row['meetup_id'] !== null) {
        $q=$pdo->prepare('SELECT title,location,starts_at_utc,ends_at_utc FROM interest_group_meetups WHERE meetup_id=? AND group_id=?');
        $q->execute([$row['meetup_id'],$row['group_id']]);$m=$q->fetch(PDO::FETCH_ASSOC);
        if($m)return [...$row,'event_title'=>$m['title'],'event_location'=>$m['location'],'starts_at_utc'=>$m['starts_at_utc'],'ends_at_utc'=>$m['ends_at_utc']];
    }
    $q=$pdo->prepare('SELECT body FROM interest_group_posts WHERE post_id=? AND group_id=?');$q->execute([$row['post_id'],$row['group_id']]);$body=$q->fetchColumn();
    if(is_string($body)&&preg_match('/^(?:Cancelled|Official) meetup: (.*?)\nWhen: (.*?) – (.*?) \(America\/New_York\)\nLocation: (.*)$/sD',$body,$m)) {
        try {
            $zone=new DateTimeZone('UTC');
            return [...$row,'event_title'=>$m[1],'event_location'=>$m[4],
                'starts_at_utc'=>(new DateTimeImmutable($m[2]))->setTimezone($zone)->format('Y-m-d H:i:s'),
                'ends_at_utc'=>(new DateTimeImmutable($m[3]))->setTimezone($zone)->format('Y-m-d H:i:s')];
        } catch(Throwable $e) { /* Unknown legacy text: do not invent a schedule. */ }
    }
    return $row;
}

function interestGroupAnnouncementDestination(int $groupId, int $postId): string
{
    return "#/interest-group?group_id=$groupId&post_id=$postId";
}

function formatInterestGroupAnnouncement(array $row): array
{
    return ['post_id'=>(int)$row['post_id'], 'group_id'=>(int)$row['group_id'],
        'meetup_id'=>$row['meetup_id'] === null ? null : (int)$row['meetup_id'],
        'source_slot_id'=>(int)$row['source_slot_id'], 'state'=>$row['state'],
        'title'=>$row['event_title'] ?? $row['publication_title'], 'location'=>$row['event_location'] ?? $row['publication_location'],
        'starts_at'=>empty($row['starts_at_utc']) ? null : str_replace(' ','T',$row['starts_at_utc']).'Z',
        'ends_at'=>empty($row['ends_at_utc']) ? null : str_replace(' ','T',$row['ends_at_utc']).'Z',
        'link'=>interestGroupAnnouncementDestination((int)$row['group_id'], (int)$row['post_id'])];
}

function interestGroupMeetupAnnouncementBody(array $meetup, bool $cancelled = false): string
{
    $zone = new DateTimeZone('America/New_York');
    $start = (new DateTimeImmutable($meetup['starts_at'], new DateTimeZone('UTC')))->setTimezone($zone);
    $end = (new DateTimeImmutable($meetup['ends_at'], new DateTimeZone('UTC')))->setTimezone($zone);
    return ($cancelled ? 'Cancelled meetup: ' : 'Official meetup: ') . $meetup['title']
        . "\nWhen: " . $start->format('D, M j, Y g:i A T') . ' – ' . $end->format('D, M j, Y g:i A T')
        . " (America/New_York)\nLocation: " . $meetup['location'];
}

/** Caller holds the publication transaction and group lock; do not nest post transactions. */
function createInterestGroupMeetupAnnouncement(PDO $pdo, int $publisher, array $meetup): array
{
    $body = validateInterestGroupPostBody(interestGroupMeetupAnnouncementBody($meetup));
    $q = $pdo->prepare('INSERT INTO interest_group_posts (group_id,author_student_id,body) VALUES (?,?,?)');
    $q->execute([$meetup['group_id'], $publisher, $body]);
    $postId = (int)$pdo->lastInsertId();
    $q = $pdo->prepare('INSERT INTO interest_group_meetup_announcements
        (source_slot_id,group_id,meetup_id,post_id,publication_title,publication_location,event_title,event_location,starts_at_utc,ends_at_utc) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $q->execute([$meetup['slot_id'], $meetup['group_id'], $meetup['meetup_id'], $postId, $meetup['title'], $meetup['location'], $meetup['title'], $meetup['location'],
        gmdate('Y-m-d H:i:s',strtotime($meetup['starts_at'])),gmdate('Y-m-d H:i:s',strtotime($meetup['ends_at']))]);
    return formatInterestGroupAnnouncement(interestGroupAnnouncement($pdo, 'post_id', $postId));
}

function syncInterestGroupMeetupAnnouncement(PDO $pdo, array $meetup, bool $cancelled = false): void
{
    $row = interestGroupAnnouncement($pdo, 'meetup_id', $meetup['meetup_id']);
    if (!$row) return; // Existing pre-055 meetups are never backfilled.
    $q = $pdo->prepare('UPDATE interest_group_posts SET body=? WHERE post_id=? AND group_id=?');
    $q->execute([interestGroupMeetupAnnouncementBody($meetup, $cancelled), $row['post_id'], $meetup['group_id']]);
    $q=$pdo->prepare('UPDATE interest_group_meetup_announcements SET event_title=?,event_location=?,starts_at_utc=?,ends_at_utc=? WHERE post_id=?');
    $q->execute([$meetup['title'],$meetup['location'],gmdate('Y-m-d H:i:s',strtotime($meetup['starts_at'])),gmdate('Y-m-d H:i:s',strtotime($meetup['ends_at'])),$row['post_id']]);
    if ($cancelled) {
        $pdo->prepare("UPDATE interest_group_meetup_announcements SET state='cancelled' WHERE post_id=?")->execute([$row['post_id']]);
    }
}

/** Preserve meetup member-only access, even though ordinary Public posts are discoverable. */
function annotateInterestGroupMeetupPosts(PDO $pdo, array $posts, ?int $student): array
{
    if (!$posts || !interestGroupAnnouncementSchemaAvailable($pdo)) return $posts;
    $group = (int)$posts[0]['group_id'];
    $q = $pdo->prepare('SELECT 1 FROM interest_group_memberships WHERE group_id=? AND student_id=?');
    $q->execute([$group,$student]); $member = (bool)$q->fetchColumn();
    $q = $pdo->prepare('SELECT * FROM interest_group_meetup_announcements WHERE group_id=?');
    $q->execute([$group]); $rows = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $rows[(int)$row['post_id']] = $row;
    $result = [];
    foreach ($posts as $post) {
        $announcement = $rows[$post['post_id']] ?? null;
        if ($announcement && !$member) continue;
        $post['meetup_announcement'] = $announcement ? formatInterestGroupAnnouncement(hydrateInterestGroupAnnouncement($pdo,$announcement)) : null;
        if ($announcement) $post['can_manage'] = false; // Changes go through authorized meetup management.
        $result[] = $post;
    }
    return $result;
}
