<?php
require_once __DIR__ . '/interest_group_meetups.php';

/** Group lock serializes RSVP with publication, cancellation and membership removal. */
function interestGroupMeetupAttendance(PDO $pdo, int $actor, int $groupId, int $meetupId, ?bool $attend = null): array
{
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        requireInterestGroupMeetupRole($pdo, $actor, $groupId);
        $q=$pdo->prepare('SELECT 1 FROM interest_group_meetups WHERE meetup_id=? AND group_id=?');
        $q->execute([$meetupId,$groupId]);
        if (!$q->fetchColumn()) throw new InterestGroupMeetupNotFoundException();
        if ($attend !== null) {
            $q=$pdo->prepare('SELECT 1 FROM interest_group_meetup_rsvps WHERE meetup_id=? AND student_id=?');
            $q->execute([$meetupId,$actor]);
            if ($attend && !$q->fetchColumn()) {
                $q=$pdo->prepare('INSERT INTO interest_group_meetup_rsvps (meetup_id,group_id,student_id) VALUES (?,?,?)');
                $q->execute([$meetupId,$groupId,$actor]);
            } elseif (!$attend) {
                $q=$pdo->prepare('DELETE FROM interest_group_meetup_rsvps WHERE meetup_id=? AND group_id=? AND student_id=?');
                $q->execute([$meetupId,$groupId,$actor]);
            }
        }
        $q=$pdo->prepare('SELECT s.student_id,s.first_name,s.last_name FROM interest_group_meetup_rsvps r
            JOIN interest_group_memberships m ON m.group_id=r.group_id AND m.student_id=r.student_id
            JOIN students s ON s.student_id=r.student_id WHERE r.meetup_id=? AND r.group_id=?
            ORDER BY LOWER(s.first_name),LOWER(s.last_name),s.student_id');
        $q->execute([$meetupId,$groupId]);
        $people=array_map(fn($s)=>['student_id'=>(int)$s['student_id'],'full_name'=>trim($s['first_name'].' '.$s['last_name'])],$q->fetchAll(PDO::FETCH_ASSOC));
        $result=['group_id'=>$groupId,'meetup_id'=>$meetupId,'attending'=>in_array($actor,array_column($people,'student_id'),true),
            'count'=>count($people),'attendees'=>$people];
        $pdo->commit();return $result;
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
