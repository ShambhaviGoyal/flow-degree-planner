<?php
$controllers=[realpath(__DIR__.'/../backend/controllers/degree-programs/programs.php'),realpath(__DIR__.'/../backend/controllers/degree-program-editor/programs.php')];
$failures=0;
foreach ($controllers as $controller) foreach ([['GET',[],401],['POST',['user_id'=>1,'role'=>'student'],403],['POST',['user_id'=>1,'role'=>'advisor'],403],['DELETE',['user_id'=>1,'role'=>'advisor'],405]] as [$method,$session,$status]) {
    $code='session_start(); $_SESSION='.var_export($session,true).'; $_SERVER["REQUEST_METHOD"]='.var_export($method,true).'; register_shutdown_function(function(){echo "\\nSTATUS:".http_response_code();});require '.var_export($controller,true).';';
    $lines=[];exec(escapeshellarg(PHP_BINARY).' -d '.escapeshellarg('session.save_path='.sys_get_temp_dir()).' -r '.escapeshellarg($code),$lines,$exit);
    $parts=explode("\nSTATUS:",implode("\n",$lines));$json=json_decode($parts[0],true);
    $ok=$exit===0 && (int)($parts[1]??0)===$status && ($json['success']??null)===false;
    echo ($ok?'[PASS] ':'[FAIL] ')."degree program $method guard returns $status\n";$failures+=!$ok;
}
exit($failures?1:0);
