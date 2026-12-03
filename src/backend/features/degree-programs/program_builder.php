<?php
/** Validate a bounded, explicit definition. Exclusions override all inclusions. */
function validateProgramBuilder(array $input, array $courseIds): array {
    $requirements = $input['requirements'] ?? [];
    $placements = $input['placements'] ?? [];
    foreach ([$requirements, $placements] as $list) {
        if (!is_array($list) || !array_is_list($list) || count($list) > 200)
            throw new InvalidArgumentException('Use no more than 200 requirements or placements.');
    }
    $known = array_fill_keys(array_map(fn($id) => 'course-'.$id, $courseIds), true);
    $result = [];
    foreach ($requirements as $r) {
        if (!is_array($r)) throw new InvalidArgumentException('Invalid requirement.');
        $id = $r['id'] ?? '';
        $name = $r['name'] ?? '';
        $description = $r['description'] ?? '';
        if (!is_string($id) || !preg_match('/^requirement-[a-zA-Z0-9-]{1,80}$/', $id) || isset($known[$id]))
            throw new InvalidArgumentException('Requirement IDs must be unique.');
        if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 150 || !is_string($description) || mb_strlen($description) > 5000)
            throw new InvalidArgumentException('Give each requirement a name (150 characters or fewer) and a description of 5000 characters or fewer.');
        $lists = [];
        foreach (['courseIds', 'excludedCourseIds'] as $key) {
            $ids = $r[$key] ?? [];
            if (!is_array($ids) || !array_is_list($ids) || count($ids) > 1000)
                throw new InvalidArgumentException('Select no more than 1000 courses per requirement.');
            $lists[$key] = array_values(array_unique(array_map('degreeProgramId', $ids)));
        }
        if (!empty($r["includedRules"])) throw new InvalidArgumentException("Select specific included courses instead of subject or level rules.");
        if (!$lists["courseIds"] || !array_diff($lists["courseIds"], $lists["excludedCourseIds"]))
            throw new InvalidArgumentException("Include at least one course that is not excluded.");
        $creditRange = [];
        if (($r['creditMinimum'] ?? null) !== null || ($r['creditMaximum'] ?? null) !== null) {
            foreach (['creditMinimum','creditMaximum'] as $key) {
                $value = $r[$key] ?? null;
                if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value) || $value < 0 || $value > 30 || floor($value*2) != $value*2)
                    throw new InvalidArgumentException('Use credit bounds between 0 and 30 in half-credit increments.');
                $creditRange[$key] = $value;
            }
            if ($creditRange['creditMinimum'] > $creditRange['creditMaximum']) throw new InvalidArgumentException('Minimum planned credits cannot exceed maximum planned credits.');
        }
        $known[$id] = true;
        $result[] = ['id'=>$id,'name'=>trim($name),'description'=>trim($description)] + $lists + $creditRange;
    }
    $seen = [];
    foreach ($placements as $placement) {
        if (!is_array($placement)) throw new InvalidArgumentException('Invalid semester placement.');
        $itemId = $placement['itemId'] ?? '';
        if (!is_string($itemId) || !isset($known[$itemId]))
            throw new InvalidArgumentException('Semester placement '.(is_string($itemId) ? $itemId : '(invalid ID)').' refers to a course or requirement no longer in this program. Reload the editor to clear stale placements.');
        if (isset($seen[$itemId]))
            throw new InvalidArgumentException('Place each course or requirement in only one semester. Duplicate placement: '.$itemId.'.');
        if (!is_int($placement['yearNumber'] ?? null) || $placement['yearNumber'] < 1 || $placement['yearNumber'] > 4 || !in_array($placement['semester'] ?? '', ['Fall','Spring'], true))
            throw new InvalidArgumentException('Choose Fall or Spring in years 1 through 4.');
        $seen[$itemId] = true;
    }
    return ['requirements'=>$result,'placements'=>array_map(fn($p)=>array_intersect_key($p,array_flip(['itemId','yearNumber','semester'])), $placements)];
}

function programBuilderMissingTable(PDOException $error): bool {
    return in_array($error->errorInfo[1] ?? null, [1146], true) || str_contains($error->getMessage(), 'no such table:');
}

function getProgramBuilder(PDO $pdo, int $id): array {
    try {
        $query = $pdo->prepare('SELECT definition_json FROM degree_program_builder WHERE program_id=?');
        $query->execute([$id]);
        $json = $query->fetchColumn();
        if ($json !== false) {
            $builder = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            return normalizeStoredProgramBuilder($pdo, $builder);
        }
    } catch (PDOException $error) {
        if (!programBuilderMissingTable($error)) throw $error;
    }
    $placements = [];
    try {
        $query = $pdo->prepare('SELECT course_id,year_number,semester FROM degree_program_course_layout WHERE program_id=?');
        $query->execute([$id]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) $placements[] = ['itemId'=>'course-'.$row['course_id'],'yearNumber'=>(int)$row['year_number'],'semester'=>$row['semester']];
    } catch (PDOException $error) {
        if (!programBuilderMissingTable($error)) throw $error;
    }
    return ['requirements'=>[], 'placements'=>$placements];
}

function saveProgramBuilder(PDO $pdo, int $id, array $builder): void {
    $pdo->prepare('DELETE FROM degree_program_builder WHERE program_id=?')->execute([$id]);
    $pdo->prepare('INSERT INTO degree_program_builder (program_id,definition_json) VALUES (?,?)')->execute([$id,json_encode($builder, JSON_THROW_ON_ERROR)]);
    // Keep the existing student flowsheet's concrete-course layout in sync.
    $pdo->prepare('DELETE FROM degree_program_course_layout WHERE program_id=?')->execute([$id]);
    $insert = $pdo->prepare('INSERT INTO degree_program_course_layout (program_id,course_id,year_number,semester) VALUES (?,?,?,?)');
    foreach ($builder['placements'] as $p) {
        if (str_starts_with($p['itemId'], 'course-')) $insert->execute([$id,(int)substr($p['itemId'],7),$p['yearNumber'],$p['semester']]);
    }
}

/** Resolve the saved inclusion rules against the current catalog for student views. */
function programRequirementGroups(PDO $pdo, array $program): array {
    if (!$program['requirements']) return [];
    $catalog = array_map('formatProgramCourse', $pdo->query('SELECT * FROM courses ORDER BY course_code')->fetchAll(PDO::FETCH_ASSOC));
    return array_map(function($r) use ($catalog,$program) {
        $eligible = array_values(array_filter($catalog, function($c) use ($r) {
            if (in_array($c['id'],$r['excludedCourseIds'],true)) return false;
            if (in_array($c['id'],$r['courseIds'],true)) return true;
            return false;
        }));
        $placement = null;
        foreach ($program['placements'] as $p) if ($p['itemId']===$r['id']) $placement=$p;
        return ['id'=>$r['id'],'requirementName'=>$r['name'],'description'=>$r['description'],'credits'=>null,'creditMinimum'=>$r['creditMinimum'] ?? null,'creditMaximum'=>$r['creditMaximum'] ?? null,'status'=>'required',
            'includedSpecificCourses'=>array_values(array_filter($catalog,fn($c)=>in_array($c['id'],$r['courseIds'],true))),
            'excludedCourses'=>array_values(array_filter($catalog,fn($c)=>in_array($c['id'],$r['excludedCourseIds'],true))),
            'eligibleCourses'=>$eligible,'yearNumber'=>$placement['yearNumber'] ?? null,'semester'=>$placement['semester'] ?? null];
    },$program['requirements']);
}

/** Expand previously saved wildcard rules into explicit selections without modifying the database on read. */
function normalizeStoredProgramBuilder(PDO $pdo, array $builder): array {
    $catalog = null;
    foreach ($builder["requirements"] as &$requirement) {
        if (!empty($requirement["includedRules"])) {
            $catalog ??= array_map("formatProgramCourse", $pdo->query("SELECT * FROM courses")->fetchAll(PDO::FETCH_ASSOC));
            foreach ($catalog as $course) {
                if (!preg_match("/^([A-Z]+)\\s*(\\d+)/i", $course["courseCode"], $match)) continue;
                foreach ($requirement["includedRules"] as $rule) {
                    if ($rule["subject"] === strtoupper($match[1]) && in_array((int)(floor((int)$match[2]/100)*100), $rule["levels"], true)) $requirement["courseIds"][] = $course["id"];
                }
            }
            $requirement["courseIds"] = array_values(array_unique($requirement["courseIds"]));
        }
        unset($requirement["credits"], $requirement["includedRules"]);
    }
    return $builder;
}
