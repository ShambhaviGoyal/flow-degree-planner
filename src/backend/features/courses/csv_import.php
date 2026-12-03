<?php
require_once __DIR__.'/course_requirements.php';
const COURSE_CSV_MAX_BYTES=1048576;
const COURSE_CSV_COLUMNS=['course_code','title','credits','description','requirements_json'];
function courseCsvRecords(string $text): array {
    if ($text==='' || strlen($text)>COURSE_CSV_MAX_BYTES) throw new InvalidArgumentException('Choose a nonempty CSV file no larger than 1 MB.');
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
    if (count($header)!==count(COURSE_CSV_COLUMNS) || count(array_unique($header))!==count($header) || array_diff(COURSE_CSV_COLUMNS,$header)) throw new InvalidArgumentException('CSV columns must be: '.implode(', ',COURSE_CSV_COLUMNS).'.');
    $records=[];
    foreach ($rows as $index=>$values) {
        if (count($values)!==count($header)) throw new InvalidArgumentException('Data row '.($index+1).' must contain the required columns.');
        $records[]=array_combine($header,array_map('trim',$values));
    }
    return $records;
}

function courseCsvModel(string $text): array {
    $rows=courseCsvRecords($text);$model=[];$seen=[];
    foreach ($rows as $i=>$row) {
        try {
            $data=validateCourse(['courseCode'=>$row['course_code'],'title'=>$row['title'],'credits'=>$row['credits'],'description'=>$row['description']]);
            if (isset($seen[$data['courseCode']])) throw new InvalidArgumentException('Duplicate course code in this CSV.');
            $seen[$data['courseCode']]=true;
            $rule=null;
            if ($row['requirements_json']!=='') {
                try {$decoded=json_decode($row['requirements_json'],true,32,JSON_THROW_ON_ERROR);} catch (JsonException $e) {throw new InvalidArgumentException('requirements_json must contain valid JSON.');}
                if (!is_array($decoded) || array_is_list($decoded) && $decoded!==[]) throw new InvalidArgumentException('requirements_json must be an object.');
                if (!str_starts_with(ltrim($row['requirements_json']),'{')) throw new InvalidArgumentException('requirements_json must be an object.');
                $rule=validateCourseRule($decoded,$data['courseCode']);
            }
            $model[]=['course'=>$data,'rule'=>$rule];
        } catch (InvalidArgumentException $e) {throw new InvalidArgumentException('Data row '.($i+1).': '.$e->getMessage());}
    }
    return $model;
}

/** Whole file succeeds or rolls back. Existing offerings and blank CSV rules are preserved. */
function importCourseCsv(PDO $pdo,array $model,int $userId): void {
    $saved=[];
    $pdo->beginTransaction();
    try {
        foreach ($model as $row) {
            $data=$row['course'];
            $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'':' FOR UPDATE';
            $q=$pdo->prepare('SELECT * FROM courses WHERE course_code=?'.$lock);$q->execute([$data['courseCode']]);$existing=$q->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $data['professor']=$existing['professor'];$data['meetingTime']=$existing['meeting_time'];$data['location']=$existing['location'];
                $course=updateCourse($pdo,(int)$existing['course_id'],$data);
            } else $course=addCourse($pdo,$data,$userId);
            $saved[]=['id'=>$course['id'],'rule'=>$row['rule']];
        }
        foreach ($saved as $row) if ($row['rule']!==null) saveCourseRule($pdo,$row['id'],$row['rule']);
        $pdo->commit();
    } catch (Throwable $e) {if ($pdo->inTransaction()) $pdo->rollBack();throw $e;}
}
