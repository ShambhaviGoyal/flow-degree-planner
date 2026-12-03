<?php
$controller=realpath(__DIR__.'/../backend/controllers/degree-programs/import-csv.php');$token=str_repeat('a',64);$advisor=['user_id'=>1,'role'=>'advisor','program_csv_csrf'=>$token];$failures=0;
foreach ([['GET',[],null,401],['GET',['user_id'=>1,'role'=>'student'],null,403],['DELETE',$advisor,null,405],['POST',$advisor,null,403],['POST',$advisor,'wrong',403],['POST',$advisor,$token,422],['GET',$advisor,null,200],['GET',['user_id'=>1,'role'=>'admin','program_csv_csrf'=>$token],null,200]] as [$method,$session,$header,$status]) {
 $code='session_start();$_SESSION='.var_export($session,true).';$_SERVER["REQUEST_METHOD"]='.var_export($method,true).';'.($header===null?'':'$_SERVER["HTTP_X_CSRF_TOKEN"]='.var_export($header,true).';').'register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();});require '.var_export($controller,true).';';
 exec(escapeshellarg(PHP_BINARY).' -d '.escapeshellarg('session.save_path='.sys_get_temp_dir()).' -r '.escapeshellarg($code),$lines,$exit);
 $parts=explode("\nSTATUS:",implode("\n",$lines));$body=json_decode($parts[0],true);$lines=[];
 $ok=$exit===0 && (int)($parts[1]??0)===$status && ($body['success']??null)===($status===200);
 if ($status===200) $ok=$ok && $body['csrfToken']===$token && $body['maxBytes']===1048576 && count($body['columns'])===10;
 echo ($ok?'[PASS] ':'[FAIL] ')."CSV upload $method guard returns $status\n";$failures+=!$ok;
}
exit($failures?1:0);
