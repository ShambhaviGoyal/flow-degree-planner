<?php
require_once __DIR__ . '/interest_groups.php';

/** The group lock coordinates review with role changes, requests, joins and deletion. */
function reviewInterestGroupRequests(PDO $pdo, int $actor, int $groupId, ?int $applicant = null, string $action = 'approve'): array
{
    if(!in_array($action,['approve','deny'],true))throw new InvalidArgumentException('Choose approve or deny.');
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        $q = $pdo->prepare('SELECT role FROM interest_group_memberships WHERE group_id = ? AND student_id = ?');
        $q->execute([$groupId, $actor]);
        if ($q->fetchColumn() !== 'admin') throw new InterestGroupAdminRequiredException('Group admin access required.');
        if ($applicant === null) {
            $q = $pdo->prepare('SELECT r.student_id, s.first_name, s.last_name, r.created_at
                FROM interest_group_membership_requests r JOIN students s ON s.student_id = r.student_id
                WHERE r.group_id = ? AND NOT EXISTS (SELECT 1 FROM interest_group_memberships m WHERE m.group_id=r.group_id AND m.student_id=r.student_id)
                ORDER BY r.created_at, r.student_id');
            $q->execute([$groupId]);
            $result = ['requests' => array_map(fn($r) => ['student_id'=>(int)$r['student_id'], 'full_name'=>trim($r['first_name'].' '.$r['last_name']), 'created_at'=>$r['created_at']], $q->fetchAll(PDO::FETCH_ASSOC))];
        } else {
            $q = $pdo->prepare('SELECT role FROM interest_group_memberships WHERE group_id=? AND student_id=?');
            $q->execute([$groupId,$applicant]); $role=$q->fetchColumn();
            $q = $pdo->prepare('SELECT 1 FROM interest_group_membership_requests WHERE group_id=? AND student_id=?');
            $q->execute([$groupId,$applicant]); $pending=$q->fetchColumn() !== false;
            if ($role === false && !$pending) throw new InterestGroupMembershipNotFoundException('Pending request not found in this group.');
            if ($action === 'deny') {
                if ($role !== false) throw new InterestGroupConflictException('This student is already a member. Refresh requests.');
                $q=$pdo->prepare('DELETE FROM interest_group_membership_requests WHERE group_id=? AND student_id=?');
                $q->execute([$groupId,$applicant]);
                $pdo->commit();return ['group_id'=>$groupId,'student_id'=>$applicant,'admission_state'=>'none','denied'=>true];
            }
            if ($role === false) {
                $q=$pdo->prepare("INSERT INTO interest_group_memberships (group_id,student_id,role) VALUES (?,?,'member')");
                $q->execute([$groupId,$applicant]); $role='member';
            }
            $q=$pdo->prepare('DELETE FROM interest_group_membership_requests WHERE group_id=? AND student_id=?');
            $q->execute([$groupId,$applicant]);
            $result=['student_id'=>$applicant,'admission_state'=>'member','role'=>$role,'replayed'=>!$pending];
        }
        if ($applicant === null) $result['actions']=['approve','deny'];
        $pdo->commit(); return ['group_id'=>$groupId,...$result];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
