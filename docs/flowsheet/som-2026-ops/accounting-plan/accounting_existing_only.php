<?php
/** Accounting 2026: only link and place courses that already exist, with matching credits. */
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit("CLI only\n");
function stop(string $m): void {fwrite(STDERR,"ERROR: $m\n");exit(1);}
$o=getopt('',['config:','apply','confirm:','ack-backup']);
$apply=isset($o['apply']);
if($apply && (($o['confirm']??'')!=='ACCOUNTING-2026-EXISTING' || !isset($o['ack-backup']))) stop('Apply requires --confirm=ACCOUNTING-2026-EXISTING --ack-backup');
$path=$o['config']??'';if(!is_string($path)||!is_file($path))stop('Provide --config');
$f=fopen(__DIR__.'/01_accounting_catalog_courses.csv','rb');if(!$f)stop('CSV missing');
$head=fgetcsv($f);$head[0]=preg_replace('/^\xEF\xBB\xBF/','',$head[0]);$rows=[];
while(($v=fgetcsv($f))!==false){if(count($v)!==count($head))stop('Malformed CSV');$r=array_combine($head,$v);if((int)$r['program_id']!==10 || (int)$r['catalog_year']!==2026 || !in_array($r['semester'],['Fall','Spring'],true)|| (int)$r['year_number']<1||(int)$r['year_number']>4)stop('Unexpected row');if(isset($rows[$r['course_code']]))stop('Duplicate course in CSV');$rows[$r['course_code']]=$r;}
fclose($f);
try{
$c=require $path;foreach(['host','database','username','password'] as $k)if(!isset($c[$k]))throw new RuntimeException('Config missing '.$k);
$p=new PDO('mysql:host='.$c['host'].';dbname='.$c['database'].';charset=utf8mb4',$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$p->beginTransaction();
$pr=$p->query('SELECT program_name,degree_type,catalog_year FROM degree_programs WHERE program_id=10')->fetch();
if(!$pr||$pr['program_name']!=='Accounting'||$pr['degree_type']!=='Bachelor of Science'||(int)$pr['catalog_year']!==2026)throw new RuntimeException('Program ID 10 mismatch');
$get=$p->prepare('SELECT course_id,title,credits FROM courses WHERE course_code=?');
$link=$p->prepare('SELECT COUNT(*) FROM degree_program_courses WHERE program_id=10 AND course_id=?');
$layout=$p->prepare('SELECT year_number,semester FROM degree_program_course_layout WHERE program_id=10 AND course_id=?');
$addLink=$p->prepare('INSERT INTO degree_program_courses(program_id,course_id) VALUES(10,?)');
$addLayout=$p->prepare('INSERT INTO degree_program_course_layout(program_id,course_id,year_number,semester) VALUES(10,?,?,?)');
$missing=[];$actions=[];
echo $apply?"MODE: APPLY\n":"MODE: DRY RUN — NO WRITES\n";
foreach($rows as $code=>$r){$get->execute([$code]);$found=$get->fetch();if(!$found){$missing[]=$code;echo "MISSING CATALOG: $code | {$r['title']} | {$r['credits']} credits\n";continue;}
if((int)$found['credits']!==(int)$r['credits'])throw new RuntimeException("Credit mismatch $code: DB {$found['credits']} vs plan {$r['credits']}; no writes");
$id=(int)$found['course_id'];$link->execute([$id]);$isLinked=(int)$link->fetchColumn()>0;
$layout->execute([$id]);$existing=$layout->fetch();
if($existing && ((int)$existing['year_number']!==(int)$r['year_number']||$existing['semester']!==$r['semester']))throw new RuntimeException("Existing placement conflict for $code; no writes");
if(!$isLinked){$actions[]=['link',$id,$r,$code];echo ($apply?'LINK: ':'WOULD LINK: ').$code."\n";}
if(!$existing){$actions[]=['place',$id,$r,$code];echo ($apply?'PLACE: ':'WOULD PLACE: ')."$code Year {$r['year_number']} {$r['semester']}\n";}
if($isLinked&&$existing)echo "ALREADY COMPLETE: $code\n";
}
if($apply){foreach($actions as [$kind,$id,$r,$code]){if($kind==='link')$addLink->execute([$id]);else $addLayout->execute([$id,(int)$r['year_number'],$r['semester']]);}$p->commit();echo 'DONE: '.count($actions)." changes; ".count($missing)." missing courses not created.\n";}
else{$p->rollBack();echo 'DRY RUN: '.count($actions)." changes possible; ".count($missing)." missing courses not created. NO WRITES.\n";}
echo "NOTE: Generic pathway/elective requirements are not imported; full 120-credit plan is NOT yet represented.\n";
}catch(Throwable $e){if(isset($p)&&$p instanceof PDO&&$p->inTransaction())$p->rollBack();stop($e->getMessage());}
