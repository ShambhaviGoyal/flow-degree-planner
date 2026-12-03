<?php
/** Bridge immutable CSV sources into the existing catalog and flowsheet editor. */
require_once __DIR__ . '/imported_catalog.php';
require_once __DIR__ . '/degree_programs.php';

class ImportedEditorConflict extends RuntimeException {}
function importedCourseCode(string $value): string {
    if (!preg_match('/^([A-Z]{2,4})\s*([0-9]{3}[A-Z]?)$/iD', trim($value), $match)) {
        throw new InvalidArgumentException('This imported entry is not a concrete catalog course.');
    }
    return strtoupper($match[1] . ' ' . $match[2]);
}
function importedExistingCourse(PDO $pdo, string $code): ?array {
    $query = $pdo->prepare("SELECT * FROM courses WHERE REPLACE(UPPER(TRIM(course_code)), ' ', '')=? ORDER BY course_id");
    $query->execute([str_replace(' ', '', $code)]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return $row ? formatProgramCourse($row) : null;
}
function importedCourseDefaults(array $row): array {
    // The source remains intact; the shared course editor has a 2,000-character description limit.
    return validateCourse([
        'courseCode' => importedCourseCode($row['course_code']),
        'title' => $row['title'], 'credits' => $row['credits'],
        'description' => $row['description'],
    ]);
}
function insertImportedCatalogCourse(PDO $pdo, array $data, int $userId): array {
    $query = $pdo->prepare('INSERT INTO courses (course_code,title,credits,professor,meeting_time,location,description,created_by) VALUES (?,?,?,?,?,?,?,?)');
    // Empty offering fields work with both nullable and older NOT NULL deployments.
    $query->execute([$data['courseCode'],$data['title'],$data['credits'],$data['professor'] ?? '',$data['meetingTime'] ?? '',$data['location'] ?? '',$data['description'],$userId]);
    return formatProgramCourse(['course_id'=>(int)$pdo->lastInsertId(),'course_code'=>$data['courseCode'],'title'=>$data['title'],'credits'=>$data['credits'],'professor'=>$data['professor'],'meeting_time'=>$data['meetingTime'],'location'=>$data['location'],'description'=>$data['description']]);
}
function pendingImportedCourses(PDO $pdo): array {
    $pending = [];
    foreach (listImportedDegreePrograms($pdo) as $program) {
        foreach (getImportedDegreeProgram($pdo, $program['key'])['courses'] as $row) {
            try { $code = importedCourseCode($row['course_code']); }
            catch (InvalidArgumentException $error) { continue; }
            if (isset($pending[$code]) || importedExistingCourse($pdo, $code)) continue;
            $pending[$code] = ['importKey'=>$program['key'],'sourceRowId'=>$row['id'],'courseCode'=>$code,'title'=>$row['title'],'credits'=>$row['credits'],'description'=>$row['description'],'sourceProgram'=>$program['name']];
        }
    }
    ksort($pending, SORT_NATURAL);
    return array_values($pending);
}
function saveImportedCourse(PDO $pdo, string $key, string $rowId, array $input, int $userId): array {
    $program = getImportedDegreeProgram($pdo, $key);
    $source = null;
    foreach ($program['courses'] as $row) if ($row['id'] === $rowId) $source = $row;
    if (!$source) throw new ImportedDegreeProgramNotFound('Imported course not found. Reload the course list.');
    $code = importedCourseCode($source['course_code']);
    if (($input['courseCode'] ?? '') !== $code) throw new InvalidArgumentException('Keep the imported Course ID when adding it to the catalog.');
    $data = validateCourse($input);
    $pdo->beginTransaction();
    try {
        if (importedExistingCourse($pdo, $code)) throw new ImportedEditorConflict('This course is already in the catalog. Reload Courses and edit its existing record.');
        $course = insertImportedCatalogCourse($pdo, $data, $userId);
        $pdo->commit();
        return $course;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) throw new ImportedEditorConflict('This course is already in the catalog. Reload Courses and edit its existing record.');
        throw $error;
    }
}
/** Existing builder JSON stores source identity, surviving subsequent advisor renames. */
function importedManagedProgramId(PDO $pdo, string $key): ?int {
    $query = $pdo->query('SELECT b.program_id,b.definition_json FROM degree_program_builder b JOIN degree_programs p ON p.program_id=b.program_id');
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $builder = json_decode($row['definition_json'], true);
        if (($builder['importSourceKey'] ?? null) === $key) return (int)$row['program_id'];
    }
    return null;
}
function importedPlacement(string $text): ?array {
    // Never guess a semester for OR choices, unspecified terms, or alternatives.
    if (!preg_match('/^([1-4])\s+(Fall|Spring)(?:\s*\([^)]*\))?$/iD', trim($text), $match)) return null;
    return ['yearNumber'=>(int)$match[1],'semester'=>ucfirst(strtolower($match[2]))];
}
function importedEditorDefinition(array $source, array $catalog): array {
    $courseIds=[]; $placements=[]; $groups=[];
    foreach ($source['courses'] as $row) {
        try { $code=importedCourseCode($row['course_code']); }
        catch (InvalidArgumentException $error) { continue; }
        if (!isset($catalog[$code])) continue;
        $id=$catalog[$code]['id'];
        $rule=$row['requirement_rule'];
        if (preg_match('/optional/i', $rule . ' ' . $row['program_category'])) continue;
        if (preg_match('/choose\s+(?:one|1)\b/i', $rule)) {
            $groupKey=$row['program_category'].'|'.$rule.'|'.$row['sample_plan_year_term'];
            $groups[$groupKey]['rows'][]=$row;
            $groups[$groupKey]['ids'][]=$id;
            continue;
        }
        // Unknown selection rules remain available in the catalog, not forced into the plan.
        if (!preg_match('/required|requirement/i', $rule)) continue;
        $courseIds[$id]=$id;
        $term=importedPlacement($row['sample_plan_year_term']);
        if ($term && !isset($placements['course-'.$id])) $placements['course-'.$id]=['itemId'=>'course-'.$id]+$term;
    }
    $requirements=[];
    foreach ($groups as $key=>$group) {
        $row=$group['rows'][0];$id='requirement-csv-'.substr(hash('sha256',$key),0,16);
        $credits=array_values(array_unique(array_map(fn($r)=>(float)$r['credits'],$group['rows'])));
        $r=['id'=>$id,'name'=>$row['program_category'],'description'=>$row['requirement_rule'].'; Suggested term: '.$row['sample_plan_year_term'],'courseIds'=>array_values(array_unique($group['ids'])),'excludedCourseIds'=>[]];
        if (count($credits)===1 && $credits[0]>0 && $credits[0]<=30) $r+=['creditMinimum'=>$credits[0],'creditMaximum'=>$credits[0]];
        $requirements[]=$r;
        $term=importedPlacement($row['sample_plan_year_term']);
        if ($term) $placements[$id]=['itemId'=>$id]+$term;
    }
    return ['courseIds'=>array_values($courseIds),'requirements'=>$requirements,'placements'=>array_values($placements)];
}
/** CSV and manual programs share the same name + degree + catalog-start-year identity. */
function importedProgramDetails(array $source): array {
    if (!preg_match('/^([12][0-9]{3})(?:-[12][0-9]{3})?$/D',$source['catalogYear'],$year)) throw new InvalidArgumentException('The imported catalog needs a four-digit starting year before it can be edited.');
    if (!preg_match('/^(.*?)\s+(BS|BA|MS|MA|PHD)$/iD',trim($source['name']),$degree) || trim($degree[1])==='') throw new InvalidArgumentException('The imported program needs a supported degree suffix (BS, BA, MS, MA, PhD).');
    $types=['BS'=>'Bachelor of Science','BA'=>'Bachelor of Arts','MS'=>'Master of Science','MA'=>'Master of Arts','PHD'=>'Doctor of Philosophy'];
    return ['name'=>trim($degree[1]),'degreeType'=>$types[strtoupper($degree[2])],'year'=>$year[1]];
}
function importedMatchingManagedProgram(PDO $pdo,array $model): ?int {
    $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
    $draftOnly=degreeProgramLifecycleEnabled($pdo) ? " AND status='draft'" : '';
    $q=$pdo->prepare('SELECT program_id FROM degree_programs WHERE LOWER(TRIM(program_name))=LOWER(?) AND LOWER(TRIM(degree_type))=LOWER(?) AND catalog_year=?'.$draftOnly.$lock);
    $q->execute([$model['name'],$model['degreeType'],$model['year']]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
    if (count($ids)>1) throw new ImportedEditorConflict('Several managed programs match this import. Resolve the duplicate program identities before editing.');
    return $ids ? (int)$ids[0] : null;
}
/** Attach identity only: preserve every existing requirement, placement, and layout row. */
function linkImportedProgram(PDO $pdo,int $id,string $key,string $name): void {
    $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
    $q=$pdo->prepare('SELECT definition_json FROM degree_program_builder WHERE program_id=?'.$lock);$q->execute([$id]);$json=$q->fetchColumn();
    $builder=$json===false?getProgramBuilder($pdo,$id):json_decode($json,true,32,JSON_THROW_ON_ERROR);
    if (isset($builder['importSourceKey'])) return;
    $builder['importSourceKey']=$key;$builder['importSourceName']=$name;
    if ($json===false) $pdo->prepare('INSERT INTO degree_program_builder(program_id,definition_json) VALUES (?,?)')->execute([$id,json_encode($builder,JSON_THROW_ON_ERROR)]);
    else $pdo->prepare('UPDATE degree_program_builder SET definition_json=? WHERE program_id=?')->execute([json_encode($builder,JSON_THROW_ON_ERROR),$id]);
}
function openImportedProgram(PDO $pdo, string $key, int $userId): int {
    // Normalize alternate encodings before persisting an identity.
    [$name,$year]=importedProgramIdentity($key);$key=importedProgramKey($name,$year);
    $source=getImportedDegreeProgram($pdo,$key);
    $details=importedProgramDetails($source);
    $pdo->beginTransaction();
    try {
        $existing=importedManagedProgramId($pdo,$key) ?? importedMatchingManagedProgram($pdo,$details);
        if ($existing !== null && degreeProgramLifecycleEnabled($pdo)) {
            $check=$pdo->prepare('SELECT status FROM degree_programs WHERE program_id=?');
            $check->execute([$existing]);
            if ($check->fetchColumn()!=='draft') throw new ImportedEditorConflict('This imported program is published. Duplicate it to a draft before editing.');
        }
        $catalog=[];
        foreach ($source['courses'] as $row) {
            try { $code=importedCourseCode($row['course_code']); }
            catch (InvalidArgumentException $error) { continue; }
            if (isset($catalog[$code])) continue;
            $catalog[$code]=importedExistingCourse($pdo,$code) ?? insertImportedCatalogCourse($pdo,importedCourseDefaults($row),$userId);
        }
        if (!$catalog) throw new InvalidArgumentException('No concrete courses were found in this imported program.');
        if ($existing!==null) {
            linkImportedProgram($pdo,$existing,$key,$source['name'].' · '.$source['catalogYear']);
            $pdo->commit(); return $existing;
        }
        $model=validateDegreeProgram($details+importedEditorDefinition($source,$catalog));
        $query=$pdo->prepare('INSERT INTO degree_programs (program_name,degree_type,catalog_year,created_by) VALUES (?,?,?,?)');
        $query->execute([$model['name'],$model['degreeType'],$model['year'],$userId]);$id=(int)$pdo->lastInsertId();
        $link=$pdo->prepare('INSERT INTO degree_program_courses (program_id,course_id) VALUES (?,?)');
        foreach ($model['courseIds'] as $courseId) $link->execute([$id,$courseId]);
        saveProgramBuilder($pdo,$id,['requirements'=>$model['requirements'],'placements'=>$model['placements'],'importSourceKey'=>$key,'importSourceName'=>$source['name'].' · '.$source['catalogYear']]);
        if (degreeProgramLifecycleEnabled($pdo)) {
            $json=json_encode(['courseIds'=>$model['courseIds'],'requirements'=>$model['requirements'],'placements'=>$model['placements']], JSON_THROW_ON_ERROR);
            $insert=$pdo->prepare('INSERT INTO degree_program_admission_versions(program_id,admission_term,definition_json) VALUES(?,?,?)');
            foreach (['Fall','Spring'] as $term) $insert->execute([$id,$term,$json]);
        }
        $pdo->commit();return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && ($error->errorInfo[1] ?? null)===1062) {
            $existing=importedManagedProgramId($pdo,$key);
            if ($existing!==null) return $existing;
            throw new ImportedEditorConflict('A catalog course or managed program changed while opening this import. Reload and try again; no existing work was replaced.');
        }
        throw $error;
    }
}
