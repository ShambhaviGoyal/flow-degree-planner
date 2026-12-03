<?php
/**
 * Flow School of Management 2026 — course catalog preflight.
 * READ-ONLY. Does not insert, update, delete, or migrate anything.
 * Usage: php flow_som_course_readonly_audit.php --config=/absolute/path/database_information.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$options = getopt('', ['config:', 'help']);
if (isset($options['help'])) {
    echo "Usage: php flow_som_course_readonly_audit.php --config=/ABS/PATH/database_information.php\n";
    exit(0);
}
function dieAudit(string $message): never {
    fwrite(STDERR, "ERROR: {$message}\n");
    exit(1);
}
$configPath = $options['config'] ?? null;
if (!is_string($configPath) || !is_readable($configPath)) dieAudit('Specify the existing readable database config path.');
$programs = [
    'Accounting' => 10,
    'Business Administration' => 9,
    'Finance' => 11,
    'Information Technology and Management' => 12,
];
// These are a PRELIMINARY evidence-backed inspection set, NOT the full 2026 degree requirements.
$inspect = [
    'Accounting' => ['MGA 201', 'MGA 202', 'MGA 301', 'MGA 311', 'MGA 302', 'MGA 312'],
    'Finance' => ['MTH 131', 'ECO 181', 'MGQ 301', 'MGF 120', 'MGF 200', 'MGF 301'],
    'Information Technology and Management' => ['MGS 101', 'MGS 102'],
];
function normalizeCode(string $code): string {
    return preg_replace('/[^A-Z0-9]/', '', strtoupper($code)) ?? '';
}
try {
    $config = require $configPath;
    if (!is_array($config)) dieAudit('DB config must return an array.');
    foreach (['host', 'database', 'username', 'password'] as $key) {
        if (!isset($config[$key]) || !is_string($config[$key])) dieAudit('Unexpected config format.');
    }
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['host'], $config['database']),
        $config['username'], $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
    );
    // Avoid locking or taking a snapshot; these are independent read-only SELECT queries.
    echo "MODE: READ-ONLY COURSE PREFLIGHT — NO DATABASE WRITES\n";
    echo "Scope: SOM 2026 program rows, course catalog and mapped course counts.\n\n";
    $programStmt = $pdo->prepare('SELECT program_id, program_name, degree_type, catalog_year FROM degree_programs WHERE program_id = ?');
    $countsStmt = $pdo->prepare('SELECT COUNT(*) FROM degree_program_courses WHERE program_id = ?');
    $layoutStmt = $pdo->prepare('SELECT COUNT(*) FROM degree_program_course_layout WHERE program_id = ?');
    foreach ($programs as $name => $id) {
        $programStmt->execute([$id]);
        $row = $programStmt->fetch();
        if (!$row) {
            echo "MISSING PROGRAM: {$name} (expected ID {$id})\n";
            continue;
        }
        $countsStmt->execute([$id]);
        $layoutStmt->execute([$id]);
        echo sprintf("PROGRAM ID %d | %s | %s | %s | mapped %d | placed %d\n",
            $id, $row['program_name'], $row['degree_type'], $row['catalog_year'],
            (int)$countsStmt->fetchColumn(), (int)$layoutStmt->fetchColumn());
        if ($row['program_name'] !== $name || (int)$row['catalog_year'] !== 2026 || $row['degree_type'] !== 'Bachelor of Science') {
            echo "  WARNING: Program metadata differs from expected SOM 2026 identity.\n";
        }
    }
    echo "\nCOURSE CATALOG: preliminary course codes to inspect (NOT complete requirements)\n";
    $courseRows = $pdo->query('SELECT course_id, course_code, title, credits FROM courses ORDER BY course_code')->fetchAll();
    $byCode = [];
    foreach ($courseRows as $row) {
        $key = normalizeCode((string)$row['course_code']);
        $byCode[$key][] = $row;
    }
    echo "Total rows in courses table: " . count($courseRows) . "\n";
    foreach ($inspect as $major => $codes) {
        echo "\n[{$major}]\n";
        foreach ($codes as $code) {
            $matches = $byCode[normalizeCode($code)] ?? [];
            if (count($matches) === 0) {
                echo "MISSING IN COURSES: {$code}\n";
            } elseif (count($matches) > 1) {
                echo "DUPLICATE NORMALIZED COURSE CODE: {$code} (" . count($matches) . " rows)\n";
            } else {
                $c = $matches[0];
                printf("EXISTS: %-9s | ID %-5d | %d credits | %s\n", $c['course_code'], (int)$c['course_id'], (int)$c['credits'], $c['title']);
            }
        }
    }
    echo "\nREAD-ONLY AUDIT COMPLETE. No student data or private DB credentials displayed.\n";
    echo "These codes are only a partial reference set. Do not infer full graduation requirements or course term placements.\n";
} catch (Throwable $error) {
    dieAudit($error->getMessage());
}
