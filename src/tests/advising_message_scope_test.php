<?php
require_once __DIR__.'/../scripts/apply-advising-message-scope.php';
$n=0;$check=function(bool $ok,string $name)use(&$n){if(!$ok)throw new RuntimeException($name);$n++;echo "PASS $name\n";};
$old="<?php\n// Teammate header\nconst FLOW_SCHOOL_TABLES = [\n 'users','students','new_teammate_table',\n];\n// Teammate implementation\nclass SchoolScopedPDO extends PDO {}\n";
$new=advisingScopePatch($old);
$check(substr_count($new,"'advising_messages'")===1,'message table added once');
$check(str_contains($new,"'advising_message_versions'")&&str_contains($new,"'advising_message_requests'"),'history and request tables added');
$check(advisingScopePatch($new)===$new,'repeat patch changes nothing');
$check(str_replace("\n 'advising_messages','advising_message_versions','advising_message_requests',",'',$new)===$old,'all unrelated teammate bytes preserved');
$partial=str_replace("'users'","'advising_messages','users'",$old);$patched=advisingScopePatch($partial);
$check(substr_count($patched,"'advising_messages'")===1,'partial deployment preserves existing names');
try{advisingScopePatch('<?php // different helper');throw new RuntimeException('Expected rejection');}catch(RuntimeException $e){$check(str_contains($e->getMessage(),'not recognized'),'unknown helper preserved');}
// A deployed script lives at <team>/scripts, so its default target is one level up.
$root=sys_get_temp_dir().'/flow-msg-scope-'.bin2hex(random_bytes(6));
mkdir($root.'/scripts',0770,true);mkdir($root.'/backend/features/school-runtime',0770,true);
copy(__DIR__.'/../scripts/apply-advising-message-scope.php',$root.'/scripts/apply-advising-message-scope.php');
file_put_contents($root.'/backend/features/school-runtime/database.php',$old);
$lines=[];exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/scripts/apply-advising-message-scope.php'),$lines,$status);
$result=json_decode(implode("\n",$lines),true);
$check($status===0&&($result['checkOnly']??false)&&count($result['files']??[])===1,'default deployed target resolves to existing team directory');
$check(file_get_contents($root.'/backend/features/school-runtime/database.php')===$old,'default check preserves runtime file');
unlink($root.'/scripts/apply-advising-message-scope.php');unlink($root.'/backend/features/school-runtime/database.php');
foreach(['/scripts','/backend/features/school-runtime','/backend/features','/backend',''] as $suffix)rmdir($root.$suffix);
echo "$n messaging scope-patch checks passed\n";
