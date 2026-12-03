<?php
declare(strict_types=1);
/** One idempotent server-side setup. Existing UB tables and old partner records are never deleted. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=realpath(__DIR__.'/../..');
require_once $root.'/backend/features/school-runtime/database.php';
require_once $root.'/backend/features/school-runtime/curriculum_readiness.php';
require_once $root.'/backend/features/school-runtime/legacy.php';
require_once $root.'/backend/features/degree-programs/publishing.php';
$options=getopt('',['apply','backup-dir:']);$apply=array_key_exists('apply',$options);
try{
    if(version_compare(PHP_VERSION,'8.1','<'))throw new RuntimeException('PHP 8.1 or later is required.');
    foreach(['pdo_mysql','mbstring'] as $extension)if(!extension_loaded($extension))throw new RuntimeException('Missing PHP extension: '.$extension);
    $flag=$root.'/backend/config/partner_schools.php';
    if(is_file($flag)&&(require $flag)!==true)throw new RuntimeException('Partner access is disabled in the existing server configuration. Its setting was preserved; enable partner_schools.php before installation.');
    $c=require $root.'/backend/config/database_information.php';
    $dsn="mysql:host={$c['host']};dbname={$c['database']};charset=utf8mb4";
    $central=new PDO($dsn,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    if(version_compare($central->getAttribute(PDO::ATTR_SERVER_VERSION),'8.0','<'))throw new RuntimeException('MySQL 8.0 or later is required.');
    $lock=$central->query("SELECT GET_LOCK('flow_partner_runtime_install',0)")->fetchColumn();if((int)$lock!==1)throw new RuntimeException('Another school installation is running.');
    $backup=null;
    if($apply){
        $path=$options['backup-dir']??'';
        if(!is_string($path)||!str_starts_with($path,'/')||str_contains($path,'..'))throw new InvalidArgumentException('Use --backup-dir with an absolute private directory outside the website.');
        if(!is_dir($path)&&!mkdir($path,0700,true))throw new RuntimeException('Unable to create backup directory.');
        $backup=realpath($path);
        if(!$backup||$backup===$root||str_starts_with($backup,$root.'/')||str_starts_with($backup,'/data/web/')||is_link($path))throw new RuntimeException('Backups must be outside the public website.');
        chmod($backup,0700);
    }
    if($apply)foreach(glob($root.'/database/partner-parity/legacy-*.sql') as $migration)$central->exec(file_get_contents($migration));
    if($apply)$central->exec(file_get_contents($root.'/database/partner-parity/schools.sql'));
    $reports=[];
    foreach(FLOW_SCHOOL_DIRECTORY as $school=>$meta){
        $report=['school'=>$school,'mode'=>$apply?'apply':'check-only'];
        $bundlePath=$root.'/database/seed/partner-schools/'.$school.'-2026.json';
        if(!is_file($bundlePath))throw new RuntimeException('Missing curriculum bundle: '.$school);
        $bundle=json_decode(file_get_contents($bundlePath),true,64,JSON_THROW_ON_ERROR);
        if(($bundle['school']??'')!==$school)throw new RuntimeException('Wrong curriculum bundle school.');
        $prefix=schoolRuntimeTablePrefix($school);
        $q=$central->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,?)=?');$q->execute([strlen($prefix),$prefix]);$count=(int)$q->fetchColumn();
        if($apply&&$count===0)$central->prepare('UPDATE flow_partner_schools SET active=2 WHERE school_key=?')->execute([$school]);
        $records=schoolLegacyInventory($central,$school);
        $report['legacyRows']=array_map('count',$records);
        $report['existingSchoolTables']=$count;
        if(!$apply){$reports[]=$report;continue;}
        $file=$backup.'/'.$school.'-legacy-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
        if(file_put_contents($file,json_encode($records,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),LOCK_EX)===false)throw new RuntimeException('Legacy backup failed.');chmod($file,0600);
        $central->exec(file_get_contents($root.'/database/partner-parity/schools.sql'));
        if($count===0){
            $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/initialize-school.php').' --school='.escapeshellarg($school).' --schema='.escapeshellarg($root.'/school-schema.sql').' --apply';
            passthru($command,$status);if($status!==0)throw new RuntimeException('School schema setup failed: '.$school);
        }
        $pdo=new SchoolScopedPDO($dsn,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false],$school);
        schoolRuntimeVerifyDatabase($pdo,$school);
        $pdo->exec(file_get_contents($root.'/database/migrations/050_advisor_final_grades.sql'));
        $q=$pdo->prepare('SELECT program_id FROM degree_programs WHERE LOWER(program_name)=LOWER(?) AND degree_type=? AND catalog_year=?');$q->execute([$bundle['programName'],$bundle['degreeType'],$bundle['catalogYear']]);$id=$q->fetchColumn();
        if(!$id)$id=importSchoolCurriculumBundle($pdo,$school,$bundle,null)['programId'];
        // An existing advisor-authored program with the same identity must never be replaced.
        $report['curriculum']=schoolCurriculumReadiness($pdo,$school,(int)$id);
        if(!$report['curriculum']['ready'])throw new RuntimeException('Existing curriculum needs review: '.json_encode($report['curriculum'],JSON_THROW_ON_ERROR));
        if(getDegreeProgram($pdo,(int)$id)['status']==='draft')publishDraftProgram($pdo,(int)$id);
        $pdo->prepare("INSERT IGNORE INTO school_runtime_settings(setting_key,setting_value) VALUES('default_program_id',?)")->execute([(string)$id]);
        $report['reconciliation']=reconcileSchoolLegacy($pdo,$school,$records);
        $reports[]=$report;
    }
    if($apply){
        $central->exec(file_get_contents($root.'/database/partner-parity/central-recovery.sql'));
        $central->exec('UPDATE flow_partner_schools SET active=1 WHERE active=2');
        // Preserve a server-owned flag if already configured; never replace secrets.
        $flag=$root.'/backend/config/partner_schools.php';
        if(!is_file($flag)){file_put_contents($flag,"<?php\nreturn true;\n",LOCK_EX);if(!chgrp($flag,filegroup($root))||!chmod($flag,0664))throw new RuntimeException('Cannot set shared permissions on the partner feature flag.');}
    }
    echo json_encode(['success'=>true,'applied'=>$apply,'schools'=>$reports,'legacyWorkspace'=>'Existing relative semester moves, audit checkmarks, draft reviews and old meeting history remain available without alteration at app/#/school-workspace. No admission dates or meeting locations were invented.'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
    $central->query("SELECT RELEASE_LOCK('flow_partner_runtime_install')");
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
