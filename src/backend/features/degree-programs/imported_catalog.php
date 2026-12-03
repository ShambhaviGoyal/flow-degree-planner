<?php
/** Read existing CSV import tables without changing them or managed degree programs. */
const IMPORTED_CATALOG_COLUMNS = ['course_code','component','title','credits','program_category','requirement_rule','sample_plan_year_term','description','prerequisites_summary','corequisites_concurrent_required','completed_or_concurrent_requirements','requisites_verbatim','grading','typically_offered','minimum_grade_for_accounting_program','program_course_notes','other_catalog_notes','catalog_year','program','program_admission_and_progression','program_credit_notes','course_source_url','program_source_url','retrieved_date'];
class ImportedDegreeProgramNotFound extends RuntimeException {}
function importedCatalogIdentifier(string $name): string {return '`'.str_replace('`','``',$name).'`';}
/** Identifiers originate only from the current database's schema, never request input. */
function importedCatalogTables(PDO $pdo): array {
    $tables=[];
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') {
        $rows=$pdo->query('SELECT TABLE_NAME AS table_name,COLUMN_NAME AS column_name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as $row)$tables[$row['table_name']][strtolower($row['column_name'])]=$row['column_name'];
    } else {
        $names=$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        foreach($names as $name)foreach($pdo->query('PRAGMA table_info('.importedCatalogIdentifier($name).')')->fetchAll(PDO::FETCH_ASSOC) as $row)$tables[$name][strtolower($row['name'])]=$row['name'];
    }
    return array_filter($tables,fn($columns)=>!array_diff(['course_code','title','credits','program','catalog_year'],array_keys($columns)));
}
function importedProgramKey(string $program,string $year): string {
    return rtrim(strtr(base64_encode(json_encode([mb_strtolower(trim($program)),trim($year)],JSON_THROW_ON_ERROR)),'+/','-_'),'=');
}
function importedProgramIdentity($key): array {
    if(!is_string($key)||strlen($key)>1500||!preg_match('/^[A-Za-z0-9_-]+$/D',$key))throw new InvalidArgumentException('Select a valid imported degree program.');
    try{$parts=json_decode(base64_decode(strtr($key,'-_','+/'),true)?:'',true,4,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new InvalidArgumentException('Select a valid imported degree program.');}
    if(!is_array($parts)||!array_is_list($parts)||count($parts)!==2||!is_string($parts[0])||!is_string($parts[1])||trim($parts[0])===''||mb_strlen($parts[0])>255||mb_strlen($parts[1])>30||str_contains(implode('',$parts),"\0"))throw new InvalidArgumentException('Select a valid imported degree program.');
    return $parts;
}
function importedCatalogUrl(string $value): string {
    $value=trim($value);
    return filter_var($value,FILTER_VALIDATE_URL)&&strtolower(parse_url($value,PHP_URL_SCHEME)??'')==='https'?$value:'';
}
function listImportedDegreePrograms(PDO $pdo): array {
    $programs=[];$codes=[];
    foreach(importedCatalogTables($pdo) as $table=>$columns) {
        $select=[];foreach(['program','catalog_year','course_code'] as $column)$select[]=importedCatalogIdentifier($columns[$column]).' AS '.importedCatalogIdentifier($column);
        $rows=$pdo->query('SELECT DISTINCT '.implode(',',$select).' FROM '.importedCatalogIdentifier($table))->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as $row) {
            $name=trim((string)$row['program']);$year=trim((string)$row['catalog_year']);if($name===''||$year==='')continue;
            $key=importedProgramKey($name,$year);
            $programs[$key]??=['key'=>$key,'name'=>$name,'catalogYear'=>$year,'courseCount'=>0];
            $code=strtoupper(trim((string)$row['course_code']));
            if(preg_match('/^[A-Z]{2,5}\s*[0-9]{3}[A-Z]?$/D',$code))$codes[$key][preg_replace('/\s+/','',$code)]=true;
        }
    }
    foreach($programs as $key=>&$program)$program['courseCount']=count($codes[$key]??[]);unset($program);
    $result=array_values($programs);usort($result,fn($a,$b)=>strcasecmp($a['name'],$b['name'])?:strcmp($b['catalogYear'],$a['catalogYear']));return $result;
}
/** Shared catalog details override source text everywhere an imported course is displayed. */
function importedSharedCatalog(PDO $pdo): array {
    try {
        $rows=$pdo->query('SELECT course_id,course_code,title,credits,description,professor,meeting_time,location FROM courses')->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null)===1146 || str_contains($error->getMessage(),'no such table:')) return [];
        throw $error;
    }
    $catalog=[];
    foreach ($rows as $row) $catalog[strtoupper(preg_replace('/\s+/','',trim((string)$row['course_code'])))]= $row;
    return $catalog;
}
function importedCurrentCourse(array $row,array $catalog): array {
    $code=strtoupper(preg_replace('/\s+/','',trim($row['course_code'])));
    if (!isset($catalog[$code])) return $row;
    $shared=$catalog[$code];
    $row['source']=$row;
    $row['sharedCourseId']=(int)$shared['course_id'];
    // An intentionally cleared shared description must stay cleared.
    foreach (['title','credits','description','professor','meeting_time','location'] as $field) $row[$field]=(string)($shared[$field] ?? '');
    return $row;
}
function getImportedDegreeProgram(PDO $pdo,$key): array {
    [$program,$year]=importedProgramIdentity($key);$rows=[];$programName='';$catalog=importedSharedCatalog($pdo);
    foreach(importedCatalogTables($pdo) as $table=>$columns) {
        $select=[];foreach(IMPORTED_CATALOG_COLUMNS as $column)if(isset($columns[$column]))$select[]=importedCatalogIdentifier($columns[$column]).' AS '.importedCatalogIdentifier($column);
        $q=$pdo->prepare('SELECT '.implode(',',$select).' FROM '.importedCatalogIdentifier($table).' WHERE LOWER(TRIM('.importedCatalogIdentifier($columns['program']).'))=LOWER(?) AND TRIM('.importedCatalogIdentifier($columns['catalog_year']).')=?');
        $q->execute([$program,$year]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $raw) {
            $row=[];foreach(IMPORTED_CATALOG_COLUMNS as $column)$row[$column]=trim((string)($raw[$column]??''));
            $programName=$programName?:$row['program'];
            foreach(['course_source_url','program_source_url'] as $field)$row[$field]=importedCatalogUrl($row[$field]);
            $signature=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));$row['id']=$signature;
            $rows[$signature]=importedCurrentCourse($row,$catalog);
        }
    }
    if(!$rows)throw new ImportedDegreeProgramNotFound('Imported degree program not found.');
    $notes=[];foreach(['program_admission_and_progression','program_credit_notes','program_source_url','retrieved_date'] as $field)$notes[$field]=array_values(array_unique(array_filter(array_column($rows,$field),fn($value)=>$value!=='')));
    $courses=array_values($rows);usort($courses,fn($a,$b)=>strnatcasecmp($a['course_code'],$b['course_code'])?:strcmp($a['program_category'],$b['program_category']));
    $named=[];foreach($courses as $course)if(preg_match('/^[A-Z]{2,5}\s*[0-9]{3}[A-Z]?$/iD',$course['course_code']))$named[preg_replace('/\s+/','',strtoupper($course['course_code']))]=true;
    return ['key'=>importedProgramKey($program,$year),'name'=>$programName,'catalogYear'=>$year,'courseCount'=>count($named),'courses'=>$courses,'programNotes'=>$notes];
}
