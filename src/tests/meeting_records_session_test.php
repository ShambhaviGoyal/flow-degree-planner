<?php
// Execute the real controller in isolated PHP processes. No database or network needed.
$failures=0;
$controller=realpath(__DIR__.'/../backend/controllers/meeting-records/records.php');
$cases=[
 ['anonymous read','GET',[],['role'=>'student'],[],[],401],
 ['anonymous write','POST',[],['role'=>'student'],[],[],401],
 ['unsupported method','DELETE',[],[],[],[],405],
 ['admin rejected','GET',['user_id'=>5,'role'=>'admin'],['role'=>'advisor'],[],[],403],
 ['student cannot use advisor route','GET',['user_id'=>1,'role'=>'student'],['role'=>'advisor'],[],[],403],
 ['advisor cannot use student route','GET',['user_id'=>2,'role'=>'advisor'],['role'=>'student'],[],[],403],
 ['missing CSRF rejected','POST',['user_id'=>1,'role'=>'student','meeting_records_csrf'=>'correct'],['role'=>'student'],[],[],403],
 ['incorrect CSRF rejected','POST',['user_id'=>1,'role'=>'student','meeting_records_csrf'=>'correct'],['role'=>'student'],[],['HTTP_X_CSRF_TOKEN'=>'wrong'],403],
];
foreach($cases as [$name,$method,$session,$get,$post,$server,$expected]) {
    $code='ini_set("session.save_path",sys_get_temp_dir());session_id(bin2hex(random_bytes(12)));session_start();$_SESSION='.var_export($session,true).';$_GET='.var_export($get,true).';$_POST='.var_export($post,true).';$_SERVER=array_merge($_SERVER,'.var_export($server,true).');$_SERVER["REQUEST_METHOD"]='.var_export($method,true).';register_shutdown_function(function(){fwrite(STDERR,"HTTP:".http_response_code());});require '.var_export($controller,true).';';
    $process=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $output=stream_get_contents($pipes[1]);$diagnostic=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    $data=json_decode($output,true);$ok=$exit===0&&($data['success']??true)===false&&str_contains($diagnostic,'HTTP:'.$expected);
    echo ($ok?'[PASS] ':'[FAIL] ').$name."\n";if(!$ok){$failures++;echo $output.' '.$diagnostic."\n";}
}
exit($failures?1:0);
