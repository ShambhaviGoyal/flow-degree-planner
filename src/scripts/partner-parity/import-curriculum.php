<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../../backend/features/school-runtime/curriculum.php';
require_once __DIR__.'/../../backend/features/school-runtime/database.php';
$options=getopt('',['school:','bundle:','advisor-id:','apply']);
try {
    $school=$options['school']??'';$advisorId=filter_var($options['advisor-id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($advisorId===false)throw new InvalidArgumentException('Supply --advisor-id with a provisioned school advisor ID.');
    $path=$options['bundle']??'';
    if(!is_string($path)||!is_file($path)||filesize($path)>2097152)throw new InvalidArgumentException('Supply a curriculum JSON file no larger than 2 MB.');
    $bundle=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    if(!is_array($bundle)||($bundle['school']??'')!==$school)throw new InvalidArgumentException('The bundle must match the selected school.');
    $root=__DIR__.'/../../backend/config/';$central=require $root.'database_information.php';
    $c=$central;
    $pdo=new SchoolScopedPDO("mysql:host={$c['host']};dbname={$c['database']};charset=utf8mb4",$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false],$school);
    schoolRuntimeVerifyDatabase($pdo,$school);
    $apply=array_key_exists('apply',$options);
    $result=importSchoolCurriculumBundle($pdo,$school,$bundle,$advisorId,$apply);
    $result['saved']=$apply;
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
