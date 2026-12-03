<?php
// Real controller guards execute without a database; token reads never import data.
$controller=realpath(__DIR__.'/../backend/controllers/degree-programs/imported-editor.php');
$failures=0;$token=str_repeat('a',64);
$advisor=['user_id'=>2,'role'=>'advisor','imported_editor_csrf'=>$token];
$cases=[
 ['GET',[],[],null,401,'Please log in to edit imported programs.'],
 ['GET',['user_id'=>1,'role'=>'student'],[],null,403,'Only advisors and admins can edit imported programs.'],
 ['POST',$advisor,[],null,403,'Reload the imported catalog before saving.'],
 ['POST',$advisor,[],'wrong',403,'Reload the imported catalog before saving.'],
 ['DELETE',$advisor,[],null,405,'Method not allowed.'],
 ['POST',$advisor,['action'=>'invalid'],$token,422,'Select a valid import action.'],
 ['POST',$advisor,['action'=>'program','key'=>['bad']],$token,422,'Select a valid imported degree program.'],
 ['POST',$advisor,['action'=>'program','key'=>"bad key' OR 1=1"],$token,422,'Select a valid imported degree program.'],
 ['GET',$advisor,[],null,200,null],
];
foreach($cases as [$method,$session,$post,$header,$status,$message]){
 $code='session_start();$_SESSION='.var_export($session,true).';$_POST='.var_export($post,true).';$_SERVER["REQUEST_METHOD"]='.var_export($method,true).';'.($header!==null?'$_SERVER["HTTP_X_CSRF_TOKEN"]='.var_export($header,true).';':'').'register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();});require '.var_export($controller,true).';';
 $lines=[];exec(escapeshellarg(PHP_BINARY).' -d '.escapeshellarg('session.save_path='.sys_get_temp_dir()).' -r '.escapeshellarg($code),$lines,$exit);
 $parts=explode("\nSTATUS:",implode("\n",$lines));$body=json_decode($parts[0],true);
 $ok=$exit===0 && (int)($parts[1]??0)===$status && ($message===null ? ($body['success']??false)===true && ($body['csrfToken']??null)===$token : ($body['success']??null)===false && ($body['message']??null)===$message);
 echo ($ok?'[PASS] ':'[FAIL] ')."imported editor $method guard returns $status\n";$failures+=!$ok;
}
exit($failures?1:0);
