<?php
declare(strict_types=1);

// Presence masks preserve absent versus explicitly null optional fields from old
// snapshots. Course/requirement values themselves remain ordinary SQL columns.
const SNAPSHOT_COURSE_FIELDS = [
    'course_id'=>'course_id','course_code'=>'course_code','title'=>'title','credits'=>'credits',
    'professor'=>'professor','meeting_time'=>'meeting_time','location'=>'location',
    'description'=>'description','prerequisites'=>'prerequisites','created_by'=>'created_by',
    'created_at'=>'catalog_created_at','updated_at'=>'catalog_updated_at',
    'year_number'=>'year_number','semester'=>'semester',
];
const SNAPSHOT_OPTION_FIELDS = [
    'id'=>'course_id','courseCode'=>'course_code','title'=>'title','credits'=>'credits',
    'professor'=>'professor','meetingTime'=>'meeting_time','location'=>'location','description'=>'description',
];
const SNAPSHOT_REQUIREMENT_FIELDS = [
    'id'=>'requirement_key','requirementName'=>'name','description'=>'description','credits'=>'credits',
    'creditMinimum'=>'credit_minimum','creditMaximum'=>'credit_maximum','status'=>'status',
    'yearNumber'=>'year_number','semester'=>'semester',
    'includedSpecificCourses'=>null,'excludedCourses'=>null,'eligibleCourses'=>null,
];
const SNAPSHOT_OPTION_KINDS = ['includedSpecificCourses'=>'included','excludedCourses'=>'excluded','eligibleCourses'=>'eligible'];

function snapshotFieldMask(array $value, array $fields): int {
    $unknown = array_diff(array_keys($value),array_keys($fields));
    if ($unknown) throw new UnexpectedValueException('Unsupported snapshot fields: '.implode(', ',$unknown));
    $mask=0;
    foreach (array_keys($fields) as $i=>$key) if (array_key_exists($key,$value)) $mask |= 1 << $i;
    return $mask;
}

function snapshotProject(array $row, array $fields, int $mask): array {
    $result=[];
    foreach (array_keys($fields) as $i=>$key) {
        if (!($mask & (1 << $i))) continue;
        $column=$fields[$key];
        if ($column===null) { $result[$key]=[]; continue; }
        $value=$row[$column];
        if ($fields===SNAPSHOT_OPTION_FIELDS && $value===null && !in_array($column,['course_id','credits'],true)) $value='';
        if ($value!==null && in_array($column,['course_id','created_by','year_number'],true)) $value=(int)$value;
        if ($value!==null && in_array($column,['credits','credit_minimum','credit_maximum'],true)) {
            $number=(float)$value;
            $value=floor($number)===$number ? (int)$number : $number;
        }
        $result[$key]=$value;
    }
    return $result;
}

/** Validate the complete document before inserting a single child row. */
function snapshotRows(array $snapshot): array {
    if (array_diff(array_keys($snapshot),['courses','requirements','admissionTerm'])) throw new UnexpectedValueException('Unsupported snapshot metadata.');
    foreach (['courses','requirements'] as $list) {
        if (!isset($snapshot[$list]) || !is_array($snapshot[$list]) || !array_is_list($snapshot[$list])) throw new UnexpectedValueException('Invalid snapshot '.$list.'.');
    }
    if (isset($snapshot['admissionTerm']) && !in_array($snapshot['admissionTerm'],['Fall','Spring'],true)) throw new UnexpectedValueException('Invalid snapshot admission term.');
    $courses=[]; $requirements=[]; $options=[];
    $addCourse = function(array $value,array $fields) use (&$courses): int {
        $id=$value[array_key_first($fields)] ?? null;
        if ((!is_int($id) && !is_string($id)) || !ctype_digit((string)$id) || (int)$id<=0 || (int)$id>2147483647) throw new UnexpectedValueException('Invalid frozen course ID.');
        $id=(int)$id;
        $courses[$id] ??= ['course_id'=>$id,'required_position'=>null,'required_fields'=>0];
        foreach ($fields as $key=>$column) {
            if (!array_key_exists($key,$value)) continue;
            $v=$value[$key];
            if (!is_scalar($v) && $v!==null) throw new UnexpectedValueException('Invalid frozen course field.');
            if (array_key_exists($column,$courses[$id]) && $courses[$id][$column] != $v) throw new UnexpectedValueException('Conflicting frozen facts for course '.$id.'.');
            if (!array_key_exists($column,$courses[$id])) $courses[$id][$column]=$v;
        }
        return $id;
    };
    foreach ($snapshot['courses'] as $position=>$course) {
        if (!is_array($course)) throw new UnexpectedValueException('Invalid frozen course.');
        $mask=snapshotFieldMask($course,SNAPSHOT_COURSE_FIELDS);
        $id=$addCourse($course,SNAPSHOT_COURSE_FIELDS);
        if ($courses[$id]['required_position']!==null) throw new UnexpectedValueException('Duplicate required course.');
        $courses[$id]['required_position']=$position;
        $courses[$id]['required_fields']=$mask;
    }
    foreach ($snapshot['requirements'] as $position=>$requirement) {
        if (!is_array($requirement)) throw new UnexpectedValueException('Invalid frozen requirement.');
        $mask=snapshotFieldMask($requirement,SNAPSHOT_REQUIREMENT_FIELDS);
        $key=$requirement['id'] ?? null;
        if (!is_string($key) || $key==='' || strlen($key)>190 || isset($requirements[$key])) throw new UnexpectedValueException('Invalid or duplicate frozen requirement key.');
        $row=['requirement_key'=>$key,'position'=>$position,'present_fields'=>$mask];
        foreach (SNAPSHOT_REQUIREMENT_FIELDS as $field=>$column) {
            if ($column===null || !array_key_exists($field,$requirement)) continue;
            if (!is_scalar($requirement[$field]) && $requirement[$field]!==null) throw new UnexpectedValueException('Invalid frozen requirement field.');
            $row[$column]=$requirement[$field];
        }
        $requirements[$key]=$row;
        foreach (SNAPSHOT_OPTION_KINDS as $field=>$kind) {
            if (!array_key_exists($field,$requirement)) continue;
            if (!is_array($requirement[$field]) || !array_is_list($requirement[$field])) throw new UnexpectedValueException('Invalid frozen option list.');
            $seen=[];
            foreach ($requirement[$field] as $index=>$option) {
                if (!is_array($option)) throw new UnexpectedValueException('Invalid frozen option.');
                $fields=snapshotFieldMask($option,SNAPSHOT_OPTION_FIELDS);
                $id=$addCourse($option,SNAPSHOT_OPTION_FIELDS);
                if (isset($seen[$id])) throw new UnexpectedValueException('Duplicate frozen option.');
                $seen[$id]=true;
                $options[]=['requirement_key'=>$key,'option_kind'=>$kind,'position'=>$index,'course_id'=>$id,'present_fields'=>$fields];
            }
        }
    }
    return ['courses'=>$courses,'requirements'=>$requirements,'options'=>$options];
}

function snapshotInsertRows(PDO $pdo, string $table, int $studentId, int $programId, array $rows): void {
    // Table and column names come only from internal constants/constructed rows.
    foreach ($rows as $row) {
        $row=['student_id'=>$studentId,'program_id'=>$programId]+$row;
        $columns=implode(',',array_keys($row));
        $statement=$pdo->prepare('INSERT INTO '.$table.'('.$columns.') VALUES('.implode(',',array_fill(0,count($row),'?')).')');
        $statement->execute(array_values($row));
    }
}

/** Caller owns transaction and locks the parent row. Never overwrite a converted snapshot. */
function snapshotStoreRows(PDO $pdo, int $studentId, int $programId, array $snapshot): void {
    $rows=snapshotRows($snapshot);
    snapshotInsertRows($pdo,'student_flowsheet_snapshot_courses',$studentId,$programId,$rows['courses']);
    snapshotInsertRows($pdo,'student_flowsheet_snapshot_requirements',$studentId,$programId,$rows['requirements']);
    snapshotInsertRows($pdo,'student_flowsheet_snapshot_options',$studentId,$programId,$rows['options']);
    $update=$pdo->prepare('UPDATE student_flowsheet_snapshots SET admission_term=?,normalized_at=CURRENT_TIMESTAMP WHERE student_id=? AND program_id=? AND normalized_at IS NULL');
    $update->execute([$snapshot['admissionTerm'] ?? null,$studentId,$programId]);
    if ($update->rowCount()!==1) throw new RuntimeException('Snapshot conversion state changed.');
}

function snapshotReadRows(PDO $pdo, int $studentId, int $programId, ?string $admission): array {
    $args=[$studentId,$programId];
    $query=$pdo->prepare('SELECT * FROM student_flowsheet_snapshot_courses WHERE student_id=? AND program_id=? ORDER BY required_position,course_id');
    $query->execute($args);
    $catalog=[]; $courses=[];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $catalog[$row['course_id']]=$row;
        if ($row['required_position']!==null) $courses[]=snapshotProject($row,SNAPSHOT_COURSE_FIELDS,(int)$row['required_fields']);
    }
    $query=$pdo->prepare('SELECT * FROM student_flowsheet_snapshot_requirements WHERE student_id=? AND program_id=? ORDER BY position');
    $query->execute($args);
    $requirements=[];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) $requirements[$row['requirement_key']]=snapshotProject($row,SNAPSHOT_REQUIREMENT_FIELDS,(int)$row['present_fields']);
    $query=$pdo->prepare('SELECT * FROM student_flowsheet_snapshot_options WHERE student_id=? AND program_id=? ORDER BY requirement_key,option_kind,position');
    $query->execute($args);
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!isset($catalog[$row['course_id']],$requirements[$row['requirement_key']])) throw new RuntimeException('Incomplete relational snapshot.');
        $field=array_search($row['option_kind'],SNAPSHOT_OPTION_KINDS,true);
        $requirements[$row['requirement_key']][$field][]=snapshotProject($catalog[$row['course_id']],SNAPSHOT_OPTION_FIELDS,(int)$row['present_fields']);
    }
    $result=['courses'=>$courses,'requirements'=>array_values($requirements)];
    if ($admission!==null) $result['admissionTerm']=$admission;
    return $result;
}

function snapshotRead(PDO $pdo, int $studentId, int $programId, bool $lock=false): ?array {
    $suffix=$lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
    $q=$pdo->prepare('SELECT * FROM student_flowsheet_snapshots WHERE student_id=? AND program_id=?'.$suffix);
    $q->execute([$studentId,$programId]);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    if (!empty($row['normalized_at'])) return snapshotReadRows($pdo,$studentId,$programId,$row['admission_term']);
    // Read compatibility only. New snapshots never write a JSON document.
    $legacy=json_decode((string)($row['snapshot_json'] ?? ''),true,32,JSON_THROW_ON_ERROR);
    if (!is_array($legacy)) throw new UnexpectedValueException('Invalid legacy snapshot.');
    return $legacy;
}

/** Atomic and rerunnable; preserves the legacy document and initialization marker. */
function snapshotBackfill(PDO $pdo, int $studentId, int $programId): bool {
    $owns=!$pdo->inTransaction();
    if ($owns) $pdo->beginTransaction();
    else $pdo->exec('SAVEPOINT flowsheet_snapshot_backfill');
    try {
        $snapshot=snapshotRead($pdo,$studentId,$programId,true);
        if ($snapshot===null) throw new RuntimeException('Snapshot not found.');
        $q=$pdo->prepare('SELECT normalized_at FROM student_flowsheet_snapshots WHERE student_id=? AND program_id=?');
        $q->execute([$studentId,$programId]);
        $already=$q->fetchColumn();
        if ($already===null) {
            snapshotStoreRows($pdo,$studentId,$programId,$snapshot);
            if (snapshotRead($pdo,$studentId,$programId) != $snapshot) throw new RuntimeException('Snapshot verification failed.');
        }
        if ($owns) $pdo->commit();
        else $pdo->exec('RELEASE SAVEPOINT flowsheet_snapshot_backfill');
        return $already===null;
    } catch (Throwable $e) {
        if ($owns && $pdo->inTransaction()) $pdo->rollBack();
        elseif (!$owns && $pdo->inTransaction()) {
            $pdo->exec('ROLLBACK TO SAVEPOINT flowsheet_snapshot_backfill');
            $pdo->exec('RELEASE SAVEPOINT flowsheet_snapshot_backfill');
        }
        throw $e;
    }
}
