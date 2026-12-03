<?php
declare(strict_types=1);

require_once __DIR__.'/snapshot_storage.php';
require_once __DIR__.'/../validation/policy.php';

/** Freeze once per student/program. The header and child rows commit together. */
function v5Snapshot(PDO $pdo, int $studentId, int $programId, array $live): array {
    $owns = !$pdo->inTransaction();
    if ($owns) $pdo->beginTransaction();
    else $pdo->exec('SAVEPOINT flowsheet_snapshot_create');
    try {
        $existing=snapshotRead($pdo,$studentId,$programId,true);
        if ($existing===null) {
            snapshotRows($live);
            $sql=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'
                ? 'INSERT INTO student_flowsheet_snapshots(student_id,program_id,snapshot_json) VALUES(?,?,NULL) ON CONFLICT(student_id,program_id) DO NOTHING'
                : 'INSERT INTO student_flowsheet_snapshots(student_id,program_id,snapshot_json) VALUES(?,?,NULL) ON DUPLICATE KEY UPDATE student_id=student_flowsheet_snapshots.student_id';
            $q=$pdo->prepare($sql);
            $q->execute([$studentId,$programId]);
            // A concurrent insert may have won. Recheck its complete committed state.
            $q=$pdo->prepare('SELECT normalized_at,snapshot_json FROM student_flowsheet_snapshots WHERE student_id=? AND program_id=?'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : ''));
            $q->execute([$studentId,$programId]);
            $header=$q->fetch(PDO::FETCH_ASSOC);
            if (!$header) throw new RuntimeException('Could not create student snapshot.');
            if ($header['normalized_at']===null && $header['snapshot_json']===null) snapshotStoreRows($pdo,$studentId,$programId,$live);
            $existing=snapshotRead($pdo,$studentId,$programId);
            if ($header['normalized_at']===null && $header['snapshot_json']===null && $existing != $live) throw new RuntimeException('Snapshot verification failed.');
        }
        if ($owns) $pdo->commit();
        else $pdo->exec('RELEASE SAVEPOINT flowsheet_snapshot_create');
        return $existing;
    } catch (Throwable $error) {
        if ($owns && $pdo->inTransaction()) $pdo->rollBack();
        elseif (!$owns && $pdo->inTransaction()) {
            $pdo->exec('ROLLBACK TO SAVEPOINT flowsheet_snapshot_create');
            $pdo->exec('RELEASE SAVEPOINT flowsheet_snapshot_create');
        }
        throw $error;
    }
}

function v5Choices(PDO $pdo, int $studentId, int $programId): array {
    $stmt = $pdo->prepare('SELECT requirement_key,course_id FROM student_requirement_choices WHERE student_id=? AND program_id=?');
    $stmt->execute([$studentId, $programId]);
    return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'course_id', 'requirement_key');
}

function v5TermYear(int $cohort, string $admission, int $year, string $semester): int {
    // Spring 2025 intake: Y1 Spring 2025, Y1 Fall 2025, Y2 Spring 2026.
    return $cohort + $year - ($admission === 'Spring' ? 1 : ($semester === 'Fall' ? 1 : 0));
}

/** Seed mandatory courses only ONCE. Subsequent reads must not recreate removed courses. */
function v5EnsurePlan(PDO $pdo, int $studentId, int $programId, array $snapshot, int $cohort, string $admission): bool {
    if ($cohort < 1 || $cohort > 2196 || !in_array($admission, ['Fall','Spring'], true)) {
        throw new InvalidArgumentException('Invalid admission semester/year.');
    }
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $check = $pdo->prepare('SELECT plan_initialized_at FROM student_flowsheet_snapshots WHERE student_id=? AND program_id=?' . $lock);
        $check->execute([$studentId, $programId]);
        $state = $check->fetch(PDO::FETCH_ASSOC);
        if (!$state) throw new RuntimeException('Student snapshot is missing.');
        if ($state['plan_initialized_at'] !== null) {
            if ($ownsTransaction) $pdo->commit();
            return false;
        }
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $insert = $pdo->prepare(($driver === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE') .
            " INTO student_degree_plan(student_id,course_id,term,year,status,grade,comments) VALUES(?,?,?,?,'planned',NULL,'')");
        try { $current=flowCurrentTerm(); }
        catch (InvalidArgumentException $error) {
            // Leave initialization pending on a missing/malformed configuration; reads stay available.
            if ($ownsTransaction) $pdo->commit();
            return false;
        }
        foreach ($snapshot['courses'] ?? [] as $row) {
            $id = (int)($row['course_id'] ?? 0);
            $year = (int)($row['year_number'] ?? 0);
            $semester = (string)($row['semester'] ?? '');
            if ($id <= 0 || $year < 1 || $year > 4 || !in_array($semester, ['Fall','Spring'], true)) continue;
            $calendarYear=v5TermYear($cohort, $admission, $year, $semester);
            if ($calendarYear<2016 || flowTermIndex($semester,$calendarYear)<flowTermIndex($current['term'],$current['year'])) continue;
            $insert->execute([$studentId, $id, $semester, $calendarYear]);
        }
        $update = $pdo->prepare('UPDATE student_flowsheet_snapshots SET plan_initialized_at=CURRENT_TIMESTAMP WHERE student_id=? AND program_id=? AND plan_initialized_at IS NULL');
        $update->execute([$studentId, $programId]);
        if ($ownsTransaction) $pdo->commit();
        return true;
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

/** Reuse the curated course rules and their migration-missing behavior. */
function v5CourseRules(PDO $pdo): array {
    return loadCourseRequisiteRules($pdo);
}

/** A requirement course must be eligible; two slots must not count one course twice. */
function v5ValidateChoices(array $changes, array $requirements, array $saved, array $requiredRows): array {
    $eligibleByGroup = [];
    foreach ($requirements as $r) {
        $id = (string)($r['id'] ?? '');
        if ($id === '') continue;
        $eligibleByGroup[$id] = array_map('intval', array_column($r['eligibleCourses'] ?? [], 'id'));
    }
    foreach ($changes as $key => $value) {
        if (!is_string($key) || !array_key_exists($key, $eligibleByGroup)) throw new InvalidArgumentException('Unknown requirement.');
        if ($value === null) { unset($saved[$key]); continue; }
        $courseId = parseStudentCourseId((string)$value);
        if ($courseId === null || !in_array($courseId, $eligibleByGroup[$key], true)) {
            throw new InvalidArgumentException('Course is not eligible for this requirement.');
        }
        $saved[$key] = $courseId;
    }
    $seen = [];
    foreach ($requiredRows as $course) {
        $id = (int)($course['course_id'] ?? 0);
        if ($id) $seen[$id] = true;
    }
    foreach ($saved as $id) {
        if (isset($seen[(int)$id])) throw new InvalidArgumentException('This course is already mapped to another degree requirement.');
        $seen[(int)$id] = true;
    }
    return $saved;
}

/** Called inside the save transaction, after locking the student's snapshot. */
function v5SaveChoices(PDO $pdo, int $studentId, int $programId, array $snapshot, array $changes, int $cohort, string $admission): void {
    if (!$pdo->inTransaction()) throw new LogicException('Requirement choices require a transaction.');
    $saved = v5Choices($pdo, $studentId, $programId);
    $next = v5ValidateChoices($changes, $snapshot['requirements'] ?? [], $saved, $snapshot['courses'] ?? []);
    $remove = $pdo->prepare('DELETE FROM student_requirement_choices WHERE student_id=? AND program_id=? AND requirement_key=?');
    $put = $pdo->prepare($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? 'INSERT INTO student_requirement_choices(student_id,program_id,requirement_key,course_id) VALUES(?,?,?,?) ON CONFLICT(student_id,program_id,requirement_key) DO UPDATE SET course_id=excluded.course_id'
        : 'INSERT INTO student_requirement_choices(student_id,program_id,requirement_key,course_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE course_id=VALUES(course_id)');
    foreach ($changes as $key => $value) {
        if ($value === null) $remove->execute([$studentId, $programId, $key]);
        else $put->execute([$studentId, $programId, $key, (int)$value]);
    }
    // Delete only entries whose automatic origin is known, unchanged, ungraded,
    // and no longer referenced by any requirement (including other programs).
    $oldIds = array_diff(array_map('intval', array_values($saved)), array_map('intval', array_values($next)));
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    foreach ($oldIds as $id) {
        $q = $pdo->prepare('SELECT p.term,p.year,p.status,p.grade,p.comments,s.term AS source_term,s.year AS source_year FROM student_degree_plan p JOIN student_requirement_plan_sources s ON s.student_id=p.student_id AND s.course_id=p.course_id WHERE p.student_id=? AND p.course_id=?'.$lock);
        $q->execute([$studentId, $id]);
        $entry = $q->fetch(PDO::FETCH_ASSOC);
        $q = $pdo->prepare('SELECT 1 FROM student_requirement_choices WHERE student_id=? AND course_id=?');
        $q->execute([$studentId, $id]);
        if (!$entry || $q->fetchColumn() || $entry['status'] !== 'planned'
            || trim((string)$entry['grade']) !== '' || trim((string)$entry['comments']) !== ''
            || $entry['term'] !== $entry['source_term'] || (int)$entry['year'] !== (int)$entry['source_year']) continue;
        try { removeDegreePlanEntry($pdo, $studentId, $id); }
        catch (DegreePlanGradeLockedException) { /* Preserve advisor-finalized history. */ }
    }
    $requirements = [];
    foreach ($snapshot['requirements'] ?? [] as $r) $requirements[(string)$r['id']] = $r;
    foreach ($changes as $key => $value) {
        if ($value === null || degreePlanEntryExists($pdo, $studentId, (int)$value)) continue;
        $r = $requirements[$key];
        $yn = max(1, min(4, (int)($r['yearNumber'] ?? 1)));
        $sem = in_array($r['semester'] ?? '', ['Fall','Spring'], true) ? $r['semester'] : $admission;
        $year = v5TermYear($cohort, $admission, $yn, $sem);
        saveDegreePlanEntry($pdo, $studentId, [(int)$value, $sem, $year, 'planned', null, ''], false);
        $q = $pdo->prepare('INSERT INTO student_requirement_plan_sources(student_id,course_id,program_id,requirement_key,term,year) VALUES(?,?,?,?,?,?)');
        $q->execute([$studentId, (int)$value, $programId, $key, $sem, $year]);
    }
}
