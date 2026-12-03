<?php
require __DIR__.'/../backend/features/curriculum/curriculum.php';
function connectionAssert($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
    echo "[PASS] $message\n";
}
$corrections=json_decode(file_get_contents(__DIR__.'/../database/imports/pathway_requisite_corrections_2026.json'),true,512,JSON_THROW_ON_ERROR);
$seed=file_get_contents(__DIR__.'/../database/imports/accounting_all_pathways_2026.sql');
preg_match_all("/\\(CONVERT\\(X'([0-9a-f]+)' USING utf8mb4\\),CONVERT\\(X'([0-9a-f]+)' USING utf8mb4\\)\\)/",$seed,$matches,PREG_SET_ORDER);
$seedRules=[];
foreach ($matches as $match) {
    $rule=json_decode(hex2bin($match[2]),true);
    if (is_array($rule) && array_key_exists('allOf',$rule)) $seedRules[hex2bin($match[1])]=$rule;
}
foreach ($corrections as $code=>$change) {
    connectionAssert($seedRules[$code]===$change['after'],"$code import uses corrected definition");
    connectionAssert($change['before']['reviewNotes']===$change['after']['reviewNotes'] && $change['before']['sourceUrl']===$change['after']['sourceUrl'],"$code retains source text");
    foreach ($change['after']['allOf'] as $group) {
        foreach ($group['anyOf'] as $reference) {
            connectionAssert(str_contains($change['before']['reviewNotes'],$reference),"$code reference $reference is explicit in recorded text");
        }
    }
}
function satisfied($groups,$selected) {
    foreach ($groups as $group) if (!array_intersect($group['anyOf'],$selected)) return false;
    return true;
}
// Check every possible combination: converting OR-of-AND expressions must not
// accidentally turn alternatives into mandatory courses.
$expressions=[
    'CIE 344'=>[['MTH 122','MTH 142','MTH 138','MTH 139'],fn($s)=>in_array('MTH 122',$s)||in_array('MTH 142',$s)||(in_array('MTH 138',$s)&&in_array('MTH 139',$s))],
    'EE 336'=>[['EE 324','PHY 403','PHY 404'],fn($s)=>in_array('EE 324',$s)||(in_array('PHY 403',$s)&&in_array('PHY 404',$s))],
    'MT 401'=>[['CHE 201','CHE 203','CHE 205','PGY 300'],fn($s)=>(in_array('CHE 201',$s)||(in_array('CHE 203',$s)&&in_array('CHE 205',$s)))&&in_array('PGY 300',$s)],
    'EAS 494'=>[['MAE 451','CIE 415','CIE 442','CIE 444','CSE 442','BE 493','EE 311','EE 408','CE 318','CE 433'],fn($s)=>count(array_intersect(['MAE 451','CIE 415','CIE 442','CIE 444','CSE 442','BE 493'],$s))>0||(in_array('EE 311',$s)&&in_array('EE 408',$s))||(in_array('CE 318',$s)&&in_array('CE 433',$s))],
];
foreach ($expressions as $code=>[$codes,$expected]) {
    for ($mask=0;$mask<(1<<count($codes));$mask++) {
        $selected=[];
        foreach ($codes as $i=>$c) if ($mask&(1<<$i)) $selected[]=$c;
        if (satisfied($corrections[$code]['after']['allOf'],$selected)!==$expected($selected)) throw new RuntimeException("$code changes AND/OR semantics");
    }
    connectionAssert(true,"$code preserves every AND/OR alternative");
}
// Use real corrected imported rules through the production loader and graph.
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits REAL,description TEXT);
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY,program_name TEXT,degree_type TEXT,catalog_year INTEGER,status TEXT);
CREATE TABLE degree_program_courses(program_id INTEGER,course_id INTEGER);
CREATE TABLE degree_program_builder(program_id INTEGER,definition_json TEXT);
CREATE TABLE course_requisite_rules(course_id INTEGER,definition_json TEXT);
INSERT INTO degree_programs VALUES(1,"Language","Bachelor of Science",2026,"published");');
$courseInsert=$pdo->prepare('INSERT INTO courses VALUES(?,?,?,3,"")');
$ruleInsert=$pdo->prepare('INSERT INTO course_requisite_rules VALUES(?,?)');
foreach (['CHI 301','CHI 302','CHI 202','CHI 204','CHI 104','CHI 114'] as $i=>$code) {
    $id=$i+1;$courseInsert->execute([$id,$code,$code]);
    if (isset($seedRules[$code])) {
        $rule=$seedRules[$code];
        foreach ($rule['allOf'] as &$group) $group['anyOf']=array_map(fn($c)=>['courseCode'=>$c],$group['anyOf']);
        unset($group);
        $ruleInsert->execute([$id,json_encode($rule)]);
    }
}
$pdo->exec('INSERT INTO degree_program_courses VALUES(1,1),(1,2)');
$graph=curriculumGraph($pdo,1);
$direct=array_values(array_filter($graph['edges'],fn($e)=>$e['to']==='CHI 301'));
connectionAssert(array_column($direct,'from')===['CHI 202','CHI 204'] && $direct[0]['alternative'] && $direct[1]['alternative'],'CHI 301 generates both OR prerequisite arrows');
connectionAssert(count(array_filter($graph['edges'],fn($e)=>$e['from']==='CHI 301' && $e['to']==='CHI 302'))===1,'CHI 302 appears as a dependent');
connectionAssert(isset(array_column($graph['nodes'],null,'code')['CHI 114']),'Prerequisites outside the program remain in the closure');
connectionAssert($seedRules['CHI 202']['allOf']===[] && $seedRules['CHI 202']['status']==='conditional','Placement-score alternative is not changed into mandatory CHI 201');
connectionAssert($corrections['CE 408']['after']['allOf'][3]['timing']==='same','Corequisite is not changed into an earlier prerequisite');
