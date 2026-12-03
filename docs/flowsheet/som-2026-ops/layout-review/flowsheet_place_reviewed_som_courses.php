<?php
/** Flow SOM stage 2: controlled import of approved term layout for four already-mapped courses.
 * CLI only; NO WRITES unless --apply with two acknowledgments and csv approved flags.
 * Never creates courses or changes other program IDs, users, grades, or existing layouts.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
function abortFlow(string $message): void { fwrite(STDERR, "ERROR: $message\n"); exit(1); }
$options = getopt('', ['config:', 'csv:', 'apply', 'confirm:', 'ack-backup', 'ack-reviewed-terms']);
$configPath = $options['config'] ?? '';
$csvPath = $options['csv'] ?? __DIR__.'/01_proposed_layout_REVIEW_FIRST.csv';
$apply = isset($options['apply']);
if (!is_string($configPath) || !is_file($configPath)) abortFlow('Missing --config pointing to existing server DB configuration');
if (!is_string($csvPath) || !is_file($csvPath)) abortFlow('Missing --csv file');
if ($apply && (($options['confirm'] ?? '') !== 'SOM-TERMS-2026' || !isset($options['ack-backup']) || !isset($options['ack-reviewed-terms']))) {
    abortFlow('Apply requires --confirm=SOM-TERMS-2026 --ack-backup --ack-reviewed-terms after team approval and verified backup');
}
$allowlist = [
    '10:MGA 201' => ['cid'=>60,'major'=>'Accounting'],
    '10:MGA 202' => ['cid'=>62,'major'=>'Accounting'],
    '11:MTH 131' => ['cid'=>55,'major'=>'Finance'],
    '11:ECO 181' => ['cid'=>54,'major'=>'Finance'],
];
$handle = fopen($csvPath, 'rb');
if (!$handle) abortFlow('Cannot read CSV');
$header = fgetcsv($handle);
if (!$header) abortFlow('CSV is empty');
$header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
$mandatory = ['program_id','program_name','course_id','course_code','year_number','semester','approval_status'];
foreach ($mandatory as $column) if (!in_array($column, $header, true)) abortFlow("CSV missing column: $column");
$rows = [];
while (($values = fgetcsv($handle)) !== false) {
    if (count($values) !== count($header)) abortFlow('CSV row has wrong number of fields');
    $r = array_map('trim', array_combine($header, $values));
    $key = $r['program_id'].':'.$r['course_code'];
    if (!isset($allowlist[$key]) || isset($rows[$key])) abortFlow("Unexpected or repeated mapping: $key");
    if ((int)$r['course_id'] !== $allowlist[$key]['cid'] || $r['program_name'] !== $allowlist[$key]['major']) abortFlow("Incorrect course or major: $key");
    if (!in_array($r['year_number'], ['1','2','3','4'], true) || !in_array($r['semester'], ['Fall','Spring'], true)) abortFlow("Invalid term: $key");
    if (!in_array($r['approval_status'], ['APPROVED', 'REVIEW_REQUIRED'], true)) abortFlow("Invalid approval_status for $key");
    $rows[$key] = $r;
}
fclose($handle);
if (count($rows) !== count($allowlist)) abortFlow('Expected exactly four allowlisted courses; refuse incomplete CSV');
try {
    $cfg = require $configPath;
    foreach (['host','database','username','password'] as $key) if (!isset($cfg[$key])) throw new RuntimeException('Database config format mismatch');
    $pdo = new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4', $cfg['username'], $cfg['password'], [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    $pdo->beginTransaction();
    $verify = $pdo->prepare('SELECT p.program_name,p.degree_type,p.catalog_year,c.course_code,c.title,c.credits FROM degree_program_courses pc JOIN degree_programs p ON p.program_id=pc.program_id JOIN courses c ON c.course_id=pc.course_id WHERE pc.program_id=? AND pc.course_id=?');
    $existing = $pdo->prepare('SELECT year_number,semester FROM degree_program_course_layout WHERE program_id=? AND course_id=?');
    $insert = $pdo->prepare('INSERT INTO degree_program_course_layout (program_id,course_id,year_number,semester) VALUES (?,?,?,?)');
    echo $apply ? "MODE: APPLY (reviewed layout only)\n" : "MODE: DRY RUN — NO WRITES\n";
    echo "Scope: four already-linked Accounting and Finance course layouts; no course creation or student edits.\n";
    $pending = 0; $wouldInsert=0; $existingCount=0;
    foreach ($rows as $r) {
        $pid=(int)$r['program_id']; $cid=(int)$r['course_id']; $term=$r['year_number'].' '.$r['semester'];
        $verify->execute([$pid,$cid]); $v=$verify->fetch();
        if (!$v || $v['program_name']!==$r['program_name'] || $v['degree_type']!=='Bachelor of Science' || (int)$v['catalog_year']!==2026 || $v['course_code']!==$r['course_code']) throw new RuntimeException('Missing prerequisite course link or mismatch: '.$r['course_code']);
        $existing->execute([$pid,$cid]); $old=$existing->fetch();
        if ($old) {
            if ((int)$old['year_number']!== (int)$r['year_number'] || $old['semester']!==$r['semester']) throw new RuntimeException('Conflicting existing placement for '.$r['course_code'].'; no changes permitted');
            echo "EXISTS: {$r['program_name']} | {$r['course_code']} | $term\n";
            $existingCount++; continue;
        }
        if ($r['approval_status'] !== 'APPROVED') {
            echo "REVIEW REQUIRED: {$r['program_name']} | {$r['course_code']} | proposed Year $term (NOT an approved 2026 plan)\n";
            $pending++; continue;
        }
        echo ($apply?'PLACING: ':'WOULD PLACE: ').$r['program_name'].' | '.$r['course_code'].' | Year '.$term."\n";
        $wouldInsert++;
        if ($apply) $insert->execute([$pid,$cid,(int)$r['year_number'],$r['semester']]);
    }
    if ($apply && $pending>0) throw new RuntimeException("$pending course placements are NOT approved in CSV; refusing partial apply");
    if ($apply) { $pdo->commit(); echo "DONE: $wouldInsert new placements; $existingCount existing.\n"; }
    else { $pdo->rollBack(); echo "DRY RUN: $wouldInsert approved placements would be inserted; $pending require review; $existingCount existing. NO WRITES.\n"; }
    echo "Course requirements remain incomplete: this script does NOT add the 10 missing courses or full eight-term degree plan.\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    abortFlow($e->getMessage());
}
