<?php
require_once __DIR__.'/../degree-programs/degree_programs.php';
const COURSE_GRADES = ['A+','A','A-','B+','B','B-','C+','C','C-','D+','D','D-'];

function validateCourseRule(array $rule, string $ownCode, ?array $saved = null): array {
    $groups = $rule['allOf'] ?? [];
    if (!is_array($groups) || !array_is_list($groups) || count($groups)>30) throw new InvalidArgumentException('Use at most 30 prerequisite groups.');
    $result = []; // Only store supported fields.
    $result['allOf'] = [];
    foreach ($groups as $group) {
        if (!is_array($group) || !is_array($group['anyOf'] ?? null) || !array_is_list($group['anyOf']) || count($group['anyOf'])<1 || count($group['anyOf'])>30) throw new InvalidArgumentException('Each requirement needs 1 to 30 alternative courses.');
        $codes=[];
        foreach ($group['anyOf'] as $code) {
            if (!is_string($code) || !preg_match('/^([A-Z]{2,4})\s*([0-9]{3}[A-Z]?)$/iD',trim($code),$m)) throw new InvalidArgumentException('Use prerequisite course codes such as CSE 115.');
            $code=strtoupper($m[1].' '.$m[2]);
            if ($code===$ownCode) throw new InvalidArgumentException('A course cannot require itself.');
            if (in_array($code,$codes,true)) throw new InvalidArgumentException('Remove duplicate alternatives in a requirement.');
            $codes[]=$code;
        }
        $timing=$group['timing']??'before';
        if (!in_array($timing,['before','same','before_or_same'],true)) throw new InvalidArgumentException('Choose a valid prerequisite timing.');
        $grade=$group['minimumGrade']??'';
        if (!is_string($grade) || ($grade!=='' && !in_array($grade,COURSE_GRADES,true))) throw new InvalidArgumentException('Choose a valid minimum letter grade.');
        $result['allOf'][]=['anyOf'=>$codes,'timing'=>$timing,'minimumGrade'=>$grade];
    }
    $credits=$rule['minimumCredits']??0;
    if (!is_numeric($credits) || (float)$credits<0 || (float)$credits>300 || floor((float)$credits)!=(float)$credits) throw new InvalidArgumentException('Minimum prior credits must be a whole number from 0 to 300.');
    $result['minimumCredits']=(int)$credits;
    foreach (['reviewNotes'=>4000,'sourceUrl'=>1000,'catalogYear'=>30] as $key=>$max) {
        $value=$rule[$key]??'';
        if (!is_string($value) || mb_strlen($value)>$max) throw new InvalidArgumentException("Invalid $key (maximum $max characters).");
        $result[$key]=trim($value);
    }
    flowCatalogYear($result['catalogYear'],$saved['catalogYear'] ?? null);
    if ($result['sourceUrl']!=='' && requisiteSourceUrl($result['sourceUrl'])==='') throw new InvalidArgumentException('Source URL must be a valid HTTPS address.');
    $grade=$rule['minimumGrade']??'';
    if (!is_string($grade) || ($grade!=='' && !in_array($grade,COURSE_GRADES,true))) throw new InvalidArgumentException('Choose a valid course minimum grade.');
    $result['minimumGrade']=$grade;
    $result['status']='advisor_reviewed';
    return $result;
}

/** Store references by ID, while allowing not-yet-imported catalog codes. */
function saveCourseRule(PDO $pdo, int $id, array $rule): void {
    requireCourseExists($pdo,$id);
    $ids=$pdo->query('SELECT course_code,course_id FROM courses')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rule['allOf'] as &$group) {
        $group['anyOf']=array_map(fn($code)=>isset($ids[$code])?['courseId'=>(int)$ids[$code]]:['courseCode'=>$code],$group['anyOf']);
    }
    unset($group);
    $sql=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'
        ? 'INSERT INTO course_requisite_rules(course_id,definition_json) VALUES (?,?) ON CONFLICT(course_id) DO UPDATE SET definition_json=excluded.definition_json'
        : 'INSERT INTO course_requisite_rules(course_id,definition_json) VALUES (?,?) ON DUPLICATE KEY UPDATE definition_json=VALUES(definition_json)';
    $query=$pdo->prepare($sql);
    $query->execute([$id,json_encode($rule,JSON_THROW_ON_ERROR)]);
}

function courseManagerMetadata(PDO $pdo): array {
    $rules=loadCourseRequisiteRules($pdo);
    $programs=$pdo->query('SELECT program_id AS id,program_name AS name,degree_type AS degreeType,catalog_year AS year FROM degree_programs ORDER BY program_name,catalog_year DESC')->fetchAll(PDO::FETCH_ASSOC);
    $members=[];
    foreach ($pdo->query('SELECT program_id,course_id FROM degree_program_courses')->fetchAll(PDO::FETCH_ASSOC) as $row) $members[$row['program_id']][]=(int)$row['course_id'];
    return ['rules'=>$rules['rules'],'available'=>$rules['available'],'programs'=>$programs,'members'=>$members];
}
