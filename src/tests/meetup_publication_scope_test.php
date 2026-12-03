<?php
require_once __DIR__.'/../backend/features/school-runtime/database.php';
$failed=0;
foreach(['buffalo-state','stony-brook','binghamton'] as $school) {
 $prefix=schoolRuntimeTablePrefix($school);
 foreach(["SELECT * FROM interest_group_meetup_announcements WHERE post_id=?",
  "SHOW TABLES LIKE 'interest_group_meetup_announcements'",
  "SELECT name FROM sqlite_master WHERE type='table' AND name='interest_group_meetup_announcements'"]as$sql) {
  $mapped=schoolRuntimeSql($sql,$school);
  $ok=str_contains($mapped,$prefix.'interest_group_meetup_announcements');
  echo ($ok?'[PASS] ':'[FAIL] ')."$school announcement queries and discovery remain scoped\n";$failed+=!$ok;
 }
}


foreach (['buffalo-state','stony-brook','binghamton'] as $school) {
    $prefix = schoolRuntimeTablePrefix($school);
    foreach (['SELECT content FROM interest_group_attachment_contents WHERE attachment_id=?',
        'INSERT INTO interest_group_attachment_contents (attachment_id,content) VALUES (?,?)',
        'DELETE FROM interest_group_attachment_contents WHERE attachment_id=?'] as $sql) {
        $mapped = schoolRuntimeSql($sql, $school);
        if (!str_contains($mapped, $prefix.'interest_group_attachment_contents')) throw new RuntimeException('Attachment content escaped school namespace');
    }
    echo "[PASS] $school binary attachment reads/writes/deletes stay scoped\n";
}

exit($failed?1:0);
