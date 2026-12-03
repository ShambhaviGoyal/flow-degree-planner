<?php
/**
 * Admission cohort definitions: Fall/Spring refer to entry terms,
 * NOT to the semester field in a flowsheet placement.
 */
function validateAdmissionTerm($term): string {
    if (!is_string($term) || !in_array($term, ['Fall', 'Spring'], true)) {
        throw new InvalidArgumentException('Admission term must be Fall or Spring.');
    }
    return $term;
}
function validateAdmissionDefinition(array $definition): array {
    if (!isset($definition['courseIds']) || !is_array($definition['courseIds'])
        || !array_is_list($definition['courseIds']) || count($definition['courseIds']) > 200) {
        throw new InvalidArgumentException('Select no more than 200 courses.');
    }
    $courseIds = array_values(array_unique(array_map('degreeProgramId', $definition['courseIds'])));
    $builder = validateProgramBuilder($definition, $courseIds);
    return ['courseIds' => $courseIds] + $builder;
}
function saveAdmissionVersion(PDO $pdo, int $programId, string $term, array $definition): array {
    $term = validateAdmissionTerm($term);
    $validated = validateAdmissionDefinition($definition);
    $pdo->beginTransaction();
    try {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $query = $pdo->prepare('SELECT status FROM degree_programs WHERE program_id=?'.$lock);
        $query->execute([$programId]);
        $status = $query->fetchColumn();
        if ($status === false) throw new DegreeProgramNotFoundException('Degree program not found.');
        if ($status !== 'draft') throw new DegreeProgramInUseException('Published programs cannot be edited.');
        $all = $validated['courseIds'];
        foreach ($validated['requirements'] as $r) {
            $all = array_merge($all, $r['courseIds'], $r['excludedCourseIds']);
        }
        $check = $pdo->prepare('SELECT course_id FROM courses WHERE course_id=?');
        foreach (array_unique($all) as $id) {
            $check->execute([$id]);
            if ($check->fetchColumn() === false) {
                throw new InvalidArgumentException('Course not found in catalog.');
            }
        }
        $json = json_encode($validated, JSON_THROW_ON_ERROR);
        $q = $pdo->prepare('DELETE FROM degree_program_admission_versions WHERE program_id=? AND admission_term=?');
        $q->execute([$programId, $term]);
        $q = $pdo->prepare('INSERT INTO degree_program_admission_versions(program_id,admission_term,definition_json) VALUES(?,?,?)');
        $q->execute([$programId, $term, $json]);
        if ($term === 'Fall') {
            // The legacy program tables are a Fall projection until student flow is cohort-aware.
            $pdo->prepare('DELETE FROM degree_program_course_layout WHERE program_id=?')->execute([$programId]);
            $pdo->prepare('DELETE FROM degree_program_courses WHERE program_id=?')->execute([$programId]);
            $link=$pdo->prepare('INSERT INTO degree_program_courses(program_id,course_id) VALUES(?,?)');
            foreach ($validated['courseIds'] as $courseId) $link->execute([$programId,$courseId]);
            $previous=getProgramBuilder($pdo,$programId);
            saveProgramBuilder($pdo,$programId,['requirements'=>$validated['requirements'],'placements'=>$validated['placements']]
                + array_intersect_key($previous,array_flip(['importSourceKey','importSourceName'])));
        }
        $pdo->commit();
        return $validated;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
function getAdmissionVersions(PDO $pdo, int $programId): array {
    $q = $pdo->prepare('SELECT admission_term,definition_json FROM degree_program_admission_versions WHERE program_id=?');
    $q->execute([$programId]);
    $result = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $definition = json_decode($row['definition_json'], true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($definition)) throw new UnexpectedValueException('Invalid saved admission definition.');
        // Legacy builder JSON did not include the directly selected courses.
        if (!isset($definition['courseIds'])) {
            $courses=$pdo->prepare('SELECT course_id FROM degree_program_courses WHERE program_id=?');
            $courses->execute([$programId]);
            $definition['courseIds']=array_map('intval',$courses->fetchAll(PDO::FETCH_COLUMN));
        }
        $result[$row['admission_term']] = $definition;
    }
    return $result;
}
