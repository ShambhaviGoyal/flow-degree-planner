<?php
/** Publish/duplicate operations against the migrated program schema. Requires degree_programs.php. */
require_once __DIR__.'/admission_versions.php';

function duplicatePublishedProgram(PDO $pdo, int $id, int $targetYear, int $userId): array {
    flowYear($targetYear, 'Target year');
    if ($targetYear < 1900 || $targetYear > 9999) throw new InvalidArgumentException('Choose a valid four-digit target year.');
    $pdo->beginTransaction();
    try {
        $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $q=$pdo->prepare('SELECT * FROM degree_programs WHERE program_id=?'.$lock);
        $q->execute([$id]);$source=$q->fetch(PDO::FETCH_ASSOC);
        if (!$source) throw new DegreeProgramNotFoundException('Degree program not found.');
        if ($source['status']!=='published') throw new DegreeProgramInUseException('Only published programs may be duplicated.');
        $q=$pdo->prepare('INSERT INTO degree_programs(program_name,degree_type,catalog_year,created_by,status) VALUES(?,?,?,?,?)');
        $q->execute([$source['program_name'],$source['degree_type'],$targetYear,$userId,'draft']);
        $newId=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO degree_program_courses(program_id,course_id) SELECT ?,course_id FROM degree_program_courses WHERE program_id=?');
        $q->execute([$newId,$id]);
        $builder=getProgramBuilder($pdo,$id);
        $sourceRow=$pdo->prepare('SELECT definition_json FROM degree_program_builder WHERE program_id=?');
        $sourceRow->execute([$id]);
        if ($sourceRow->fetchColumn()!==false || $builder['placements'] || $builder['requirements']) saveProgramBuilder($pdo,$newId,$builder);
        $rows=$pdo->prepare('SELECT admission_term,definition_json FROM degree_program_admission_versions WHERE program_id=?');
        $rows->execute([$id]);
        $insert=$pdo->prepare('INSERT INTO degree_program_admission_versions(program_id,admission_term,definition_json) VALUES(?,?,?)');
        $found=[];
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $found[$r['admission_term']]=true;
            $insert->execute([$newId,$r['admission_term'],$r['definition_json']]);
        }
        // Backward compatibility for a legacy published program created before cohort migration.
        $courseIds=$pdo->prepare('SELECT course_id FROM degree_program_courses WHERE program_id=?');
        $courseIds->execute([$id]);
        $default=json_encode(['courseIds'=>array_map('intval',$courseIds->fetchAll(PDO::FETCH_COLUMN)), 'requirements'=>$builder['requirements'],'placements'=>$builder['placements']],JSON_THROW_ON_ERROR);
        foreach (['Fall','Spring'] as $term) if (!isset($found[$term])) $insert->execute([$newId,$term,$default]);
        $new=getDegreeProgram($pdo,$newId);
        $pdo->commit();return $new;
    } catch(Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function publishDraftProgram(PDO $pdo, int $id): array {
    $pdo->beginTransaction();
    try {
        $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $q=$pdo->prepare('SELECT status FROM degree_programs WHERE program_id=?'.$lock);
        $q->execute([$id]);$status=$q->fetchColumn();
        if ($status===false) throw new DegreeProgramNotFoundException('Degree program not found.');
        if ($status!=='draft') throw new DegreeProgramInUseException('This program has already been published.');
        $versions=getAdmissionVersions($pdo,$id);
        foreach (['Fall','Spring'] as $term) {
            if (!isset($versions[$term])) throw new InvalidArgumentException("Provide $term admission requirements before publishing.");
            $validated=validateAdmissionDefinition($versions[$term]);
            if (!$validated['courseIds'] && !$validated['requirements']) throw new InvalidArgumentException("$term admission requirements cannot be empty.");
            $ids=$validated['courseIds'];
            foreach ($validated['requirements'] as $r) $ids=array_merge($ids,$r['courseIds'],$r['excludedCourseIds']);
            $check=$pdo->prepare('SELECT course_id FROM courses WHERE course_id=?');
            foreach (array_unique($ids) as $courseId) {
                $check->execute([$courseId]);
                if ($check->fetchColumn()===false) throw new InvalidArgumentException("$term admission references a missing course.");
            }
        }
        // Generated unique key on published_catalog_year resolves concurrent publishing races.
        $q=$pdo->prepare("UPDATE degree_programs SET status='published',published_at=CURRENT_TIMESTAMP WHERE program_id=? AND status='draft'");
        $q->execute([$id]);
        if ($q->rowCount()!==1) throw new DegreeProgramInUseException('This draft was changed while publishing.');
        $program=getDegreeProgram($pdo,$id);$pdo->commit();return $program;
    } catch(Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && ($error->errorInfo[1]??null)===1062)
            throw new DuplicateDegreeProgramException('A published program already exists for this major, degree and year.');
        throw $error;
    }
}
