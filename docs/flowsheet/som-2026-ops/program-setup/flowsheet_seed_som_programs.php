<?php
/**
 * Flow CSE442 SOM 2026 degree-program bootstrap.
 * CLI only; default DRY RUN; never edits students, courses, layouts, or grades.
 * Requires the existing Flow degree_programs table and a vetted CSV.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

function fail(string $message): void {
    fwrite(STDERR, "ERROR: {$message}\n");
    exit(1);
}
function instruction(): void {
    echo "Usage: php flowsheet_seed_som_programs.php --config=/ABS/PATH/database_information.php [--csv=/ABS/PATH/01_degree_programs.csv]\n";
    echo "  Default: DRY RUN (no changes)\n";
    echo "  APPLY: add --apply --confirm=SOM-2026 --ack-backup (requires team approval)\n";
}
function degreeCode(string $value): string {
    $v = strtolower((string) preg_replace('/[^a-z]/i', '', $value));
    if ($v === 'bs' || $v === 'bachelorofscience') return 'BS';
    if ($v === 'ba' || $v === 'bachelorofarts') return 'BA';
    return '?';
}
function csvRows(string $path): array {
    if (!is_file($path) || !is_readable($path)) fail("CSV file is not readable: {$path}");
    $fh = fopen($path, 'rb');
    if ($fh === false) fail('Could not open CSV.');
    $header = fgetcsv($fh);
    if ($header === false) fail('Empty CSV file.');
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
    $required = ['program_name','degree_type','catalog_year','operation','existing_program_id'];
    foreach ($required as $field) {
        if (!in_array($field, $header, true)) fail("Missing CSV header: {$field}");
    }
    $rows = [];
    while (($fields = fgetcsv($fh)) !== false) {
        if (count($fields) === 1 && trim((string)$fields[0]) === '') continue;
        if (count($fields) !== count($header)) fail('CSV has a row with an unexpected number of fields.');
        $row = array_combine($header, $fields);
        if (!is_array($row)) fail('Could not parse CSV row.');
        $rows[] = array_map(static fn ($v): string => trim((string)$v), $row);
    }
    fclose($fh);
    return $rows;
}

$options = getopt('', ['config:','csv:','apply','confirm:','ack-backup','help']);
if (isset($options['help'])) { instruction(); exit(0); }
$configPath = $options['config'] ?? null;
$csvPath = $options['csv'] ?? __DIR__ . '/01_degree_programs.csv';
if (!is_string($configPath) || !is_file($configPath)) { instruction(); fail('Supply the exact approved DB config path.'); }
if (!is_string($csvPath)) fail('CSV path must be a string.');
$apply = array_key_exists('apply', $options);
if ($apply && (($options['confirm'] ?? '') !== 'SOM-2026' || !array_key_exists('ack-backup', $options))) {
    fail('Apply requires --confirm=SOM-2026 and --ack-backup AFTER authorized database backup.');
}

$expected = [
    'Accounting' => ['CREATE_IF_MISSING', null],
    'Business Administration' => ['REUSE_EXISTING', 9],
    'Finance' => ['CREATE_IF_MISSING', null],
    'Information Technology and Management' => ['CREATE_IF_MISSING', null],
];
$rows = csvRows($csvPath);
if (count($rows) !== count($expected)) fail('Refusing unexpected CSV row count; expected exactly four SOM 2026 BS programs.');
$input = [];
foreach ($rows as $row) {
    $name = $row['program_name'];
    if (!isset($expected[$name]) || isset($input[$name])) fail("Unexpected or repeated program: {$name}");
    [$operation, $existingId] = $expected[$name];
    if ($row['degree_type'] !== 'Bachelor of Science' || $row['catalog_year'] !== '2026'
        || $row['operation'] !== $operation
        || ($existingId === null ? $row['existing_program_id'] !== '' : $row['existing_program_id'] !== (string)$existingId)) {
        fail("CSV program metadata is invalid for {$name}; refusing to write.");
    }
    $input[$name] = $row;
}
foreach (array_keys($expected) as $name) {
    if (!isset($input[$name])) fail("Expected SOM program is missing: {$name}");
}

try {
    $config = require $configPath;
    if (!is_array($config)) fail('Database config must return an array.');
    foreach (['host','database','username','password'] as $field) {
        if (!isset($config[$field]) || !is_string($config[$field])) fail('Database config does not have the expected keys.');
    }
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['host'], $config['database']);
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->beginTransaction();
    $select = $pdo->prepare('SELECT program_id, program_name, degree_type, catalog_year FROM degree_programs WHERE LOWER(TRIM(program_name))=LOWER(?) ORDER BY catalog_year, program_id');
    $insert = $pdo->prepare('INSERT INTO degree_programs (program_name, degree_type, catalog_year, created_by) VALUES (?, ?, ?, NULL)');
    echo $apply ? "MODE: APPLY (explicitly authorized)\n" : "MODE: DRY RUN — NO WRITES\n";
    echo "Scope: degree_programs only; no student or course edits.\n\n";
    $changed = 0;
    $programIds = [];
    foreach (array_keys($expected) as $name) {
        $select->execute([$name]);
        $matches = $select->fetchAll();
        $exact = [];
        foreach ($matches as $m) {
            if ((int)$m['catalog_year'] === 2026 && degreeCode((string)$m['degree_type']) === 'BS') {
                $exact[] = $m;
            } else {
                // Without an explicit student's catalog year, the current Flow backend
                // deliberately refuses to choose among several same-named programs.
                throw new RuntimeException("Conflicting or different-year program already exists for {$name}; inspect mapping manually. No change committed.");
            }
        }
        if (count($exact) > 1) throw new RuntimeException("Duplicate 2026 program rows for {$name}; inspect manually.");
        if (count($exact) === 1) {
            $id = (int)$exact[0]['program_id'];
            if ($name === 'Business Administration' && $id !== 9) {
                throw new RuntimeException('Business Administration program ID is not 9; verify the shared DB before continuing.');
            }
            $programIds[$name] = $id;
            echo "EXISTS: {$name} | BS | 2026 | ID {$id}\n";
            continue;
        }
        if ($name === 'Business Administration') {
            throw new RuntimeException('Expected Business Administration BS 2026 ID 9 does not exist. No change committed.');
        }
        if ($apply) {
            $insert->execute([$name, 'Bachelor of Science', 2026]);
            $programIds[$name] = (int)$pdo->lastInsertId();
            echo "CREATED: {$name} | BS | 2026 | ID {$programIds[$name]}\n";
        } else {
            echo "WOULD CREATE: {$name} | BS | 2026\n";
        }
        $changed++;
    }
    if ($apply) {
        $pdo->commit();
        echo "\nDONE: {$changed} program row(s) created. Existing programs kept.\n";
        echo "Next: run the read-only audit and log in to the official Flowsheet to verify matching.\n";
    } else {
        $pdo->rollBack();
        echo "\nDRY RUN COMPLETE: {$changed} program row(s) would be created. NO DATABASE CHANGES.\n";
        echo "Do not use --apply until shared DB backup and team approval are confirmed.\n";
    }
    echo "Note: NO courses, degree requirements, layouts, aliases or student records were imported.\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fail($e->getMessage());
}
