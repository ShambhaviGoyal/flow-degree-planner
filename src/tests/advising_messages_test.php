<?php
require_once __DIR__ . '/../backend/features/advising-messages/messages.php';
require_once __DIR__ . '/fixtures/advising_messages.php';
$n = 0;
function messageCheck(bool $ok, string $name): void { global $n; if (!$ok) throw new RuntimeException($name); $n++; echo "PASS $name\n"; }
function messageReject(callable $fn, int $status, string $name): void {
    try { $fn(); } catch (AdvisingMessageError $e) { messageCheck($e->status === $status, $name); return; }
    throw new RuntimeException('Not rejected: ' . $name);
}
$p = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); advisingMessagesFixture($p);
$s = advisingActor($p, ['user_id'=>1,'role'=>'student']); $a = advisingActor($p,['user_id'=>10,'role'=>'advisor']);
$b = advisingActor($p,['user_id'=>2,'role'=>'student']); $foreign = advisingActor($p,['user_id'=>11,'role'=>'advisor']);
messageCheck(count(advisingThreads($p,$a))===2,'advisor sees only assigned students');
messageCheck(advisingThreads($p,$a)[1]['participant']['name']==='Bee','preferred student name');
messageCheck(advisingThreads($p,$s)[0]['participant']['name']==='Emily Advisor','student sees assigned advisor');
messageCheck(advisingThreads($p,['id'=>3,'role'=>'student'])===[],'unassigned student empty list');
messageCheck(advisingThreads($p,$foreign)===[],'unassigned advisor empty list');
messageCheck(advisingReadMessages($p,$s,'s101-a10')===[],'stable empty conversation before first send');
messageReject(fn()=>advisingActor($p,[]),401,'missing session denied');
messageReject(fn()=>advisingActor($p,['user_id'=>20,'role'=>'admin']),403,'admin denied');
messageReject(fn()=>advisingActor($p,['user_id'=>1,'role'=>'advisor']),403,'forged role denied');
foreach([''," \n\t ","\u{00A0}\u{FEFF}",str_repeat('🙂',2001),['body'],'bad'."\xff"] as $body)messageReject(fn()=>advisingMessageBody($body),422,'invalid body rejected');
messageCheck(advisingMessageBody("\u{0085}")==="\u{0085}",'Unicode trimming matches JavaScript exactly');
foreach(['',str_repeat('x',129),'bad key',[],null] as $key)messageReject(fn()=>advisingRequestKey($key),422,'invalid request key rejected');
messageCheck(mb_strlen(advisingMessageBody(str_repeat('🙂',2000)))===2000,'2000 Unicode code points accepted');
messageCheck(advisingMessageBody(" \n<script>x</script>\nSecond line\t ")==="<script>x</script>\nSecond line",'literal HTML and internal newline preserved');
foreach(['1','s0-a10','s101-a10 OR 1=1',[],null] as $thread)messageReject(fn()=>advisingThreadPair($thread),422,'invalid thread rejected');
messageReject(fn()=>advisingReadMessages($p,$b,'s101-a10'),404,'other student cannot read');
messageReject(fn()=>advisingReadMessages($p,$foreign,'s101-a10'),404,'other advisor cannot read');
$input=['thread_id'=>'s101-a10','body'=>'  Can we review?  ','request_key'=>'send-1','sender_user_id'=>11,'mine'=>false];
$x=advisingWriteMessage($p,$s,'send',$input);$id=(int)$x['message']['id'];
messageCheck($x['status']===201&&$x['message']['body']==='Can we review?'&&$x['message']['mine'],'send canonical author and trimmed text');
messageCheck(count($x['message']['versions'])===1,'original version saved');
messageCheck(str_ends_with($x['message']['created_at'],'Z'),'UTC timestamp');
messageCheck(advisingWriteMessage($p,$s,'send',$input)['status']===200,'send replay returns existing message');
messageCheck((int)$p->query('SELECT COUNT(*) FROM advising_messages')->fetchColumn()===1,'send replay no duplicate');
messageReject(fn()=>advisingWriteMessage($p,$s,'send',array_replace($input,['body'=>'different'])),409,'same key different text rejected');
$reply=advisingWriteMessage($p,$a,'send',['thread_id'=>'s101-a10','body'=>'Yes.','request_key'=>'send-1']);
messageCheck($reply['message']['mine']&&count(advisingReadMessages($p,$s,'s101-a10'))===2,'advisor reply sender-local key accepted');
messageCheck(!advisingReadMessages($p,$a,'s101-a10')[0]['mine'],'mine derived for recipient');
messageReject(fn()=>advisingWriteMessage($p,$a,'send',['thread_id'=>'s102-a10','body'=>'Yes.','request_key'=>'send-1']),409,'same sender key cannot move to another assigned thread');
$edit=['thread_id'=>'s101-a10','message_id'=>$id,'body'=>'Updated question','request_key'=>'edit-1'];
messageReject(fn()=>advisingWriteMessage($p,$a,'edit',$edit),403,'recipient cannot edit');
messageReject(fn()=>advisingWriteMessage($p,$b,'edit',$edit),404,'other thread cannot edit');
$edited=advisingWriteMessage($p,$s,'edit',$edit)['message'];
messageCheck($edited['created_at']===$x['message']['created_at']&&$edited['edited_at']!==null,'edit keeps original chronological position');
messageCheck(array_column($edited['versions'],'body')===['Can we review?','Updated question'],'complete version history');
messageCheck(count(advisingWriteMessage($p,$s,'edit',$edit)['message']['versions'])===2,'edit replay does not append version');
messageReject(fn()=>advisingWriteMessage($p,$s,'edit',array_replace($edit,['body'=>'changed replay'])),409,'edit replay body conflict');
messageReject(fn()=>advisingWriteMessage($p,$s,'edit',array_replace($edit,['request_key'=>'send-1'])),409,'keys shared across send and edit operations');
messageCheck(count(advisingReadMessages($p,$a,'s101-a10')[0]['versions'])===2,'recipient reads full edit history');
$p->exec("CREATE TRIGGER fail_version BEFORE INSERT ON advising_message_versions WHEN NEW.body='rollback' BEGIN SELECT RAISE(ABORT,'test failure'); END");
try { advisingWriteMessage($p,$s,'edit',array_replace($edit,['body'=>'rollback','request_key'=>'rollback-edit'])); throw new RuntimeException('Expected forced failure'); }
catch(PDOException $e){}
messageCheck(advisingReadMessages($p,$s,'s101-a10')[0]['body']==='Updated question','failed edit rolls back body');
messageCheck((int)$p->query("SELECT COUNT(*) FROM advising_message_requests WHERE request_key='rollback-edit'")->fetchColumn()===0,'failed edit rolls back request key');
try { advisingWriteMessage($p,$s,'send',array_replace($input,['body'=>'rollback','request_key'=>'rollback-send'])); throw new RuntimeException('Expected forced failure'); }
catch(PDOException $e){}
messageCheck((int)$p->query('SELECT COUNT(*) FROM advising_messages')->fetchColumn()===2,'failed send rolls back message');
$p->exec('UPDATE student_advisor_relationships SET advisor_user_id=11 WHERE student_id=101');
messageReject(fn()=>advisingReadMessages($p,$a,'s101-a10'),404,'revoked advisor cannot read history');
messageReject(fn()=>advisingWriteMessage($p,$s,'send',$input),404,'replay after revocation denied');
messageReject(fn()=>advisingReadMessages($p,$foreign,'s101-a10'),404,'new advisor cannot inherit former conversation');
messageCheck(advisingReadMessages($p,$s,'s101-a11')===[],'new assignment has separate empty conversation');
echo "$n advising message checks passed\n";
