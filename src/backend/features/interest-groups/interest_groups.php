<?php

require_once __DIR__ . '/../courses/student_catalog.php';
require_once __DIR__ . '/post_interactions.php';
require_once __DIR__ . '/post_attachments.php';
require_once __DIR__ . '/meetup_announcements.php';
require_once __DIR__ . '/../notifications/events.php';

class InterestGroupPostNotFoundException extends RuntimeException {}
class InterestGroupPostAuthorRequiredException extends RuntimeException {}

class InterestGroupConflictException extends RuntimeException {}
class InterestGroupDetailConflictException extends InterestGroupConflictException
{
    public string $conflictCode;
    public function __construct(string $conflictCode, string $message)
    {
        $this->conflictCode = $conflictCode;
        parent::__construct($message);
    }
}
class InterestGroupNotFoundException extends RuntimeException {}
class InterestGroupMembershipNotFoundException extends RuntimeException {}
class InterestGroupMembershipRequiredException extends RuntimeException {}
class InterestGroupAdminRequiredException extends RuntimeException {}

function interestGroupCsrfValid(array $session, mixed $token): bool
{
    return is_string($token) && isset($session['interest_groups_csrf'])
        && is_string($session['interest_groups_csrf'])
        && hash_equals($session['interest_groups_csrf'], $token);
}

/** Decode the JSON contract used by interest group write endpoints. */
function interestGroupJsonInput(): array
{
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true);
    if (!is_array($input) || !str_starts_with(ltrim($raw), '{')) {
        throw new InvalidArgumentException('A JSON object is required.');
    }
    return $input;
}

function validateInterestGroupName(mixed $value, string $label, int $limit): string
{
    if (!is_string($value)) throw new InvalidArgumentException("$label is required.");
    $name = preg_replace('/^\s+|\s+$/u', '', $value);
    if ($name === null || $name === '') throw new InvalidArgumentException("$label is required.");
    if (mb_strlen($name, 'UTF-8') > $limit) {
        throw new InvalidArgumentException("$label must be $limit characters or fewer.");
    }
    return $name;
}

function parseInterestGroupId(mixed $value): ?int
{
    if (is_int($value)) return $value >= 1 && $value <= 2147483647 ? $value : null;
    if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value)) return null;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    return $id === false ? null : $id;
}

function parseInterestGroupAction(mixed $value): ?string
{
    return in_array($value, ['join', 'leave', 'request'], true) ? $value : null;
}

function parseInterestGroupRole(mixed $value): ?string
{
    return in_array($value, ['member', 'admin'], true) ? $value : null;
}

function validateInterestGroupSearch(mixed $value): ?string
{
    if ($value === null) return null;
    if (!is_string($value)) throw new InvalidArgumentException('Invalid search term.');
    $search = trim($value);
    if (mb_strlen($search, 'UTF-8') > 150) {
        throw new InvalidArgumentException('Search term must be 150 characters or fewer.');
    }
    return $search === '' ? null : $search;
}

function validateInterestGroupVisibility(mixed $value): string
{
    if (!in_array($value, ['Public', 'Private'], true)) {
        throw new InvalidArgumentException('Visibility must be Public or Private.');
    }
    return $value;
}

/** Called under the group lock for content reads and interaction operations. */
function requireInterestGroupContentAccess(PDO $pdo, ?int $studentId, int $groupId): void
{
    $statement = $pdo->prepare('SELECT g.visibility, m.student_id FROM interest_groups AS g
        LEFT JOIN interest_group_memberships AS m ON m.group_id = g.group_id AND m.student_id = ?
        WHERE g.group_id = ?');
    $statement->execute([$studentId, $groupId]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new InterestGroupNotFoundException();
    if ($row['visibility'] === 'Private' && $row['student_id'] === null) {
        throw new InterestGroupMembershipRequiredException('Private group content is available to approved members only.');
    }
}

function formatInterestGroup(array $row): array
{
    $group = [
        'group_id' => (int)$row['group_id'],
        'version' => (int)$row['version'],
        'group_name' => $row['group_name'],
        'interest_name' => $row['interest_name'],
        'visibility' => $row['visibility'],
        'admission_state' => (bool)$row['is_member'] ? 'member' : ((bool)$row['has_request'] ? 'pending' : 'nonmember'),
        'can_join' => $row['visibility'] === 'Public' && !(bool)$row['is_member'],
        'can_view_content' => $row['visibility'] === 'Public' || (bool)$row['is_member'],
        'member_count' => $row['visibility'] === 'Private' && !(bool)$row['is_member'] ? null : (int)$row['member_count'],
        'is_member' => (bool)$row['is_member'],
        'is_admin' => $row['role'] === 'admin',
        'matches_interests' => (bool)$row['matches_interests'],
        'created_at' => $row['created_at'],
    ];
    if (array_key_exists('joined_at', $row) && $row['joined_at'] !== null) {
        $group['joined_at'] = $row['joined_at'];
    }
    return $group;
}

/** EXISTS avoids multiplying groups when a student has repeated interests. */
function listInterestGroups(PDO $pdo, int $studentId, ?string $search = null,
    bool $membershipsOnly = false, ?int $groupId = null): array
{
    $sql = 'SELECT g.group_id, g.version, g.visibility, g.group_name, g.interest_name, g.created_at,
        m.joined_at, m.`role`, (m.student_id IS NOT NULL) AS is_member,
        EXISTS (SELECT 1 FROM interest_group_membership_requests AS r WHERE r.group_id = g.group_id AND r.student_id = ?) AS has_request,
        (SELECT COUNT(*) FROM interest_group_memberships AS counted
            WHERE counted.group_id = g.group_id) AS member_count,
        EXISTS (SELECT 1 FROM student_interests AS si
            WHERE si.student_id = ?
              AND LOWER(TRIM(si.interest_name)) = LOWER(TRIM(g.interest_name))) AS matches_interests
        FROM interest_groups AS g
        LEFT JOIN interest_group_memberships AS m
            ON m.group_id = g.group_id AND m.student_id = ?';
    $params = [$studentId, $studentId, $studentId];
    $where = [];
    if ($membershipsOnly) $where[] = 'm.student_id IS NOT NULL';
    if ($groupId !== null) {
        $where[] = 'g.group_id = ?';
        $params[] = $groupId;
    }
    if ($search !== null) {
        $where[] = "(LOWER(g.group_name) LIKE LOWER(?) ESCAPE '!' OR LOWER(g.interest_name) LIKE LOWER(?) ESCAPE '!')";
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
        $params[] = $pattern;
        $params[] = $pattern;
    }
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= $membershipsOnly
        ? ' ORDER BY m.joined_at DESC, g.group_id DESC'
        : ' ORDER BY matches_interests DESC, LOWER(TRIM(g.interest_name)), LOWER(TRIM(g.group_name)), g.group_id';
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return array_map('formatInterestGroup', $statement->fetchAll(PDO::FETCH_ASSOC));
}

function getInterestGroup(PDO $pdo, int $studentId, int $groupId): array
{
    $groups = listInterestGroups($pdo, $studentId, null, false, $groupId);
    if (!$groups) throw new InterestGroupNotFoundException();
    return [...$groups[0], 'current_student_id' => $studentId];
}

function interestGroupExists(PDO $pdo, int $groupId): bool
{
    $statement = $pdo->prepare('SELECT 1 FROM interest_groups WHERE group_id = ?');
    $statement->execute([$groupId]);
    return $statement->fetchColumn() !== false;
}

function interestGroupNamesExist(PDO $pdo, string $groupName, string $interestName): bool
{
    $statement = $pdo->prepare('SELECT 1 FROM interest_groups
        WHERE LOWER(TRIM(group_name)) = LOWER(TRIM(?))
          AND LOWER(TRIM(interest_name)) = LOWER(TRIM(?)) LIMIT 1');
    $statement->execute([$groupName, $interestName]);
    return $statement->fetchColumn() !== false;
}

/** The transaction makes creation and creator membership an all-or-nothing operation. */
function createInterestGroup(PDO $pdo, int $studentId, string $groupName, string $interestName, mixed $visibility = 'Public'): array
{
    $visibility = validateInterestGroupVisibility($visibility);
    if (interestGroupNamesExist($pdo, $groupName, $interestName)) {
        throw new InterestGroupConflictException('A group with that name already exists for this interest.');
    }
    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare('INSERT INTO interest_groups
            (group_name, interest_name, created_by_student_id, visibility) VALUES (?, ?, ?, ?)');
        $statement->execute([$groupName, $interestName, $studentId, $visibility]);
        $groupId = (int)$pdo->lastInsertId();
        $statement = $pdo->prepare("INSERT INTO interest_group_memberships (group_id, student_id, `role`) VALUES (?, ?, 'admin')");
        $statement->execute([$groupId, $studentId]);
        $groups = listInterestGroups($pdo, $studentId, null, false, $groupId);
        if (!$groups) throw new RuntimeException('Created group could not be loaded.');
        $group = $groups[0];
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && $error->getCode() === '23000'
            && interestGroupNamesExist($pdo, $groupName, $interestName)) {
            throw new InterestGroupConflictException('A group with that name already exists for this interest.');
        }
        throw $error;
    }
    return $group;
}

function joinInterestGroup(PDO $pdo, int $studentId, int $groupId): void
{
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        $statement = $pdo->prepare('SELECT visibility FROM interest_groups WHERE group_id = ?');
        $statement->execute([$groupId]);
        if ($statement->fetchColumn() === 'Private') {
            throw new InterestGroupMembershipRequiredException('Admin approval is required to join this private group. Refresh and choose Request to Join.');
        }
        $statement = $pdo->prepare('INSERT INTO interest_group_memberships (group_id, student_id) VALUES (?, ?)');
        $statement->execute([$groupId, $studentId]);
        $statement = $pdo->prepare('DELETE FROM interest_group_membership_requests WHERE group_id = ? AND student_id = ?');
        $statement->execute([$groupId, $studentId]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && $error->getCode() === '23000') {
            if (!interestGroupExists($pdo, $groupId)) throw new InterestGroupNotFoundException();
            $statement = $pdo->prepare('SELECT 1 FROM interest_group_memberships WHERE group_id = ? AND student_id = ?');
            $statement->execute([$groupId, $studentId]);
            if ($statement->fetchColumn() !== false) throw new InterestGroupConflictException('You are already a member of this group.');
        }
        throw $error;
    }
}

/** Idempotent private application. A group lock serializes requests with joins and visibility changes. */
function requestInterestGroupMembership(PDO $pdo, int $studentId, int $groupId): array
{
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        $statement = $pdo->prepare('SELECT 1 FROM interest_group_memberships WHERE group_id = ? AND student_id = ?');
        $statement->execute([$groupId, $studentId]);
        if ($statement->fetchColumn() !== false) throw new InterestGroupConflictException('You are already a member of this group.');
        $statement = $pdo->prepare('SELECT visibility FROM interest_groups WHERE group_id = ?');
        $statement->execute([$groupId]);
        if ($statement->fetchColumn() !== 'Private') throw new InterestGroupConflictException('This group is Public. Refresh and choose Join to become a member.');
        $statement = $pdo->prepare('SELECT 1 FROM interest_group_membership_requests WHERE group_id = ? AND student_id = ?');
        $statement->execute([$groupId, $studentId]);
        if ($statement->fetchColumn() === false) {
            $statement = $pdo->prepare('INSERT INTO interest_group_membership_requests (group_id, student_id) VALUES (?, ?)');
            $statement->execute([$groupId, $studentId]);
        }
        $group = getInterestGroup($pdo, $studentId, $groupId);
        $pdo->commit();
        return $group;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function leaveInterestGroup(PDO $pdo, int $studentId, int $groupId): void
{
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        $statement = $pdo->prepare('SELECT `role` FROM interest_group_memberships WHERE group_id = ? AND student_id = ?');
        $statement->execute([$groupId, $studentId]);
        $role = $statement->fetchColumn();
        if ($role === false) throw new InterestGroupMembershipNotFoundException();
        if ($role === 'admin' && countInterestGroupAdmins($pdo, $groupId) <= 1) {
            throw new InterestGroupConflictException('The last group admin cannot leave.');
        }
        $statement = $pdo->prepare('DELETE FROM interest_group_memberships WHERE group_id = ? AND student_id = ?');
        $statement->execute([$groupId, $studentId]);
        if ($statement->rowCount() === 0) throw new InterestGroupMembershipNotFoundException();
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

/** Serialize all role changes and admin departures on the group row. */
function lockInterestGroupForRoleChange(PDO $pdo, int $groupId): void
{
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
    $statement = $pdo->prepare('SELECT group_id FROM interest_groups WHERE group_id = ?' . $lock);
    $statement->execute([$groupId]);
    if ($statement->fetchColumn() === false) throw new InterestGroupNotFoundException();
}

function countInterestGroupAdmins(PDO $pdo, int $groupId): int
{
    $statement = $pdo->prepare("SELECT COUNT(*) FROM interest_group_memberships WHERE group_id = ? AND `role` = 'admin'");
    $statement->execute([$groupId]);
    return (int)$statement->fetchColumn();
}

function formatInterestGroupMember(array $row): array
{
    return [
        'student_id' => (int)$row['student_id'],
        'full_name' => trim($row['first_name'] . ' ' . $row['last_name']),
        'role' => $row['role'],
    ];
}

/** Only current members may see the directory. */
function listInterestGroupMembers(PDO $pdo, int $studentId, int $groupId): array
{
    $statement = $pdo->prepare('SELECT s.student_id, s.first_name, s.last_name, member.`role`
        FROM interest_group_memberships AS requester
        JOIN interest_group_memberships AS member ON member.group_id = requester.group_id
        JOIN students AS s ON s.student_id = member.student_id
        WHERE requester.group_id = ? AND requester.student_id = ?
        ORDER BY CASE WHEN member.`role` = \'admin\' THEN 0 ELSE 1 END,
            LOWER(s.first_name), LOWER(s.last_name), s.student_id');
    $statement->execute([$groupId, $studentId]);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) {
        if (!interestGroupExists($pdo, $groupId)) throw new InterestGroupNotFoundException();
        throw new InterestGroupMembershipRequiredException('Join this group to view its members.');
    }

    // No consent or visibility field permits disclosing student email addresses to peers.
    return array_map('formatInterestGroupMember', $rows);
}

/** An admin can change a current member's role without removing the last admin. */
function setInterestGroupMemberRole(PDO $pdo, int $actorStudentId, int $groupId,
    int $targetStudentId, string $role): array
{
    if (parseInterestGroupRole($role) === null) throw new InvalidArgumentException('A valid role is required.');
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        $statement = $pdo->prepare('SELECT `role` FROM interest_group_memberships WHERE group_id = ? AND student_id = ?');
        $statement->execute([$groupId, $actorStudentId]);
        if ($statement->fetchColumn() !== 'admin') {
            throw new InterestGroupAdminRequiredException('Group admin access required.');
        }
        $statement = $pdo->prepare('SELECT m.`role`, s.student_id, s.first_name, s.last_name
            FROM interest_group_memberships AS m
            JOIN students AS s ON s.student_id = m.student_id
            WHERE m.group_id = ? AND m.student_id = ?');
        $statement->execute([$groupId, $targetStudentId]);
        $member = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$member) throw new InterestGroupMembershipNotFoundException();
        $promoted = false;
        if ($member['role'] !== $role) {
            $promoted = $role === 'admin';
            if ($member['role'] === 'admin' && countInterestGroupAdmins($pdo, $groupId) <= 1) {
                throw new InterestGroupConflictException('The last group admin cannot be removed.');
            }
            $statement = $pdo->prepare('UPDATE interest_group_memberships SET `role` = ?
                WHERE group_id = ? AND student_id = ?');
            $statement->execute([$role, $groupId, $targetStudentId]);
            $member['role'] = $role;
        }
        $pdo->commit();
        if ($promoted) notifyQuietly(fn() => notifyGroupAdminGranted($pdo, $groupId, $targetStudentId, $actorStudentId));
        return formatInterestGroupMember($member);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function validateInterestGroupPostBody(mixed $value): string
{
    if (!is_string($value)) throw new InvalidArgumentException('Post text is required.');
    $body = preg_replace('/^\s+|\s+$/u', '', $value);
    if ($body === null || $body === '') throw new InvalidArgumentException('Post text is required.');
    if (mb_strlen($body, 'UTF-8') > 2000) {
        throw new InvalidArgumentException('Post text must be 2000 characters or fewer.');
    }
    return $body;
}

function formatInterestGroupPost(array $row): array
{
    $name = $row['first_name'] === null ? 'Former student'
        : trim(($row['preferred_name'] ?: $row['first_name']) . ' ' . $row['last_name']);
    return [
        'attachments' => [],
        'post_id' => (int)$row['post_id'],
        'group_id' => (int)$row['group_id'],
        'body' => $row['body'],
        'author_name' => $name,
        'author_student_id' => $row['author_student_id'] === null ? null : (int)$row['author_student_id'],
        'can_manage' => (bool)$row['can_manage'],
        'created_at' => $row['created_at'],
        'comment_count' => (int)$row['comment_count'],
        'like_count' => (int)$row['like_count'],
        'liked_by_me' => (bool)$row['liked_by_me'],
        'can_comment' => (bool)$row['can_comment'],
        'can_like' => (bool)$row['can_like'],
    ];
}

function listInterestGroupPosts(PDO $pdo, int $groupId, ?int $studentId = null, ?int $limit = null, int $offset = 0): array
{
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        requireInterestGroupContentAccess($pdo, $studentId, $groupId);
        if (($limit !== null && ($limit < 1 || $limit > 100)) || $offset < 0 || ($offset && $limit === null)) throw new InvalidArgumentException('Invalid post page.');
        $filter='';
        $member=$pdo->prepare('SELECT 1 FROM interest_group_memberships WHERE group_id=? AND student_id=?');$member->execute([$groupId,$studentId]);
        if (!$member->fetchColumn() && interestGroupAnnouncementSchemaAvailable($pdo)) $filter=' AND NOT EXISTS (SELECT 1 FROM interest_group_meetup_announcements a WHERE a.post_id=p.post_id)';
        $page=$limit===null ? '' : ' LIMIT '.$limit.' OFFSET '.$offset;
        $statement = $pdo->prepare(interestGroupPostSelect() . '
            WHERE p.group_id = ?'.$filter.' ORDER BY p.created_at DESC, p.post_id DESC'.$page);
        $statement->execute([$studentId, $studentId, $groupId]);
        $posts = annotateInterestGroupMeetupPosts($pdo, array_map('formatInterestGroupPost', $statement->fetchAll(PDO::FETCH_ASSOC)), $studentId);
        $posts = interestGroupAttachMetadata($pdo, $posts);
        if ($ownsTransaction) $pdo->commit();
        return $posts;
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function createInterestGroupPost(PDO $pdo, int $studentId, int $groupId, string $body, array $uploads = []): array
{
    $body = validateInterestGroupPostBody($body);
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        // Membership remains checked by INSERT; the transaction also protects response reads.
        $statement = $pdo->prepare('INSERT INTO interest_group_posts (group_id, author_student_id, body)
            SELECT m.group_id, m.student_id, ? FROM interest_group_memberships AS m
            WHERE m.group_id = ? AND m.student_id = ?');
        $statement->execute([$body, $groupId, $studentId]);
        if ($statement->rowCount() === 0) {
            if (!interestGroupExists($pdo, $groupId)) throw new InterestGroupNotFoundException();
            throw new InterestGroupMembershipRequiredException('Join this group before posting.');
        }
        $postId = (int)$pdo->lastInsertId();
        if ($uploads) {
            if (!interestGroupAttachmentSchemaAvailable($pdo)) throw new InterestGroupUploadUnavailableException('Apply the attachment migration before uploading files.');
            interestGroupPersistAttachments($pdo, $postId, $uploads);
        }
        $statement = $pdo->prepare(interestGroupPostSelect() . ' WHERE p.post_id = ?');
        $statement->execute([$studentId, $studentId, $postId]);
        $post = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$post) throw new RuntimeException('Created post could not be loaded.');
        $result = interestGroupAttachMetadata($pdo, [formatInterestGroupPost($post)])[0];
        $pdo->commit();
        return $result;
    } catch (Throwable $error) {
        try { if ($pdo->inTransaction()) $pdo->rollBack(); } catch (Throwable $rollbackError) { /* Preserve the original error. */ }
        // A lost commit acknowledgement may still mean a successful save. SQL owns all
        // new content; never remove potentially committed rows after a transport failure.
        throw $error;
    }
}

/** BIGINT post IDs must fit PHP's positive integer range; group IDs remain INT. */
function parseInterestGroupPostId(mixed $value): ?int
{
    if (!is_int($value) && (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value))) return null;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

/** Serialize with leave/role operations, and hold membership/post locks until commit.
 * SQLite fixture transactions use its database writer serialization instead of FOR UPDATE.
 */
function mutateInterestGroupPost(PDO $pdo, int $studentId, int $groupId, int $postId,
    ?string $body): ?array
{
    if ($body !== null) $body = validateInterestGroupPostBody($body);
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
        $statement = $pdo->prepare('SELECT student_id FROM interest_group_memberships
            WHERE group_id = ? AND student_id = ?' . $lock);
        $statement->execute([$groupId, $studentId]);
        if ($statement->fetchColumn() === false) {
            throw new InterestGroupMembershipRequiredException('Join this group before changing posts.');
        }
        $statement = $pdo->prepare('SELECT author_student_id FROM interest_group_posts
            WHERE post_id = ? AND group_id = ?' . $lock);
        $statement->execute([$postId, $groupId]);
        $post = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$post) throw new InterestGroupPostNotFoundException();
        if (interestGroupAnnouncement($pdo, 'post_id', $postId)) {
            throw new InterestGroupPostAuthorRequiredException('Change official announcements through meetup management.');
        }
        if ($post['author_student_id'] === null || (int)$post['author_student_id'] !== $studentId) {
            throw new InterestGroupPostAuthorRequiredException('Only the post author can change this post.');
        }
        if ($body === null) {
            interestGroupQueueAttachmentCleanup($pdo, 'p.post_id', $postId);
            $statement = $pdo->prepare('DELETE FROM interest_group_posts WHERE post_id = ? AND group_id = ? AND author_student_id = ?');
            $statement->execute([$postId, $groupId, $studentId]);
            $saved = null;
        } else {
            // Do not use affected-row count: saving unchanged valid text succeeds.
            $statement = $pdo->prepare('UPDATE interest_group_posts SET body = ? WHERE post_id = ? AND group_id = ? AND author_student_id = ?');
            $statement->execute([$body, $postId, $groupId, $studentId]);
            $statement = $pdo->prepare(interestGroupPostSelect() . ' WHERE p.post_id = ?');
            $statement->execute([$studentId, $studentId, $postId]);
            $saved = interestGroupAttachMetadata($pdo, [formatInterestGroupPost($statement->fetch(PDO::FETCH_ASSOC))])[0];
        }
        $pdo->commit();
        if ($body === null) interestGroupTryAttachmentCleanup($pdo);
        return $saved;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}


/** Detail versioning is independent of membership/content changes.
 * Lock group -> actor membership -> check version -> mutate. Child removal is
 * entirely FK-driven; a sole admin may intentionally delete the entire group.
 */
function manageInterestGroup(PDO $pdo, int $studentId, int $groupId, int $version,
    ?array $details): array
{
    if (parseInterestGroupId($groupId) === null || parseInterestGroupId($version) === null) {
        throw new InvalidArgumentException('Valid group ID and version are required.');
    }
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
        $statement = $pdo->prepare('SELECT `role` FROM interest_group_memberships WHERE group_id = ? AND student_id = ?' . $lock);
        $statement->execute([$groupId, $studentId]);
        $role = $statement->fetchColumn();
        if ($role === false) throw new InterestGroupMembershipRequiredException('Current group membership required.');
        if ($role !== 'admin') throw new InterestGroupAdminRequiredException('Group admin access required.');
        $statement = $pdo->prepare('SELECT version FROM interest_groups WHERE group_id = ?' . $lock);
        $statement->execute([$groupId]);
        if ((int)$statement->fetchColumn() !== $version) {
            throw new InterestGroupDetailConflictException('stale_version', 'The group changed. Refresh and review before editing or deleting.');
        }
        if ($details === null) {
            interestGroupQueueAttachmentCleanup($pdo, 'p.group_id', $groupId);
            $statement = $pdo->prepare('DELETE FROM interest_groups WHERE group_id = ? AND version = ?');
            $statement->execute([$groupId, $version]);
            $result = ['group_id' => $groupId];
        } else {
            $name = validateInterestGroupName($details['group_name'] ?? null, 'Group name', 150);
            $interest = validateInterestGroupName($details['interest_name'] ?? null, 'Interest name', 100);
            // Older clients omit visibility: preserve the saved value rather than resetting it.
            $statement = $pdo->prepare('SELECT visibility FROM interest_groups WHERE group_id = ?');
            $statement->execute([$groupId]);
            $visibility = array_key_exists('visibility', $details)
                ? validateInterestGroupVisibility($details['visibility']) : $statement->fetchColumn();
            $statement = $pdo->prepare('UPDATE interest_groups SET group_name = ?, interest_name = ?, visibility = ?, version = version + 1 WHERE group_id = ? AND version = ?');
            try {
                $statement->execute([$name, $interest, $visibility, $groupId, $version]);
            } catch (PDOException $error) {
                // Only translate uniqueness violations, never FK/other integrity errors.
                if ((int)($error->errorInfo[1] ?? 0) === 1062 ||
                    ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' && str_contains($error->getMessage(), 'UNIQUE constraint failed'))) {
                    throw new InterestGroupDetailConflictException('duplicate_group', 'A group with that name already exists for this interest.');
                }
                throw $error;
            }
            $result = ['group' => getInterestGroup($pdo, $studentId, $groupId)];
        }
        $pdo->commit();
        if ($details === null) interestGroupTryAttachmentCleanup($pdo);
        return $result;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
