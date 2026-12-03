<?php
// Set an explicit disposable database DSN. Never use the shared app's private configuration.
$dsn=getenv('FLOW_MESSAGING_TEST_DSN');
if(!$dsn){echo "SKIP messaging MySQL integration: set FLOW_MESSAGING_TEST_DSN for a new disposable flow_messaging_test_<hex> database.\n";exit;}
if(!preg_match('/dbname=(flow_messaging_test_[a-f0-9]{8})(?:;|$)/',$dsn,$match))throw new RuntimeException('Disposable messaging database required.');
require_once __DIR__.'/../backend/features/advising-messages/schema.php';
require_once __DIR__.'/../backend/features/advising-messages/messages.php';
require_once __DIR__.'/fixtures/advising_messages_mysql.php';
$p=new PDO($dsn,getenv('FLOW_MESSAGING_TEST_USER')?:'root',getenv('FLOW_MESSAGING_TEST_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if((int)$p->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('Refusing a nonempty fixture database.');
$n=0;$ok=function(bool $condition,string $name)use(&$n){if(!$condition)throw new RuntimeException($name);$n++;echo "PASS $name\n";};
$p->exec('CREATE TABLE flow_partner_schools(school_key VARCHAR(32) PRIMARY KEY,table_prefix VARCHAR(32),active INT) ENGINE=InnoDB');
foreach([''=>'','buffalo-state'=>'flow_bfs_','stony-brook'=>'flow_sbu_','binghamton'=>'flow_bing_'] as $school=>$prefix){
 advisingMessagesMysqlFixture($p,$prefix);
 if($school){$q=$p->prepare('INSERT INTO flow_partner_schools VALUES(?,?,1)');$q->execute([$school,$prefix]);}
}
$path=__DIR__.'/../database/migrations/057_advising_messages.sql';
$before=(int)$p->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn();
$dry=applyAdvisingMessageSchema($p,false,$path);$ok(count($dry['tables'])===12,'dry run lists UB and three school message tables');
$ok((int)$p->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()===$before,'dry run does not create tables');
$applied=applyAdvisingMessageSchema($p,true,$path);$ok(count($applied['tables'])===12,'all existing namespaces migrated');
$ok(applyAdvisingMessageSchema($p,true,$path)['tables']===[],'migration repeat changes nothing');
$ok($p->query('SELECT first_name FROM students WHERE student_id=101')->fetchColumn()==='Alex','existing account data preserved');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$connections=[''=>$p];foreach(['buffalo-state','stony-brook','binghamton'] as $school)$connections[$school]=new SchoolScopedPDO($dsn,getenv('FLOW_MESSAGING_TEST_USER')?:'root',getenv('FLOW_MESSAGING_TEST_PASSWORD')?:'',$options,$school);
foreach($connections as $school=>$connection){
 $s=advisingActor($connection,['user_id'=>1,'role'=>'student']);$a=advisingActor($connection,['user_id'=>10,'role'=>'advisor']);
 $x=advisingWriteMessage($connection,$s,'send',['thread_id'=>'s101-a10','body'=>($school?:'UB').' only','request_key'=>'same-key-every-school']);
 $ok($x['status']===201,'MySQL send '.($school?:'UB'));
 $edit=['thread_id'=>'s101-a10','message_id'=>$x['message']['id'],'body'=>($school?:'UB').' edited','request_key'=>'edit-key'];
 $x=advisingWriteMessage($connection,$s,'edit',$edit);$ok(count($x['message']['versions'])===2,'MySQL transactional history '.($school?:'UB'));
 $ok(count(advisingWriteMessage($connection,$s,'edit',$edit)['message']['versions'])===2,'MySQL replay '.($school?:'UB'));
 $ok(advisingReadMessages($connection,$a,'s101-a10')[0]['body']===($school?:'UB').' edited','MySQL recipient read '.($school?:'UB'));
}
$ok(count(advisingReadMessages($p,['id'=>1,'role'=>'student'],'s101-a10'))===1,'colliding school IDs and keys do not leak into UB');
$p->exec("CREATE TRIGGER messaging_fail_version BEFORE INSERT ON advising_message_versions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Forced test failure'");
try{advisingWriteMessage($p,['id'=>1,'role'=>'student'],'edit',['thread_id'=>'s101-a10','message_id'=>'1','body'=>'rollback','request_key'=>'rollback']);throw new RuntimeException('Expected DB failure');}catch(PDOException $e){}
$ok(advisingReadMessages($p,['id'=>1,'role'=>'student'],'s101-a10')[0]['body']==='UB edited','MySQL failed version insertion rolls back body');
$ok((int)$p->query("SELECT COUNT(*) FROM advising_message_requests WHERE request_key='rollback'")->fetchColumn()===0,'MySQL failed edit does not reserve request key');
$p->exec('DROP TRIGGER messaging_fail_version');
echo "$n messaging MySQL checks passed\n";
