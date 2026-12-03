<?php
/** Opt-in, empty disposable database only. Never uses private project configuration. */
require_once __DIR__ . '/../backend/features/interest-groups/interest_groups.php';
$dsn = getenv('FLOW_TEST_MYSQL_DSN') ?: '';
if (!$dsn || getenv('FLOW_TEST_ALLOW_DISPOSABLE') !== '1') {
    echo "[SKIP] MySQL interaction tests require FLOW_TEST_ALLOW_DISPOSABLE=1 and FLOW_TEST_MYSQL_DSN naming flow187_test_*.\n";
    exit(0);
}
if (!preg_match('/(?:^|;)dbname=flow187_test_[A-Za-z0-9_]+(?:;|$)/', $dsn)) {
    fwrite(STDERR, "Refusing a database without the disposable flow187_test_ prefix.\n"); exit(1);
}
function interactionMysql(): PDO {
    return new PDO(getenv('FLOW_TEST_MYSQL_DSN'), getenv('FLOW_TEST_MYSQL_USER') ?: 'root',
        getenv('FLOW_TEST_MYSQL_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
}
if (($argv[1] ?? '') === 'worker') {
    $input = json_decode($argv[2], true);
    $pdo = interactionMysql();
    $start = microtime(true);
    try {
        if ($input['op'] === 'leave') { leaveInterestGroup($pdo, 102, 42); $result = 'left'; }
        elseif ($input['op'] === 'delete') { mutateInterestGroupPost($pdo, 101, 42, 7, null); $result = 'deleted'; }
        else $result = interestGroupPostInteraction($pdo, 102, 42, 7, $input['op'], $input['body'] ?? 'Concurrent', $input['key'] ?? 'concurrent-key');
        echo json_encode(['result' => $result, 'elapsed' => microtime(true) - $start]);
    } catch (Throwable $e) { echo json_encode(['error' => get_class($e), 'elapsed' => microtime(true) - $start]); }
    exit;
}
$pdo = interactionMysql();
if ($pdo->query('SHOW TABLES')->fetchColumn() !== false) {
    fwrite(STDERR, "Refusing nonempty disposable database.\n"); exit(1);
}
$pdo->exec('CREATE TABLE students (student_id INT PRIMARY KEY, user_id INT UNIQUE, first_name VARCHAR(100), last_name VARCHAR(100), preferred_name VARCHAR(100), email VARCHAR(100)) ENGINE=InnoDB;
CREATE TABLE student_interests (student_id INT, interest_name VARCHAR(100)) ENGINE=InnoDB;');
foreach (['012_create_interest_groups.sql', '016_create_interest_group_posts.sql', '018_add_interest_group_admin_roles.sql', '030_create_interest_group_post_interactions.sql','047_comment_interactions.sql', '043_interest_group_version.sql'] as $file) {
    $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/' . $file));
}
$pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/045_interest_group_visibility.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/046_interest_group_membership_requests.sql'));
$pdo->exec("INSERT INTO students VALUES (101,1,'Alice','Author',NULL,'alice@test.invalid'),(102,2,'Bob','Member',NULL,'bob@test.invalid'),(103,3,'Casey','Admin',NULL,'casey@test.invalid'),(104,4,'Dana','Nonmember',NULL,'dana@test.invalid');
INSERT INTO interest_groups (group_id,group_name,interest_name) VALUES (42,'Disposable interactions','Testing'),(43,'Other group','Testing');
INSERT INTO interest_group_memberships (group_id,student_id,role) VALUES (42,101,'member'),(42,102,'member'),(42,103,'admin'),(43,101,'member');
INSERT INTO interest_group_posts (post_id,group_id,author_student_id,body) VALUES (7,42,101,'Original'),(8,42,102,'Unrelated');");
$failed = 0;
function mysqlCheck(bool $ok, string $message): void {
    global $failed;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$ok) $failed++;
}
function startInteractionWorker(array $input): array {
    $process = proc_open([PHP_BINARY, __FILE__, 'worker', json_encode($input)], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    fclose($pipes[0]);
    return [$process, $pipes];
}
function finishInteractionWorker(array $worker): array {
    [$process, $pipes] = $worker;
    $out = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 0 || !is_array($data = json_decode($out, true))) throw new RuntimeException('Worker failed: ' . $error . $out);
    return $data;
}
function resetMysqlInteractions(PDO $pdo): void {
    foreach (['slow_comment', 'slow_like', 'slow_leave', 'slow_delete'] as $trigger) $pdo->exec('DROP TRIGGER IF EXISTS ' . $trigger);
    $pdo->exec("DELETE FROM interest_group_post_comments; DELETE FROM interest_group_post_likes;
        INSERT IGNORE INTO interest_group_memberships (group_id,student_id,role) VALUES (42,102,'member');
        INSERT INTO interest_group_posts (post_id,group_id,author_student_id,body) VALUES (7,42,101,'Original') ON DUPLICATE KEY UPDATE body='Original';");
}
foreach (['comment', 'like', 'unlike'] as $op) {
    resetMysqlInteractions($pdo);
    if ($op === 'unlike') interestGroupPostInteraction($pdo, 102, 42, 7, 'like');
    $one = startInteractionWorker(['op' => $op]); $two = startInteractionWorker(['op' => $op]);
    $a = finishInteractionWorker($one); $b = finishInteractionWorker($two);
    mysqlCheck(!isset($a['error'], $b['error']) && isset($a['result'], $b['result']), "concurrent $op requests succeed");
    if ($op === 'comment') {
        mysqlCheck($a['result']['comment']['comment_id'] === $b['result']['comment']['comment_id']
            && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_comments')->fetchColumn() === 1, 'concurrent key retries return one persisted comment');
    } else mysqlCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_likes')->fetchColumn() === ($op === 'like' ? 1 : 0), "concurrent $op has requested final state without duplicates");
}
resetMysqlInteractions($pdo);
$one = startInteractionWorker(['op' => 'comment', 'body' => 'One']); $two = startInteractionWorker(['op' => 'comment', 'body' => 'Two']);
$a = finishInteractionWorker($one); $b = finishInteractionWorker($two);
mysqlCheck((isset($a['result']) && ($b['error'] ?? '') === InterestGroupCommentConflictException::class)
    || (isset($b['result']) && ($a['error'] ?? '') === InterestGroupCommentConflictException::class), 'concurrent different-body key reuse has one winner and one conflict');

foreach (['comment', 'like', 'unlike'] as $interaction) foreach (['leave', 'delete'] as $change) foreach ([true, false] as $interactionFirst) {
    resetMysqlInteractions($pdo);
    if ($interaction === 'unlike') interestGroupPostInteraction($pdo, 102, 42, 7, 'like');
    $first = $interactionFirst ? $interaction : $change;
    $second = $interactionFirst ? $change : $interaction;
    $triggers = [
        'comment' => 'CREATE TRIGGER slow_comment BEFORE INSERT ON interest_group_post_comments FOR EACH ROW DO SLEEP(2)',
        'like' => 'CREATE TRIGGER slow_like BEFORE INSERT ON interest_group_post_likes FOR EACH ROW DO SLEEP(2)',
        'unlike' => 'CREATE TRIGGER slow_like BEFORE DELETE ON interest_group_post_likes FOR EACH ROW DO SLEEP(2)',
        'leave' => 'CREATE TRIGGER slow_leave BEFORE DELETE ON interest_group_memberships FOR EACH ROW DO SLEEP(2)',
        'delete' => 'CREATE TRIGGER slow_delete BEFORE DELETE ON interest_group_posts FOR EACH ROW DO SLEEP(2)',
    ];
    $pdo->exec($triggers[$first]);
    $one = startInteractionWorker(['op' => $first]);
    $sleeping = false;
    for ($i=0; $i<100; $i++) {
        if ((int)$pdo->query("SELECT COUNT(*) FROM information_schema.processlist WHERE STATE='User sleep'")->fetchColumn() > 0) { $sleeping=true; break; }
        usleep(20000);
    }
    $two = startInteractionWorker(['op' => $second]);
    $a = finishInteractionWorker($one); $b = finishInteractionWorker($two);
    $expected = $change === 'leave' ? InterestGroupMembershipRequiredException::class : InterestGroupPostNotFoundException::class;
    mysqlCheck($sleeping && ($b['elapsed'] ?? 0) > 0.5 && isset($a['result'])
        && ($interactionFirst ? isset($b['result']) : (($b['error'] ?? '') === $expected)), "$first before $second serializes and rechecks authorization/existence");
    if ($change === 'delete') {
        mysqlCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_comments WHERE post_id=7')->fetchColumn() === 0
            && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_likes WHERE post_id=7')->fetchColumn() === 0, 'racing post deletion leaves no child interactions');
    }
}
resetMysqlInteractions($pdo);
// Keep only this disposable fixture for optional HTTP verification; caller destroys its container.
exit($failed ? 1 : 0);
