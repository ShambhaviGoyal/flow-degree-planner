<?php
/**
 * Accounting BS 2026: additive, idempotent catalog + requirement-slots import.
 * DRY RUN is default and never writes. Requires reviewed schema changes for APPLY.
 * Targets Accounting / Bachelor of Science / 2026 by identity, never by an assumed program ID.
 * Usage:
 * php accounting_full_import.php --config=/secure/path/database_config.php
 * php accounting_full_import.php --config=/secure/path/database_config.php --apply \
 *   --confirm=ACCOUNTING-2026-FULL --ack-backup
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only' . PHP_EOL);
}

function abortImport(string $message, int $code = 1): never
{
    fwrite(STDERR, 'ERROR: ' . $message . PHP_EOL);
    exit($code);
}

function csvData(string $path, array $requiredColumns): array
{
    $file = fopen($path, 'rb');
    if ($file === false) {
        abortImport('Cannot read CSV ' . $path);
    }
    $head = fgetcsv($file);
    if (!is_array($head)) {
        fclose($file);
        abortImport('CSV has no header ' . $path);
    }
    $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
    foreach ($requiredColumns as $name) {
        if (!in_array($name, $head, true)) {
            fclose($file);
            abortImport('Missing CSV column ' . $name . ' in ' . basename($path));
        }
    }
    if (count(array_unique($head)) !== count($head)) {
        fclose($file);
        abortImport('Duplicate CSV header in ' . basename($path));
    }
    $rows = [];
    $line = 1;
    while (($value = fgetcsv($file)) !== false) {
        $line++;
        if ($value === [null]) {
            continue;
        }
        if (count($value) !== count($head)) {
            fclose($file);
            abortImport('Malformed CSV row ' . $line . ' in ' . basename($path));
        }
        $row = array_combine($head, $value);
        foreach ($row as $key => $item) {
            $row[$key] = trim((string)$item);
        }
        $rows[] = $row;
    }
    fclose($file);
    return $rows;
}

function yearAndTerm(array $row): void
{
    if (!in_array($row['year_number'], ['1', '2', '3', '4'], true)
        || !in_array($row['semester'], ['Fall', 'Spring'], true)) {
        abortImport('Invalid year / semester in CSV');
    }
}

function isTablePresent(PDO $pdo, string $table): bool
{
    $query = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables '
        . 'WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $query->execute([$table]);
    return (int)$query->fetchColumn() === 1;
}

function areOfferingColumnsNullable(PDO $pdo): bool
{
    $query = $pdo->query(
        "SELECT column_name, is_nullable FROM information_schema.columns "
        . "WHERE table_schema = DATABASE() AND table_name = 'courses' "
        . "AND column_name IN ('professor', 'meeting_time', 'location')"
    );
    $found = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $found[$row['column_name']] = $row['is_nullable'];
    }
    return count($found) === 3
        && $found['professor'] === 'YES'
        && $found['meeting_time'] === 'YES'
        && $found['location'] === 'YES';
}

$flags = getopt('', ['config:', 'apply', 'confirm:', 'ack-backup', 'validate-csv', 'help']);
if (isset($flags['help'])) {
    echo "Accounting BS 2026 full import\n";
    echo "CSV only: php accounting_full_import.php --validate-csv\n";
    echo "Dry run: php accounting_full_import.php --config=/absolute/path/config.php\n";
    echo "Apply after team-approved schema review & verified backup:\n";
    echo "php accounting_full_import.php --config=/absolute/path/config.php --apply "
        . "--confirm=ACCOUNTING-2026-FULL --ack-backup\n";
    exit(0);
}
$apply = isset($flags['apply']);
if ($apply && (($flags['confirm'] ?? '') !== 'ACCOUNTING-2026-FULL'
        || !isset($flags['ack-backup']))) {
    abortImport('APPLY requires --confirm=ACCOUNTING-2026-FULL --ack-backup');
}
$base = __DIR__;
$courses = csvData($base . '/01_accounting_catalog_courses.csv', [
    'program_id', 'program_name', 'catalog_year', 'year_number',
    'semester', 'course_code', 'title', 'credits',
]);
$slots = csvData($base . '/02_non_course_requirements_NOT_IMPORTED.csv', [
    'program_id', 'year_number', 'semester', 'requirement', 'credits_if_fixed', 'notes',
]);
if (count($courses) !== 29 || count($slots) !== 13) {
    abortImport('Expected 29 catalog rows and 13 slot rows; review CSV version first');
}
$codes = [];
$totalNamedCredits = 0;
foreach ($courses as $row) {
    if ($row['program_id'] !== '10'
        || $row['program_name'] !== 'Accounting'
        || $row['catalog_year'] !== '2026') {
        abortImport('Unexpected course CSV program identity');
    }
    yearAndTerm($row);
    $code = $row['course_code'];
    if (!preg_match('/^[A-Z]{2,4} [0-9]{3}[A-Z]?$/', $code)) {
        abortImport('Unexpected course code ' . $code);
    }
    if (isset($codes[$code])) {
        abortImport('Duplicate course code ' . $code);
    }
    $codes[$code] = true;
    if (!ctype_digit($row['credits']) || (int)$row['credits'] < 1
        || (int)$row['credits'] > 12 || $row['title'] === ''
        || strlen($row['title']) > 150) {
        abortImport('Invalid credits/title for ' . $code);
    }
    $totalNamedCredits += (int)$row['credits'];
}
if ($totalNamedCredits !== 87) {
    abortImport('Expected sample 29 named courses to total 87 credits');
}
$slotPositions = [];
foreach ($slots as &$row) {
    if ($row['program_id'] !== '10') {
        abortImport('Unexpected slot program identity');
    }
    yearAndTerm($row);
    $termKey = $row['year_number'] . '|' . $row['semester'];
    $slotPositions[$termKey] = ($slotPositions[$termKey] ?? 0) + 1;
    $row['slot_position'] = $slotPositions[$termKey];
    $key = $termKey . '|' . $row['slot_position'];
    if ($row['requirement'] === ''
        || strlen($row['requirement']) > 180 || strlen($row['notes']) > 600) {
        abortImport('Invalid generic slot: ' . $key);
    }
    if ($row['credits_if_fixed'] !== ''
        && (!ctype_digit($row['credits_if_fixed'])
            || (int)$row['credits_if_fixed'] > 12)) {
        abortImport('Invalid slot credit value: ' . $key);
    }
}
unset($row);
if (isset($flags['validate-csv'])) {
    echo 'CSV VALID: 29 named courses, 87 sample credits, 13 generic requirement slots. NO DATABASE CONNECTION OR WRITES.' . PHP_EOL;
    exit(0);
}
$configPath = $flags['config'] ?? '';
if (!is_string($configPath) || !is_file($configPath)) {
    abortImport('Provide --config=/absolute/path/to/private/config.php');
}

try {
    $conf = require $configPath;
    if (!is_array($conf)) {
        throw new RuntimeException('Config file must return an array');
    }
    foreach (['host', 'database', 'username', 'password'] as $field) {
        if (!isset($conf[$field])) {
            throw new RuntimeException('Config is missing: ' . $field);
        }
    }
    $pdo = new PDO(
        'mysql:host=' . $conf['host'] . ';dbname=' . $conf['database'] . ';charset=utf8mb4',
        $conf['username'],
        $conf['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES => false]
    );
    // Resolve the ACTUAL program ID from the database. CSV program_id=10 is a
    // legacy export label, NOT an instruction to write to program_id 10.
    $findProgram = $pdo->prepare(
        'SELECT program_id FROM degree_programs '
        . 'WHERE program_name=? AND degree_type=? AND catalog_year=?'
    );
    $findProgram->execute(['Accounting', 'Bachelor of Science', 2026]);
    $program = $findProgram->fetch();
    if (!$program) {
        throw new RuntimeException(
            'Accounting BS 2026 not found. Existing program_id 10 is not the target. '
            . 'Coordinate creation of the correct program with the team; no writes.'
        );
    }
    $programId = (int)$program['program_id'];
    echo 'TARGET: Accounting | Bachelor of Science | 2026 | program_id=' . $programId . PHP_EOL;
    $slotTableExists = isTablePresent($pdo, 'degree_program_requirement_slots');
    $offeringsNullable = areOfferingColumnsNullable($pdo);
    $getCourse = $pdo->prepare(
        'SELECT course_id,title,credits FROM courses WHERE course_code=?'
    );
    $getLink = $pdo->prepare(
        'SELECT COUNT(*) FROM degree_program_courses WHERE program_id=? AND course_id=?'
    );
    $getLayout = $pdo->prepare(
        'SELECT year_number,semester FROM degree_program_course_layout '
        . 'WHERE program_id=? AND course_id=?'
    );
    $getSlot = $slotTableExists ? $pdo->prepare(
        'SELECT requirement_name,credits_if_fixed,notes FROM degree_program_requirement_slots '
        . 'WHERE program_id=? AND year_number=? AND semester=? AND slot_position=?'
    ) : null;

    echo 'MODE: ' . ($apply ? 'APPLY' : 'DRY RUN (NO WRITES)') . PHP_EOL;
    echo 'ACCOUNTING: 29 named course rows (87 sample credits); 13 generic requirement rows.' . PHP_EOL;
    echo 'IMPORTANT: 87 sample named credits are NOT completed credits nor the full 120-credit requirement.' . PHP_EOL;
    $addCourses = 0;
    $addLinks = 0;
    $addLayouts = 0;
    $addSlots = 0;
    $titleWarnings = 0;
    $conflicts = [];
    foreach ($courses as $row) {
        $getCourse->execute([$row['course_code']]);
        $existing = $getCourse->fetch();
        if (!$existing) {
            $addCourses++;
            $addLinks++;
            $addLayouts++;
            echo "CREATE COURSE + LINK + PLACE: {$row['course_code']} (Year {$row['year_number']} {$row['semester']})\n";
            continue;
        }
        if ((int)$existing['credits'] !== (int)$row['credits']) {
            $conflicts[] = 'Credit conflict ' . $row['course_code'] . ': DB '
                . $existing['credits'] . ' vs CSV ' . $row['credits'];
            continue;
        }
        if (trim((string)$existing['title']) !== $row['title']) {
            $titleWarnings++;
            echo "REVIEW TITLE (preserve existing DB title): {$row['course_code']}\n";
        }
        $id = (int)$existing['course_id'];
        $getLink->execute([$programId, $id]);
        if ((int)$getLink->fetchColumn() === 0) {
            $addLinks++;
            echo 'LINK EXISTING COURSE: ' . $row['course_code'] . PHP_EOL;
        }
        $getLayout->execute([$programId, $id]);
        $layout = $getLayout->fetch();
        if ($layout
            && ((int)$layout['year_number'] !== (int)$row['year_number']
                || $layout['semester'] !== $row['semester'])) {
            $conflicts[] = 'Semester placement conflict ' . $row['course_code'];
        } elseif (!$layout) {
            $addLayouts++;
            echo 'PLACE EXISTING COURSE: ' . $row['course_code'] . PHP_EOL;
        }
    }
    foreach ($slots as $row) {
        if ($getSlot === null) {
            $addSlots++;
            continue;
        }
        $getSlot->execute([$programId, (int)$row['year_number'], $row['semester'], $row['slot_position']]);
        $existing = $getSlot->fetch();
        $credits = $row['credits_if_fixed'] === '' ? null : (int)$row['credits_if_fixed'];
        if (!$existing) {
            $addSlots++;
            echo 'ADD GENERIC REQUIREMENT: ' . $row['requirement']
                . " (Year {$row['year_number']} {$row['semester']})\n";
        } elseif ($existing['requirement_name'] !== $row['requirement']
            || ($existing['credits_if_fixed'] === null ? null : (int)$existing['credits_if_fixed']) !== $credits
            || $existing['notes'] !== $row['notes']) {
            $conflicts[] = 'Existing generic requirement differs: ' . $row['requirement'];
        }
    }
    echo "SUMMARY: new_courses=$addCourses new_links=$addLinks new_placements=$addLayouts "
        . "new_requirement_slots=$addSlots existing_title_reviews=$titleWarnings\n";
    $blockers = $conflicts;
    if ($addCourses > 0 && !$offeringsNullable) {
        $blockers[] = 'courses.professor, meeting_time and location must allow NULL before creating catalog-only courses; see reviewed schema file';
    }
    if (!$slotTableExists) {
        $blockers[] = 'degree_program_requirement_slots table is missing; see reviewed schema file';
    }
    foreach ($blockers as $blocker) {
        echo 'BLOCKER: ' . $blocker . PHP_EOL;
    }
    if (!$apply) {
        echo 'DRY RUN COMPLETE: no database writes were performed.' . PHP_EOL;
        exit(count($blockers) === 0 ? 0 : 2);
    }
    if ($blockers !== []) {
        throw new RuntimeException('Apply blocked: resolve all blockers and repeat dry run. No writes.');
    }
    // Reuse existing catalog records. Do not overwrite titles or offering data.
    $insertCourse = $pdo->prepare(
        'INSERT INTO courses(course_code,title,credits,professor,meeting_time,location) '
        . 'VALUES(?,?,?,NULL,NULL,NULL)'
    );
    $insertLink = $pdo->prepare(
        'INSERT INTO degree_program_courses(program_id,course_id) VALUES(?,?)'
    );
    $insertLayout = $pdo->prepare(
        'INSERT INTO degree_program_course_layout(program_id,course_id,year_number,semester) '
        . 'VALUES(?,?,?,?)'
    );
    $insertSlot = $pdo->prepare(
        'INSERT INTO degree_program_requirement_slots('
        . 'program_id,year_number,semester,slot_position,requirement_name,credits_if_fixed,notes) '
        . 'VALUES(?,?,?,?,?,?,?)'
    );

    $pdo->beginTransaction();
    // Serialize imports for Accounting via locking its parent program row.
    $lockStmt = $pdo->prepare(
        'SELECT program_id FROM degree_programs '
        . 'WHERE program_id=? AND program_name=? AND degree_type=? AND catalog_year=? FOR UPDATE'
    );
    $lockStmt->execute([$programId, 'Accounting', 'Bachelor of Science', 2026]);
    $lock = $lockStmt->fetch();
    if (!$lock) {
        throw new RuntimeException('Cannot lock the verified Accounting BS 2026 program');
    }
    foreach ($courses as $row) {
        $getCourse->execute([$row['course_code']]);
        $existing = $getCourse->fetch();
        if (!$existing) {
            $insertCourse->execute([
                $row['course_code'], $row['title'], (int)$row['credits'],
            ]);
            $id = (int)$pdo->lastInsertId();
        } else {
            if ((int)$existing['credits'] !== (int)$row['credits']) {
                throw new RuntimeException('Credit changed during apply: ' . $row['course_code']);
            }
            $id = (int)$existing['course_id'];
        }
        $getLink->execute([$programId, $id]);
        if ((int)$getLink->fetchColumn() === 0) {
            $insertLink->execute([$programId, $id]);
        }
        $getLayout->execute([$programId, $id]);
        $layout = $getLayout->fetch();
        if ($layout && ((int)$layout['year_number'] !== (int)$row['year_number']
                || $layout['semester'] !== $row['semester'])) {
            throw new RuntimeException('Placement changed during apply: ' . $row['course_code']);
        }
        if (!$layout) {
            $insertLayout->execute([$programId, $id, (int)$row['year_number'], $row['semester']]);
        }
    }
    foreach ($slots as $row) {
        $getSlot->execute([$programId, (int)$row['year_number'], $row['semester'], $row['slot_position']]);
        $existing = $getSlot->fetch();
        $credits = $row['credits_if_fixed'] === '' ? null : (int)$row['credits_if_fixed'];
        if (!$existing) {
            $insertSlot->execute([
                $programId, (int)$row['year_number'], $row['semester'], $row['slot_position'],
                $row['requirement'], $credits, $row['notes'],
            ]);
        } elseif ($existing['requirement_name'] !== $row['requirement']
            || ($existing['credits_if_fixed'] === null ? null : (int)$existing['credits_if_fixed']) !== $credits
            || $existing['notes'] !== $row['notes']) {
            throw new RuntimeException('Slot changed during apply: ' . $row['requirement']);
        }
    }
    $pdo->commit();
    echo 'APPLY COMPLETE: additive Accounting-only changes committed.' . PHP_EOL;
    echo 'Run read-only audit and verify UI; generic requirement slots need API/UI integration to appear on the Flowsheet.' . PHP_EOL;
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    abortImport($error->getMessage());
}
