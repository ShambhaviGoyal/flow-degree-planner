<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../../backend/features/school-runtime/database.php';
$options=getopt('',['school:','program-id:','apply']);
try{
    $school=$options['school']??'';$id=filter_var($options['program-id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id===false)throw new InvalidArgumentException('Specify a published program ID.');
    $root=__DIR__.'/../../backend/config/';$central=require $root.'database_information.php';$c=$central;
    $p=new SchoolScopedPDO("mysql:host={$c['host']};dbname={$c['database']};charset=utf8mb4",$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false],$school);schoolRuntimeVerifyDatabase($p,$school);
    $q=$p->prepare("SELECT program_name FROM degree_programs WHERE program_id=? AND status='published'");$q->execute([$id]);$name=$q->fetchColumn();
    if(!$name)throw new InvalidArgumentException('Select a published program from this school.');
    if(array_key_exists('apply',$options))$p->prepare("INSERT INTO school_runtime_settings(setting_key,setting_value) VALUES ('default_program_id',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([(string)$id]);
    echo json_encode(['school'=>$school,'program'=>$name,'saved'=>array_key_exists('apply',$options),'note'=>'Existing majors are not replaced. Students without a program receive this default on sign-in.'],JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
