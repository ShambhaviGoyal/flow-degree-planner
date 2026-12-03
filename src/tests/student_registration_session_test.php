<?php
$controller = realpath(__DIR__.'/../backend/controllers/student-registration/student-register.php');
$failed = 0;
foreach ([['GET','student',200],['POST','student',403],['GET','advisor',401]] as [$method,$role,$status]) {
    $code = 'session_start(); $_SESSION = ["user_id"=>1,"email"=>"alex@buffalo.edu","role"=>'.var_export($role,true).'];'
        .'$_SERVER["REQUEST_METHOD"]='.var_export($method,true).';'
        .'register_shutdown_function(function(){echo "\\nSTATUS:".http_response_code();}); require '.var_export($controller,true).';';
    $lines=[];
    exec(escapeshellarg(PHP_BINARY).' -d '.escapeshellarg('session.save_path='.sys_get_temp_dir()).' -r '.escapeshellarg($code),$lines,$exit);
    $parts=explode("\nSTATUS:",implode("\n",$lines));
    $body=json_decode($parts[0],true);
    $ok=$exit===0 && (int)($parts[1]??0)===$status && is_array($body);
    if ($status===200) $ok=$ok && strlen($body['csrfToken']??'')===64 && $body['email']==='alex@buffalo.edu';
    echo ($ok?'[PASS] ':'[FAIL] ')."$role $method registration session returns $status\n";
    $failed += !$ok;
}
$controller = realpath(__DIR__.'/../backend/controllers/student-registration/student-create-account.php');
$code = '$_SERVER["REQUEST_METHOD"]="GET"; register_shutdown_function(function(){echo "\\nSTATUS:".http_response_code();}); require '.var_export($controller,true).';';
$lines=[];
exec(escapeshellarg(PHP_BINARY).' -d '.escapeshellarg('session.save_path='.sys_get_temp_dir()).' -r '.escapeshellarg($code),$lines,$exit);
$parts=explode("\nSTATUS:",implode("\n",$lines));
$body=json_decode($parts[0],true);
$ok=$exit===0 && (int)($parts[1]??0)===200 && strlen($body['csrfToken']??'')===64;
echo ($ok?'[PASS] ':'[FAIL] ')."guest GET signup issues CSRF token\n";
$failed += !$ok;
exit($failed ? 1 : 0);
