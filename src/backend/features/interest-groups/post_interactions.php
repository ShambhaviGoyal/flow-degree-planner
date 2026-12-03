<?php

/** Loaded by interest_groups.php; uses the same identity, CSRF and transaction helpers. */
class InterestGroupCommentConflictException extends RuntimeException {}

/** Two viewer parameters. Separate aggregates prevent comment/like join multiplication. */
function interestGroupPostSelect(): string
{
    return 'SELECT p.*, s.first_name, s.last_name, s.preferred_name,
        (p.author_student_id = m.student_id) AS can_manage,
        (m.student_id IS NOT NULL) AS can_comment,
        (m.student_id IS NOT NULL) AS can_like,
        (v.student_id IS NOT NULL) AS liked_by_me,
        COALESCE(c.comment_count, 0) AS comment_count,
        COALESCE(l.like_count, 0) AS like_count
        FROM interest_group_posts AS p
        LEFT JOIN students AS s ON s.student_id = p.author_student_id
        LEFT JOIN interest_group_memberships AS m ON m.group_id = p.group_id AND m.student_id = ?
        LEFT JOIN interest_group_post_likes AS v ON v.post_id = p.post_id AND v.student_id = ?
        LEFT JOIN (SELECT post_id, COUNT(*) AS comment_count FROM interest_group_post_comments GROUP BY post_id) AS c
            ON c.post_id = p.post_id
        LEFT JOIN (SELECT post_id, COUNT(*) AS like_count FROM interest_group_post_likes GROUP BY post_id) AS l
            ON l.post_id = p.post_id';
}

function validateInterestGroupCommentBody(mixed $value): string
{
    if (!is_string($value)) throw new InvalidArgumentException('Comment text is required.');
    $body = preg_replace('/^\s+|\s+$/u', '', $value);
    if ($body === null || $body === '') throw new InvalidArgumentException('Comment text is required.');
    if (mb_strlen($body, 'UTF-8') > 2000) {
        throw new InvalidArgumentException('Comment text must be 2000 characters or fewer.');
    }
    return $body;
}

function validateInterestGroupCommentRequestKey(mixed $value): string
{
    if (!is_string($value) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $value)) {
        throw new InvalidArgumentException('A request_key of 1 to 64 ASCII letters, digits, underscores or hyphens is required.');
    }
    return $value;
}

/** Caller owns a transaction. Same group -> membership -> post lock order as #190.
 * Even retries check membership and the group/post association before inspecting a key.
 */
function lockInterestGroupInteraction(PDO $pdo, int $studentId, int $groupId,
    int $postId, bool $membershipRequired): bool
{
    lockInterestGroupForRoleChange($pdo, $groupId);
    requireInterestGroupContentAccess($pdo, $studentId, $groupId);
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
    $statement = $pdo->prepare('SELECT student_id FROM interest_group_memberships
        WHERE group_id = ? AND student_id = ?' . $lock);
    $statement->execute([$groupId, $studentId]);
    $member = $statement->fetchColumn() !== false;
    if ($membershipRequired && !$member) {
        throw new InterestGroupMembershipRequiredException('Join this group before interacting with posts.');
    }
    $statement = $pdo->prepare('SELECT post_id FROM interest_group_posts WHERE group_id = ? AND post_id = ?' . $lock);
    $statement->execute([$groupId, $postId]);
    if ($statement->fetchColumn() === false) throw new InterestGroupPostNotFoundException();
    if (!$member && interestGroupAnnouncement($pdo, 'post_id', $postId)) {
        throw new InterestGroupMembershipRequiredException('Join this group to view meetup announcements.');
    }
    return $member;
}

function formatInterestGroupComment(array $row, ?int $viewer = null): array
{
    return [
        'comment_id' => (int)$row['comment_id'],
        'post_id' => (int)$row['post_id'],
        'author_student_id' => (bool)$row['is_deleted'] || $row['author_student_id'] === null ? null : (int)$row['author_student_id'],
        'parent_comment_id' => $row['parent_comment_id'] === null ? null : (int)$row['parent_comment_id'],
        'is_deleted' => (bool)$row['is_deleted'],
        'edited_at' => $row['edited_at'],
        'can_manage' => !(bool)$row['is_deleted'] && $viewer !== null && (int)$row['author_student_id'] === $viewer,
        'can_like' => !(bool)$row['is_deleted'] && $row['author_student_id'] !== null && (int)$row['author_student_id'] !== $viewer,
        'like_count' => (bool)$row['is_deleted'] ? 0 : (int)$row['comment_like_count'],
        'liked_by_me' => !(bool)$row['is_deleted'] && (bool)$row['comment_liked_by_me'],
        'author_name' => (bool)$row['is_deleted'] ? null : ($row['first_name'] === null ? 'Former student'
            : trim(($row['preferred_name'] ?: $row['first_name']) . ' ' . $row['last_name'])),
        'body' => (bool)$row['is_deleted'] ? 'Comment deleted' : $row['body'],
        'created_at' => $row['created_at'],
    ];
}

function interestGroupCommentSelect(?int $viewer = null): string
{
    return 'SELECT c.*, s.first_name, s.last_name, s.preferred_name,
        (SELECT COUNT(*) FROM interest_group_comment_likes cl WHERE cl.comment_id=c.comment_id) AS comment_like_count,
        EXISTS (SELECT 1 FROM interest_group_comment_likes cl WHERE cl.comment_id=c.comment_id AND cl.student_id=' . (int)$viewer . ') AS comment_liked_by_me
        FROM interest_group_post_comments AS c
        LEFT JOIN students AS s ON s.student_id = c.author_student_id';
}

/** All public interaction operations commit response reads with their writes. */
function interestGroupPostInteraction(PDO $pdo, int $studentId, int $groupId, int $postId,
    string $operation, mixed $body = null, mixed $requestKey = null, ?int $commentId = null): array
{
    if (!in_array($operation, ['comments', 'comment', 'likes', 'like', 'unlike', 'reply', 'comment-edit', 'comment-delete', 'comment-like', 'comment-unlike'], true)) {
        throw new InvalidArgumentException('Invalid post interaction.');
    }
    if (in_array($operation, ['comment','reply','comment-edit'], true)) {
        $body = validateInterestGroupCommentBody($body);
        if ($operation !== 'comment-edit') $requestKey = validateInterestGroupCommentRequestKey($requestKey);
    }
    $pdo->beginTransaction();
    try {
        $member = lockInterestGroupInteraction($pdo, $studentId, $groupId, $postId, $operation !== 'likes');
        $result = ['group_id' => $groupId, 'post_id' => $postId];
        $target = null;
        if ($operation === 'reply' || str_starts_with($operation, 'comment-')) {
            $q=$pdo->prepare(interestGroupCommentSelect($studentId).' WHERE c.comment_id=? AND c.post_id=?');
            $q->execute([$commentId,$postId]); $target=$q->fetch(PDO::FETCH_ASSOC);
            if (!$target) throw new InterestGroupPostNotFoundException('Comment not found in this post.');
            if ((bool)$target['is_deleted']) throw new InterestGroupCommentConflictException('Comment deleted. Refresh comments.');
            if ($operation === 'reply' && $target['parent_comment_id'] !== null) throw new InvalidArgumentException('Replies must target a top-level comment.');
            if (in_array($operation,['comment-edit','comment-delete'],true) && (int)$target['author_student_id'] !== $studentId)
                throw new InterestGroupMembershipRequiredException('Only the comment author may edit or delete it.');
            if ($operation === 'comment-like' && ((int)$target['author_student_id'] === $studentId || $target['author_student_id'] === null))
                throw new InterestGroupMembershipRequiredException('Only other students’ comments can be liked.');
        }
        if ($operation === 'comment' || $operation === 'reply') {
            $statement = $pdo->prepare(interestGroupCommentSelect($studentId) . '
                WHERE c.post_id = ? AND c.author_student_id = ? AND c.request_key = ?');
            $statement->execute([$postId, $studentId, $requestKey]);
            $existing = $statement->fetch(PDO::FETCH_ASSOC);
            if ($existing && ((bool)$existing['is_deleted'] || $existing['body'] !== $body || ($existing['parent_comment_id'] === null ? null : (int)$existing['parent_comment_id']) !== ($operation === 'reply' ? $commentId : null))) {
                throw new InterestGroupCommentConflictException('This request_key was already used with different comment text.');
            }
            $result['replayed'] = (bool)$existing;
            if (!$existing) {
                // The group/post locks serialize concurrent retries; the UNIQUE key is a second guard.
                $statement = $pdo->prepare('INSERT INTO interest_group_post_comments (post_id, author_student_id, request_key, body, parent_comment_id) VALUES (?, ?, ?, ?, ?)');
                $statement->execute([$postId, $studentId, $requestKey, $body, $operation === 'reply' ? $commentId : null]);
                $id = (int)$pdo->lastInsertId();
                $statement = $pdo->prepare(interestGroupCommentSelect($studentId) . ' WHERE c.comment_id = ?');
                $statement->execute([$id]);
                $existing = $statement->fetch(PDO::FETCH_ASSOC);
            }
            $result['comment'] = formatInterestGroupComment($existing, $studentId);
        } elseif ($target !== null) {
            if ($operation === 'comment-edit') {
                $q=$pdo->prepare('UPDATE interest_group_post_comments SET body=?, edited_at=CURRENT_TIMESTAMP WHERE comment_id=?'); $q->execute([$body,$commentId]);
            } elseif ($operation === 'comment-delete') {
                // Clear text in storage; retain author internally for request-key deduplication, never in deleted payloads.
                $q=$pdo->prepare("UPDATE interest_group_post_comments SET body='', is_deleted=1 WHERE comment_id=?"); $q->execute([$commentId]);
                $q=$pdo->prepare('DELETE FROM interest_group_comment_likes WHERE comment_id=?'); $q->execute([$commentId]);
            } elseif ($operation === 'comment-like') {
                $q=$pdo->prepare('SELECT 1 FROM interest_group_comment_likes WHERE comment_id=? AND student_id=?'); $q->execute([$commentId,$studentId]);
                if ($q->fetchColumn()===false) {$q=$pdo->prepare('INSERT INTO interest_group_comment_likes (comment_id,student_id) VALUES (?,?)');$q->execute([$commentId,$studentId]);}
            } elseif ($operation === 'comment-unlike') {
                $q=$pdo->prepare('DELETE FROM interest_group_comment_likes WHERE comment_id=? AND student_id=?'); $q->execute([$commentId,$studentId]);
            }
            $q=$pdo->prepare(interestGroupCommentSelect($studentId).' WHERE c.comment_id=?');$q->execute([$commentId]);
            $result['comment']=formatInterestGroupComment($q->fetch(PDO::FETCH_ASSOC),$studentId);
        } elseif ($operation === 'comments') {
            $statement = $pdo->prepare(interestGroupCommentSelect($studentId) . ' WHERE c.post_id = ? ORDER BY c.created_at ASC, c.comment_id ASC');
            $statement->execute([$postId]);
            $result['comments'] = array_map(fn($row) => formatInterestGroupComment($row, $studentId), $statement->fetchAll(PDO::FETCH_ASSOC));
        } elseif ($operation === 'like') {
            $statement = $pdo->prepare('SELECT 1 FROM interest_group_post_likes WHERE post_id = ? AND student_id = ?');
            $statement->execute([$postId, $studentId]);
            if ($statement->fetchColumn() === false) {
                $statement = $pdo->prepare('INSERT INTO interest_group_post_likes (post_id, student_id) VALUES (?, ?)');
                $statement->execute([$postId, $studentId]);
            }
        } elseif ($operation === 'unlike') {
            $statement = $pdo->prepare('DELETE FROM interest_group_post_likes WHERE post_id = ? AND student_id = ?');
            $statement->execute([$postId, $studentId]);
        }
        $statement = $pdo->prepare('SELECT
            (SELECT COUNT(*) FROM interest_group_post_comments WHERE post_id = ?) AS comment_count,
            (SELECT COUNT(*) FROM interest_group_post_likes WHERE post_id = ?) AS like_count,
            EXISTS (SELECT 1 FROM interest_group_post_likes WHERE post_id = ? AND student_id = ?) AS liked_by_me');
        $statement->execute([$postId, $postId, $postId, $studentId]);
        $counts = $statement->fetch(PDO::FETCH_ASSOC);
        $result += [
            'comment_count' => (int)$counts['comment_count'],
            'like_count' => (int)$counts['like_count'],
            'liked_by_me' => (bool)$counts['liked_by_me'],
            'can_comment' => $member,
            'can_like' => $member,
        ];
        $pdo->commit();
        return $result;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function serveInterestGroupPostInteractions(string $kind): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $allowed = $kind === 'actions' ? ['POST'] : ($kind === 'comments' ? ['GET', 'POST'] : ['GET', 'PUT', 'DELETE']);
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
    }
    $status = studentCourseAccessStatus($_SESSION);
    if ($status !== null) courseResponse($status, ['success' => false, 'message' => $status === 401 ? 'Authentication required.' : 'Student access required.']);
    if ($method !== 'GET' && !interestGroupCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        courseResponse(403, ['success' => false, 'message' => 'Reload groups before making changes.']);
    }
    $_SESSION['interest_groups_csrf'] ??= bin2hex(random_bytes(32));
    $csrfToken = $_SESSION['interest_groups_csrf'];
    $userId = (int)$_SESSION['user_id'];
    session_write_close();
    try {
        $input = $method === 'GET' ? $_GET : interestGroupJsonInput();
        $groupId = parseInterestGroupId($input['group_id'] ?? null);
        $postId = parseInterestGroupPostId($input['post_id'] ?? null);
        if ($groupId === null || $postId === null) courseResponse(400, ['success' => false, 'message' => 'Valid group and post IDs are required.']);
        $operation = $kind === 'comments' ? ($method === 'GET' ? 'comments' : 'comment')
            : ($method === 'GET' ? 'likes' : ($method === 'PUT' ? 'like' : 'unlike'));
        $commentId = null;
        if ($kind === 'actions') {
            if (!in_array($input['action'] ?? null, ['like','unlike','edit','delete','reply'], true)) throw new InvalidArgumentException('Invalid comment action.');
            $commentId = parseInterestGroupPostId($input['comment_id'] ?? null);
            if ($commentId === null) courseResponse(400, ['success'=>false,'message'=>'A valid comment ID is required.']);
            $operation = $input['action'] === 'reply' ? 'reply' : 'comment-'.$input['action'];
        }
        // Validate before connecting, consistent with existing post controllers.
        $body = in_array($operation,['comment','reply','comment-edit'],true) ? validateInterestGroupCommentBody($input['body'] ?? null) : null;
        $key = in_array($operation,['comment','reply'],true) ? validateInterestGroupCommentRequestKey($input['request_key'] ?? null) : null;
        $pdo = connectCourseDatabase();
        $studentId = studentIdForCourseUser($pdo, $userId);
        if ($studentId === null) courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
        $result = interestGroupPostInteraction($pdo, $studentId, $groupId, $postId, $operation, $body, $key, $commentId);
        if ($method === 'GET') $result['csrfToken'] = $csrfToken;
        courseResponse($operation === 'comment' && !$result['replayed'] ? 201 : 200, ['success' => true, ...$result]);
    } catch (InvalidArgumentException $error) {
        courseResponse(422, ['success' => false, 'message' => $error->getMessage()]);
    } catch (InterestGroupCommentConflictException $error) {
        courseResponse(409, ['success' => false, 'message' => $error->getMessage()]);
    } catch (InterestGroupMembershipRequiredException $error) {
        courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
    } catch (InterestGroupNotFoundException $error) {
        courseResponse(404, ['success' => false, 'message' => 'Group not found.']);
    } catch (InterestGroupPostNotFoundException $error) {
        courseResponse(404, ['success' => false, 'message' => 'Post not found in this group.']);
    } catch (Throwable $error) {
        error_log('Interest group interactions error: ' . $error->getMessage());
        courseResponse(500, ['success' => false, 'message' => 'Unable to process post interactions right now.']);
    }
}
