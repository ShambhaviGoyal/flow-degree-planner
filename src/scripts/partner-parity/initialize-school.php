<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../../backend/features/school-runtime/database.php';
$options=getopt('',['school:','schema:','apply']);
try {
    $school=$options['school']??'';
    $configRoot=__DIR__.'/../../backend/config/';
    $central=require $configRoot.'database_information.php';
    $prefix=schoolRuntimeTablePrefix($school);
    $config=$central;
    $schemaPath=$options['schema']??'';
    if(!is_string($schemaPath)||!is_file($schemaPath))throw new InvalidArgumentException('Provide --schema /full/path/school-schema.sql.');
    $schema=file_get_contents($schemaPath);
    if(!is_string($schema)||!str_starts_with($schema,'-- SCHOOL TABLES ONLY.')||preg_match('/^\s*(USE\s|DROP\s|CREATE\s+DATABASE)/im',$schema))throw new InvalidArgumentException('Use the generated empty-school schema.');
    $pdo=new PDO("mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",$config['username'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,?)=?');$q->execute([strlen($prefix),$prefix]);$count=(int)$q->fetchColumn();
    if($count!==0)throw new RuntimeException('This school already has tables. Refusing to overwrite them. Existing UB and other-school tables are untouched.');
    if(!array_key_exists('apply',$options)){echo json_encode(['school'=>$school,'empty'=>true,'action'=>'dry-run','schemaSha256'=>hash('sha256',$schema)],JSON_THROW_ON_ERROR).PHP_EOL;exit;}
    // MySQL DDL commits implicitly. Fail fast; never conceal an interrupted install.
    $pdo->exec(file_get_contents(__DIR__.'/../../database/partner-parity/schools.sql'));
    $scoped=schoolRuntimeSql($schema,$school);
    $scoped=preg_replace_callback('/CONSTRAINT\s+(`?)([a-zA-Z_][a-zA-Z0-9_]*)\1/i',static fn($m)=>'CONSTRAINT `'.$prefix.$m[2].'`',$scoped);
    $pdo->exec($scoped);
    // Write the school marker before activation: an interrupted install must not
    // advertise a usable workspace to the central login. Prefix is server-fixed.
    $pdo->prepare('INSERT INTO `'.$prefix.'school_runtime_settings` (setting_key,setting_value) VALUES (?,?)')->execute(['school_key',$school]);
    $pdo->prepare('UPDATE flow_partner_schools SET active=2 WHERE school_key=? AND table_prefix=?')->execute([$school,$prefix]);
    $pdo=new SchoolScopedPDO("mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",$config['username'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false],$school);
    schoolRuntimeVerifyDatabase($pdo,$school);
    echo json_encode(['school'=>$school,'initialized'=>true],JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
