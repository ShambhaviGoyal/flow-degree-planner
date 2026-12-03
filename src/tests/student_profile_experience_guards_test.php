<?php
$token=str_repeat('a',64);$checks=0;
$cases=[
 ['student-profile/experience.php','GET',[],null,401],
 ['student-profile/experience.php','GET',['user_id'=>1,'role'=>'advisor'],null,403],
 ['student-profile/experience.php','DELETE',['user_id'=>1,'role'=>'student'],null,405],
 ['student-profile/experience.php','POST',['user_id'=>1,'role'=>'student','profile_csrf'=>$token],'bad',403],
 ['student-profile/resume.php','GET',[],null,401],
 ['student-profile/resume.php','GET',['user_id'=>1,'role'=>'admin'],null,403],
 ['student-profile/resume.php','DELETE',['user_id'=>1,'role'=>'student'],null,405],
];
foreach($cases as [$path,$method,$session,$header,$status]){
 $file=realpath(__DIR__.'/../backend/controllers/'.$path);
 $code='session_start();$_SESSION='.var_export($session,true).';$_SERVER["REQUEST_METHOD"]='.var_export($method,true).';'.($header===null?'':'$_SERVER["HTTP_X_CSRF_TOKEN"]='.var_export($header,true).';').'register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();});require '.var_export($file,true).';';
 $lines=[];exec(escapeshellarg(PHP_BINARY).' -d '.escapeshellarg('session.save_path='.sys_get_temp_dir()).' -r '.escapeshellarg($code),$lines,$exit);
 $parts=explode("\nSTATUS:",implode("\n",$lines));
 if($exit!==0||(int)($parts[1]??0)!==$status||!isset(json_decode($parts[0],true)['error']))throw new RuntimeException('Guard failed: '.$path.' '.$method.' '.implode("\n",$lines));
 echo "PASS $path $method $status\n";$checks++;
}
echo "$checks profile endpoint guard checks passed\n";
