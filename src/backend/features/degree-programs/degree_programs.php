<?php
require_once __DIR__.'/../validation/policy.php';
require_once __DIR__.'/../courses/course_catalog.php';
require_once __DIR__.'/program_builder.php';
require_once __DIR__.'/program_requisites.php';
// Preserve fractional credits even when the shared deployed catalog helper is older.
function formatProgramCourse(array $row): array {
    $course = formatCourse($row);
    $course['credits'] = (float)$row['credits'];
    return $course;
}
class DuplicateDegreeProgramException extends RuntimeException {}
class DegreeProgramNotFoundException extends RuntimeException {}
const DEGREE_TYPES = ['Bachelor of Science','Bachelor of Arts','Bachelor of Engineering','Master of Science','Master of Arts','Doctor of Philosophy'];
/** Older SQLite test fixtures have no lifecycle columns; production must run migration 025. */
function degreeProgramLifecycleEnabled(PDO $pdo): bool {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') return true;
    foreach ($pdo->query('PRAGMA table_info(degree_programs)')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        if ($column['name'] === 'status') return true;
    }
    return false;
}

function degreeProgramAccessStatus(array $session): ?int {
    if (!isset($session['user_id'])) return 401;
    return in_array($session['role'] ?? '', ['advisor','admin'], true) ? null : 403;
}
function degreeProgramId($value): int {
    if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]*$/', (string)$value)
        || filter_var($value, FILTER_VALIDATE_INT) === false) throw new InvalidArgumentException('Select a valid program or course ID.');
    return (int)$value;
}
function validateDegreeProgram(array $input, ?array $saved = null): array {
    $data = [];
    foreach (['name'=>150,'degreeType'=>50,'year'=>4] as $key=>$limit) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || mb_strlen($value) > $limit) throw new InvalidArgumentException("Invalid value for $key.");
        $data[$key] = trim(preg_replace('/\s+/', ' ', $value));
    }
    if ($data['name'] === '') throw new InvalidArgumentException('Program name is required.');
    if (!in_array($data['degreeType'], DEGREE_TYPES, true)) throw new InvalidArgumentException('Select a valid degree type.');
    if (!preg_match('/^[0-9]{4}$/', $data['year'])) throw new InvalidArgumentException('Enter a valid four-digit catalog year.');
    flowYear($data['year'], 'Catalog year', $saved['year'] ?? null);
    $ids = $input['courseIds'] ?? [];
    if (!is_array($ids) || !array_is_list($ids) || count($ids) > 200) throw new InvalidArgumentException('Select no more than 200 courses.');
    $data['courseIds'] = array_values(array_unique(array_map('degreeProgramId', $ids)));
    if (array_key_exists('requirements', $input) || array_key_exists('placements', $input))
        $data += validateProgramBuilder($input, $data['courseIds']);
    return $data;
}
function getDegreeProgram(PDO $pdo, int $id): array {
    $query = $pdo->prepare('SELECT * FROM degree_programs WHERE program_id = ?');
    $query->execute([$id]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new DegreeProgramNotFoundException('Degree program not found.');
    $query = $pdo->prepare('SELECT c.* FROM courses c JOIN degree_program_courses pc ON pc.course_id=c.course_id WHERE pc.program_id=? ORDER BY c.course_code');
    $query->execute([$id]);
    $courses = array_map('formatProgramCourse',$query->fetchAll(PDO::FETCH_ASSOC));
    $builder = getProgramBuilder($pdo,$id);
    $known = array_fill_keys(array_merge(array_map(fn($c)=>'course-'.$c['id'],$courses),array_column($builder['requirements'],'id')),true);
    // Stored JSON can outlive a deleted catalog course or a removed requirement.
    $builder['placements'] = array_values(array_filter($builder['placements'],fn($p)=>isset($known[$p['itemId'] ?? ''])));
    return ['id'=>(int)$row['program_id'],'name'=>$row['program_name'],'degreeType'=>$row['degree_type'],
        'year'=>(string)$row['catalog_year'],'status'=>$row['status'] ?? 'published', 'courses'=>$courses] + $builder;
}
function listDegreePrograms(PDO $pdo): array {
    $rows = $pdo->query('SELECT * FROM degree_programs ORDER BY program_name, catalog_year DESC')->fetchAll(PDO::FETCH_ASSOC);
    // Provenance belongs to the shared program, not the disposable CSV staging table.
    $sources=[];
    try {
        foreach ($pdo->query('SELECT program_id,definition_json FROM degree_program_builder')->fetchAll(PDO::FETCH_ASSOC) as $definition) {
            $builder=json_decode($definition['definition_json'],true);
            if (is_array($builder) && is_string($builder['importSourceKey'] ?? null) && trim($builder['importSourceKey'])!=='')
                $sources[(int)$definition['program_id']]=is_string($builder['importSourceName'] ?? null) ? $builder['importSourceName'] : '';
        }
    } catch (PDOException $error) {
        if (!programBuilderMissingTable($error)) throw $error;
    }
    return array_map(fn($row)=>['id'=>(int)$row['program_id'],'name'=>$row['program_name'],'degreeType'=>$row['degree_type'],'year'=>(string)$row['catalog_year'],
        'status'=>$row['status'] ?? 'published', 'source'=>array_key_exists((int)$row['program_id'],$sources)?'csv':'manual',
        'importSourceName'=>$sources[(int)$row['program_id']]??''],$rows);
}
/** Saves details and the selected course set atomically. Existing course records are never modified. */
function saveDegreeProgram(PDO $pdo, array $input, int $userId, ?int $id = null): array {
    $pdo->beginTransaction();
    try {
        if ($id !== null) {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $query = $pdo->prepare('SELECT * FROM degree_programs WHERE program_id=?'.$lock);
            $query->execute([$id]);
            $existing = $query->fetch(PDO::FETCH_ASSOC);
            if (!$existing) throw new DegreeProgramNotFoundException('Degree program not found.');
            if (degreeProgramLifecycleEnabled($pdo) && $existing['status'] !== 'draft')
                throw new DegreeProgramInUseException('Published programs cannot be edited. Duplicate to create a draft.');
        }
        $data = validateDegreeProgram($input, isset($existing) ? ['year'=>(string)$existing['catalog_year']] : null);
        // Legacy tests retain the prior uniqueness semantics. After migration, drafts may coexist.
        if (!degreeProgramLifecycleEnabled($pdo)) {
            $query = $pdo->prepare('SELECT program_id FROM degree_programs WHERE LOWER(program_name)=LOWER(?) AND degree_type=? AND catalog_year=? AND program_id<>?');
            $query->execute([$data['name'],$data['degreeType'],$data['year'],$id ?? 0]);
            if ($query->fetchColumn() !== false) throw new DuplicateDegreeProgramException('This degree program already exists.');
        }
        $existingBuilder = $id === null ? ['requirements'=>[], 'placements'=>[]] : getProgramBuilder($pdo,$id);
        $builder = isset($data['requirements']) ? ['requirements'=>$data['requirements'],'placements'=>$data['placements']] + array_intersect_key($existingBuilder, array_flip(['importSourceKey','importSourceName'])) : $existingBuilder;
        $builder['placements'] = array_values(array_filter($builder['placements'], fn($p)=>!str_starts_with($p['itemId'],'course-') || in_array((int)substr($p['itemId'],7),$data['courseIds'],true)));
        $checkIds = $data['courseIds'];
        foreach ($builder['requirements'] as $requirement) $checkIds = array_merge($checkIds,$requirement['courseIds'],$requirement['excludedCourseIds']);
        foreach (array_unique($checkIds) as $courseId) {
            $query = $pdo->prepare('SELECT course_id FROM courses WHERE course_id=?');
            $query->execute([$courseId]);
            if ($query->fetchColumn() === false) throw new InvalidArgumentException('One or more selected courses are no longer in the catalog.');
        }
        if ($id === null) {
            $query = $pdo->prepare('INSERT INTO degree_programs (program_name,degree_type,catalog_year,created_by) VALUES (?,?,?,?)');
            $query->execute([$data['name'],$data['degreeType'],$data['year'],$userId]);
            $id = (int)$pdo->lastInsertId();
        } else {
            $query = $pdo->prepare('UPDATE degree_programs SET program_name=?,degree_type=?,catalog_year=? WHERE program_id=?');
            $query->execute([$data['name'],$data['degreeType'],$data['year'],$id]);
        }
        $pdo->prepare('DELETE FROM degree_program_courses WHERE program_id=?')->execute([$id]);
        $query = $pdo->prepare('INSERT INTO degree_program_courses (program_id,course_id) VALUES (?,?)');
        foreach ($data['courseIds'] as $courseId) $query->execute([$id,$courseId]);
        if (isset($data['requirements']) || $existingBuilder['requirements'] || $existingBuilder['placements']) saveProgramBuilder($pdo,$id,$builder);
        if (degreeProgramLifecycleEnabled($pdo)) {
            // The editor currently edits the Fall admission template. Do not overwrite Spring customizations.
            $definition = ['courseIds'=>$data['courseIds'],'requirements'=>$builder['requirements'],'placements'=>$builder['placements']];
            $json = json_encode($definition, JSON_THROW_ON_ERROR);
            $sql = $pdo->prepare('DELETE FROM degree_program_admission_versions WHERE program_id=? AND admission_term=?');
            $sql->execute([$id,'Fall']);
            $sql = $pdo->prepare('INSERT INTO degree_program_admission_versions(program_id,admission_term,definition_json) VALUES(?,?,?)');
            $sql->execute([$id,'Fall',$json]);
            $sql = $pdo->prepare('SELECT COUNT(*) FROM degree_program_admission_versions WHERE program_id=? AND admission_term=?');
            $sql->execute([$id,'Spring']);
            if (!(int)$sql->fetchColumn()) {
                $sql = $pdo->prepare('INSERT INTO degree_program_admission_versions(program_id,admission_term,definition_json) VALUES(?,?,?)');
                $sql->execute([$id,'Spring',$json]);
            }
        }
        $program = getDegreeProgram($pdo,$id);
        $program['requisiteReport'] = programRequisiteReport($pdo,$program);
        $pdo->commit();
        return $program;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) throw new DuplicateDegreeProgramException('This degree program already exists.');
        throw $error;
    }
}


class DegreeProgramInUseException extends RuntimeException {}
/** Delete a template and its cascading links, never shared courses or personal plans. */
function deleteDegreeProgram(PDO $pdo, int $id): void {
    $pdo->beginTransaction();
    try {
        $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
        $q=$pdo->prepare('SELECT program_id FROM degree_programs WHERE program_id=?'.$lock);
        $q->execute([$id]);
        if ($q->fetchColumn()===false) throw new DegreeProgramNotFoundException('Degree program not found.');
        if (degreeProgramLifecycleEnabled($pdo)) {
            $q=$pdo->prepare('SELECT status FROM degree_programs WHERE program_id=?');
            $q->execute([$id]);
            if ($q->fetchColumn()!=='draft') throw new DegreeProgramInUseException('Published programs cannot be deleted.');
        }
        try {
            $q=$pdo->prepare('SELECT 1 FROM student_flowsheet_snapshots WHERE program_id=? LIMIT 1');
            $q->execute([$id]);
            if ($q->fetchColumn()!==false) throw new DegreeProgramInUseException('This program already has student flowsheets and cannot be deleted.');
        } catch(PDOException $error) {
            if (!programBuilderMissingTable($error)) throw $error;
        }
        $pdo->prepare('DELETE FROM degree_programs WHERE program_id=?')->execute([$id]);
        $pdo->commit();
    } catch(Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
