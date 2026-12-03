<?php
$fail=0;
foreach([['student-appointments.php','GET',[],401],['student-appointments.php','POST',['user_id'=>1,'role'=>'student'],403],['student-appointments.php','DELETE',[],405],['student-appointments.php','GET',['user_id'=>1,'role'=>'advisor'],403],['advisor-availability.php','GET',['user_id'=>1,'role'=>'student'],403],['advisor-availability.php','POST',['user_id'=>1,'role'=>'advisor'],403]] as [$path,$method,$session,$status]){
 $file=realpath(__DIR__.'/../backend/controllers/appointments/'.$path);
 $code='session_start();$_SESSION='.var_export($session,true).';$_SERVER["REQUEST_METHOD"]='.var_export($method,true).';$_SERVER["SCRIPT_FILENAME"]='.var_export($file,true).';register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();});require '.var_export($file,true).';';
 $lines=[];exec(escapeshellarg(PHP_BINARY).' -d '.escapeshellarg('session.save_path='.sys_get_temp_dir()).' -r '.escapeshellarg($code),$lines,$exit);
 $parts=explode("\nSTATUS:",implode("\n",$lines));$body=json_decode($parts[0],true);$ok=$exit===0&&(int)($parts[1]??0)===$status&&($body['success']??null)===false;
 echo ($ok?'[PASS] ':'[FAIL] ')."$path $method returns $status\n";$fail+=!$ok;
}exit($fail?1:0);
