<?php
require_once __DIR__.'/records.php';
/** Called inside the shared transaction after locking and checking the owning advisor. */
function writeAdvisorMeetingSummary(PDO $pdo,array $key,int $revision,string $body,string $actions,string $now,string $action): void {
            $q=$pdo->prepare('SELECT revision FROM meeting_summaries WHERE meeting_source=? AND meeting_id=?');$q->execute($key);$current=$q->fetchColumn();
            if ((int)($current===false?0:$current)!==$revision) throw new MeetingRecordConflict('This summary changed in another tab. Reload before saving.');
            if ($current===false) $pdo->prepare('INSERT INTO meeting_summaries(draft_body,draft_actions,revision,updated_at,meeting_source,meeting_id) VALUES(?,?,1,?,?,?)')->execute([$body,$actions,$now,...$key]);
            else $pdo->prepare('UPDATE meeting_summaries SET draft_body=?,draft_actions=?,revision=revision+1,updated_at=? WHERE meeting_source=? AND meeting_id=?')->execute([$body,$actions,$now,...$key]);
            if ($action==='publish') $pdo->prepare('UPDATE meeting_summaries SET published_body=?,published_actions=?,published_at=? WHERE meeting_source=? AND meeting_id=?')->execute([$body,$actions,$now,...$key]);
}
