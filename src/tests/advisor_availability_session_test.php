<?php
$failures=0;
foreach(['schedule.php'=>'advisor','student-requests.php'=>'student'] as $file=>$role){
    $controller=realpath(__DIR__.'/../backend/controllers/advisor-availability/'.$file);
    foreach([['GET',[],401],['GET',['user_id'=>1,'role'=>$role==='advisor'?'student':'advisor'],403],['POST',['user_id'=>1,'role'=>$role],403],['DELETE',['user_id'=>1,'role'=>$role],405]] as [$method,$session,$status]){
        $code='session_start(); $_SESSION='.var_export($session,true).'; $_SERVER["REQUEST_METHOD"]='.var_export($method,true).'; register_shutdown_function(function(){echo "\\nSTATUS:".http_response_code();});require '.var_export($controller,true).';';
        $lines=[];exec(escapeshellarg(PHP_BINARY).' -d '.escapeshellarg('session.save_path='.sys_get_temp_dir()).' -r '.escapeshellarg($code),$lines,$exit);
        $parts=explode("\nSTATUS:",implode("\n",$lines));$json=json_decode($parts[0],true);
        $ok=$exit===0 && (int)($parts[1]??0)===$status && ($json['success']??null)===false;
        echo ($ok?'[PASS] ':'[FAIL] ')."$file $method guard returns $status\n";$failures+=!$ok;
    }
}
exit($failures?1:0);
