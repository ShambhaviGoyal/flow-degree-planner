<?php
// These guards run before any database connection and need no private configuration.
$cases = [
    ['threads.php','GET',[],401],
    ['messages.php','GET',[],401],
    ['threads.php','POST',[],405],
    ['messages.php','DELETE',[],405],
    ['threads.php','GET',['user_id'=>20,'role'=>'admin'],403],
    ['messages.php','GET',['user_id'=>20,'role'=>'admin'],403],
    ['messages.php','POST',['user_id'=>1,'role'=>'student'],403],
    ['messages.php','PUT',['user_id'=>10,'role'=>'advisor'],403],
];
foreach ($cases as [$endpoint,$method,$session,$expected]) {
    $file=__DIR__.'/../backend/controllers/advising-messages/'.$endpoint;
    $code='$_SERVER["REQUEST_METHOD"]='.var_export($method,true).'; session_start(); $_SESSION='.var_export($session,true).';'
        .'register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();}); require '.var_export($file,true).';';
    $lines=[];exec(escapeshellarg(PHP_BINARY).' -d session.use_cookies=0 -r '.escapeshellarg($code),$lines,$status);
    $output=implode("\n",$lines);$parts=explode("\nSTATUS:",$output);$body=json_decode($parts[0],true);
    if($status!==0||(int)($parts[1]??0)!==$expected||($body['success']??true)!==false)throw new RuntimeException($endpoint.' '.$method.' failed: '.$output);
    echo "PASS $endpoint $method $expected\n";
}
echo count($cases)." messaging endpoint guard checks passed\n";
