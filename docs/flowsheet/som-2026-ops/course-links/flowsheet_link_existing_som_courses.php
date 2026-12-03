<?php
/** Flow SOM stage 1: link only four already-existing courses. CLI dry run by default. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
function failNow(string $msg): void { fwrite(STDERR, "ERROR: $msg\n"); exit(1); }
$options = getopt('', ['config:', 'csv:', 'apply', 'confirm:', 'ack-backup']);
$configPath = $options['config'] ?? '';
$csvPath = $options['csv'] ?? __DIR__.'/01_existing_course_links.csv';
$apply = isset($options['apply']);
if (!is_string($configPath) || !is_file($configPath)) failNow('Missing --config=absolute-path');
if (!is_string($csvPath) || !is_file($csvPath)) failNow('Missing CSV');
if ($apply && (($options['confirm'] ?? '') !== 'SOM-LINKS-2026' || !isset($options['ack-backup']))) failNow('Apply requires --confirm=SOM-LINKS-2026 --ack-backup and team approval');
$expected = ['10:MGA 201'=>60, '10:MGA 202'=>62, '11:MTH 131'=>55, '11:ECO 181'=>54];
$fh=fopen($csvPath,'rb'); if (!$fh) failNow('Cannot open CSV');
$headers=fgetcsv($fh); if (!$headers) failNow('Empty CSV');
$headers[0]=preg_replace('/^\xEF\xBB\xBF/','',$headers[0]);
$required=['program_id','program_name','catalog_year','course_code','course_id'];
foreach($required as $h) if (!in_array($h,$headers,true)) failNow("Missing column $h");
$rows=[];
while (($cols=fgetcsv($fh))!==false) {
    if(count($cols)!==count($headers)) failNow('Bad CSV row');
    $r=array_combine($headers,$cols);
    $key=trim($r['program_id']).':'.trim($r['course_code']);
    if(!isset($expected[$key]) || isset($rows[$key]) || (int)$r['course_id']!==$expected[$key] || trim($r['catalog_year'])!=='2026') failNow("Unexpected CSV mapping: $key");
    $rows[$key]=$r;
}
fclose($fh);
if(count($rows)!==count($expected)) failNow('Expected exactly four mappings');
try {
    $cfg=require $configPath;
    foreach(['host','database','username','password'] as $key) if(!isset($cfg[$key])) throw new RuntimeException('DB config key missing');
    $pdo=new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',$cfg['username'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->beginTransaction();
    $check=$pdo->prepare('SELECT p.program_name,p.degree_type,p.catalog_year,c.course_code,c.title,c.credits FROM degree_programs p JOIN courses c ON c.course_id=? WHERE p.program_id=?');
    $linked=$pdo->prepare('SELECT COUNT(*) FROM degree_program_courses WHERE program_id=? AND course_id=?');
    $insert=$pdo->prepare('INSERT INTO degree_program_courses (program_id,course_id) VALUES (?,?)');
    echo $apply ? "MODE: APPLY\n" : "MODE: DRY RUN — NO WRITES\n";
    echo "Scope: existing course links ONLY; no course creation or term placement.\n";
    $changed=0;
    foreach($rows as $r) {
        $pid=(int)$r['program_id']; $cid=(int)$r['course_id'];
        $check->execute([$cid,$pid]); $found=$check->fetch();
        if(!$found || $found['course_code']!==trim($r['course_code']) || (int)$found['catalog_year']!==2026 || $found['degree_type']!=='Bachelor of Science' || $found['program_name']!==trim($r['program_name'])) throw new RuntimeException('Catalog mismatch for '.$r['course_code'].'; no writes committed');
        $linked->execute([$pid,$cid]);
        if((int)$linked->fetchColumn()>0) {echo "EXISTS: {$found['program_name']} | {$found['course_code']}\n";continue;}
        if($apply) $insert->execute([$pid,$cid]);
        echo ($apply?'LINKED: ':'WOULD LINK: ').$found['program_name'].' | '.$found['course_code'].' | '.$found['title']."\n";
        $changed++;
    }
    if($apply) {$pdo->commit();echo "DONE: $changed links added.\n";}
    else {$pdo->rollBack();echo "DRY RUN COMPLETE: $changed links would be added. NO WRITES.\n";}
    echo "NOTE: No semester layout added. The four linked courses may not appear in term boxes until an approved layout is imported.\n";
} catch(Throwable $e) {if(isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack(); failNow($e->getMessage());}
