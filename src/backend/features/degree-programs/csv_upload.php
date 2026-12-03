<?php
/** Import a program definition against the existing shared course catalog. */
require_once __DIR__.'/degree_programs.php';
const PROGRAM_CSV_MAX_BYTES=1048576;
const PROGRAM_CSV_COLUMNS=['row_type','course_code','requirement_key','requirement_name','included_courses','excluded_courses','min_credits','max_credits','year_number','semester'];

function programCsvMetadata(array $input): array {
    return validateDegreeProgram(['name'=>$input['name']??null,'degreeType'=>$input['degreeType']??null,'year'=>$input['year']??null,'courseIds'=>[]]);
}
function programCsvCode(string $value): string {
    if (!preg_match('/^([A-Z]{2,4})\s*([0-9]{3}[A-Z]?)$/iD',trim($value),$m)) throw new InvalidArgumentException('Use a complete course code such as CSE 115.');
    return strtoupper($m[1].' '.$m[2]);
}
/** Reject malformed quoting instead of accepting a partially parsed upload. */
function programCsvRecords(string $text): array {
    if ($text==='' || strlen($text)>PROGRAM_CSV_MAX_BYTES) throw new InvalidArgumentException('Choose a nonempty CSV file no larger than 1 MB.');
    if (!mb_check_encoding($text,'UTF-8') || str_contains($text,"\0")) throw new InvalidArgumentException('Export the CSV as UTF-8 text.');
    $text=preg_replace('/^\xEF\xBB\xBF/','',$text);
    $rows=[];$row=[];$field='';$state='start';$length=strlen($text);
    for ($i=0;$i<$length;$i++) {
        $c=$text[$i];
        if ($state==='quoted') {
            if ($c==='"') {if (($text[$i+1]??'')==='"') {$field.='"';$i++;} else $state='closed';}
            else $field.=$c;
            continue;
        }
        if ($c===',' || $c==="\r" || $c==="\n") {
            $row[]=$field;$field='';$state='start';
            if ($c!==',') {
                if (array_filter($row,fn($v)=>trim($v)!=='')) $rows[]=$row;
                $row=[];if ($c==="\r" && ($text[$i+1]??'')==="\n") $i++;
                if (count($rows)>201) throw new InvalidArgumentException('Use at most 200 data rows.');
            }
        } elseif ($c==='"' && $state==='start') $state='quoted';
        elseif ($state==='closed' || $c==='"') throw new InvalidArgumentException('Malformed CSV quotation. Export the file again as CSV.');
        else {$field.=$c;$state='plain';}
    }
    if ($state==='quoted') throw new InvalidArgumentException('The CSV contains an unclosed quoted field.');
    if ($field!=='' || $row || $state==='closed') {$row[]=$field;if (array_filter($row,fn($v)=>trim($v)!=='')) $rows[]=$row;}
    if (count($rows)<2 || count($rows)>201) throw new InvalidArgumentException('Include the header and 1 to 200 data rows.');
    $header=array_map('trim',array_shift($rows));
    if (count($header)!==count(PROGRAM_CSV_COLUMNS) || count(array_unique($header))!==count($header) || array_diff(PROGRAM_CSV_COLUMNS,$header)) throw new InvalidArgumentException('CSV columns must be: '.implode(', ',PROGRAM_CSV_COLUMNS).'.');
    $records=[];
    foreach ($rows as $index=>$values) {
        if (count($values)!==count($header)) throw new InvalidArgumentException('Data row '.($index+1).' must contain exactly 10 columns.');
        $records[]=array_combine($header,array_map('trim',$values));
    }
    return $records;
}
function programCsvCodes(string $value): array {
    if ($value==='') return [];
    $codes=array_map('programCsvCode',explode(';',$value));
    if (count($codes)>1000 || count(array_unique($codes))!==count($codes)) throw new InvalidArgumentException('Course lists must contain unique codes separated by semicolons.');
    return $codes;
}
function programCsvModel(PDO $pdo,array $metadata,array $records): array {
    $catalog=[];
    foreach ($pdo->query('SELECT course_id,course_code FROM courses')->fetchAll(PDO::FETCH_ASSOC) as $course) {
        try {$code=programCsvCode($course['course_code']);} catch (InvalidArgumentException $e) {continue;}
        if (array_key_exists($code,$catalog)) $catalog[$code]=null;else $catalog[$code]=(int)$course['course_id'];
    }
    $resolve=function(string $code) use ($catalog): int {
        if (!array_key_exists($code,$catalog)) throw new InvalidArgumentException('Course '.$code.' is not in Courses. Add it there before importing.');
        if ($catalog[$code]===null) throw new InvalidArgumentException('Course '.$code.' has duplicate catalog records. Resolve them before importing.');
        return $catalog[$code];
    };
    $ids=[];$requirements=[];$placements=[];$seen=[];
    foreach ($records as $index=>$r) {
        try {
            if (!in_array($r['row_type'],['course','requirement'],true)) throw new InvalidArgumentException('row_type must be course or requirement.');
            $placed=$r['year_number']!=='' || $r['semester']!=='';
            if ($placed && (!preg_match('/^[1-4]$/D',$r['year_number']) || !in_array($r['semester'],['Fall','Spring'],true))) throw new InvalidArgumentException('Use year_number 1–4 and semester Fall or Spring, or leave both empty.');
            if ($r['row_type']==='course') {
                foreach (['requirement_key','requirement_name','included_courses','excluded_courses','min_credits','max_credits'] as $key) if ($r[$key]!=='') throw new InvalidArgumentException('Course rows must leave requirement fields empty.');
                $id=$resolve(programCsvCode($r['course_code']));$item='course-'.$id;
                if (isset($seen[$item])) throw new InvalidArgumentException('Duplicate course row.');
                $ids[]=$id;
            } else {
                if ($r['course_code']!=='' || !preg_match('/^[a-zA-Z0-9-]{1,55}$/D',$r['requirement_key'])) throw new InvalidArgumentException('Requirement rows need a unique requirement_key using letters, numbers and hyphens, and an empty course_code.');
                $item='requirement-upload-'.$r['requirement_key'];
                if (isset($seen[$item])) throw new InvalidArgumentException('Duplicate requirement_key.');
                $included=programCsvCodes($r['included_courses']);$excluded=programCsvCodes($r['excluded_courses']);
                if (!$included || array_diff($excluded,$included)) throw new InvalidArgumentException('Include at least one course; excluded courses must also be in included_courses.');
                $requirement=['id'=>$item,'name'=>$r['requirement_name'],'description'=>'','courseIds'=>array_map($resolve,$included),'excludedCourseIds'=>array_map($resolve,$excluded)];
                foreach (['min_credits','max_credits'] as $key) if (!preg_match('/^(?:[0-9]|[12][0-9]|30)(?:\.0|\.5)?$/D',$r[$key]) || (float)$r[$key]>30) throw new InvalidArgumentException('Requirements need min_credits and max_credits from 0 to 30 in half-credit increments.');
                $requirement['creditMinimum']=(float)$r['min_credits'];$requirement['creditMaximum']=(float)$r['max_credits'];$requirements[]=$requirement;
            }
            $seen[$item]=true;
            if ($placed) $placements[]=['itemId'=>$item,'yearNumber'=>(int)$r['year_number'],'semester'=>$r['semester']];
        } catch (InvalidArgumentException $error) {throw new InvalidArgumentException('Data row '.($index+1).': '.$error->getMessage());}
    }
    return validateDegreeProgram(array_replace($metadata,['courseIds'=>$ids,'requirements'=>$requirements,'placements'=>$placements]));
}

function programCsvDuplicate(PDO $pdo,array $model): bool {
    if (degreeProgramLifecycleEnabled($pdo)) return false; // Drafts are allowed to coexist.
    $q=$pdo->prepare('SELECT program_name FROM degree_programs WHERE catalog_year=?');$q->execute([$model['year']]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $name) if (mb_strtolower(trim(preg_replace('/\s+/',' ',$name)))===mb_strtolower($model['name'])) return true;
    return false;
}
function programCsvPreview(PDO $pdo,array $model): array {
    if (programCsvDuplicate($pdo,$model)) throw new DuplicateDegreeProgramException('A program with this name and catalog year already exists. Choose a different name or year.');
    return ['name'=>$model['name'],'degreeType'=>$model['degreeType'],'year'=>$model['year'],'courseCount'=>count($model['courseIds']),'requirementCount'=>count($model['requirements']),'placementCount'=>count($model['placements'])];
}
function importProgramCsv(PDO $pdo,array $model,int $userId): array {
    $lock=null;
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') {
        $lock='program-csv-'.substr(hash('sha256',mb_strtolower($model['name']).'|'.$model['year']),0,48);
        $q=$pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
        if ((int)$q->fetchColumn()!==1) throw new RuntimeException('Another import is in progress.');
    }
    try {
        $pdo->beginTransaction();
        programCsvPreview($pdo,$model);
        $ids=$model['courseIds'];foreach ($model['requirements'] as $r) $ids=array_merge($ids,$r['courseIds'],$r['excludedCourseIds']);
        foreach (array_unique($ids) as $id) {$q=$pdo->prepare('SELECT course_id FROM courses WHERE course_id=?');$q->execute([$id]);if (!$q->fetchColumn()) throw new InvalidArgumentException('A selected course was removed. Validate the CSV again.');}
        $q=$pdo->prepare('INSERT INTO degree_programs(program_name,degree_type,catalog_year,created_by) VALUES(?,?,?,?)');$q->execute([$model['name'],$model['degreeType'],$model['year'],$userId]);$id=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO degree_program_courses(program_id,course_id) VALUES(?,?)');foreach ($model['courseIds'] as $courseId) $q->execute([$id,$courseId]);
        saveProgramBuilder($pdo,$id,['requirements'=>$model['requirements'],'placements'=>$model['placements']]);
        if (degreeProgramLifecycleEnabled($pdo)) {
            $definition=json_encode(['courseIds'=>$model['courseIds'],'requirements'=>$model['requirements'],'placements'=>$model['placements']],JSON_THROW_ON_ERROR);
            $q=$pdo->prepare('INSERT INTO degree_program_admission_versions(program_id,admission_term,definition_json) VALUES(?,?,?)');
            $q->execute([$id,'Fall',$definition]);
            $q->execute([$id,'Spring',$definition]);
        }
        $program=getDegreeProgram($pdo,$id);$pdo->commit();return $program;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && ($error->errorInfo[1]??null)===1062) throw new DuplicateDegreeProgramException('This program already exists or changed during import. Reload and try again.');
        throw $error;
    } finally {if ($lock!==null) {$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}}
}
