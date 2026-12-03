<?php
/**
 * Flow #115: Read-only audit for multi-student/multi-major flowsheet matching.
 * Usage:
 *   php flowsheet_multi_major_audit.php --config=/path/to/database_information.php
 *
 * Does not change database rows or output student names, emails, IDs, or DB credentials.
 * Must be run from a trusted shell, not exposed as a website endpoint.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
$options = getopt('', ['config:']);
$configPath = $options['config'] ?? null;
if (!is_string($configPath) || !is_file($configPath)) {
    fwrite(STDERR, "Usage: php flowsheet_multi_major_audit.php --config=/absolute/path/to/database_information.php\n");
    exit(1);
}
try {
    $config = require $configPath;
    foreach (['host', 'database', 'username', 'password'] as $field) {
        if (!isset($config[$field]) || !is_string($config[$field])) {
            throw new RuntimeException('Database configuration is invalid.');
        }
    }
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['host'], $config['database']),
        $config['username'],
        $config['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $programs = $pdo->query(
        'SELECT program_id, program_name, degree_type, catalog_year
           FROM degree_programs ORDER BY program_name, catalog_year, degree_type'
    )->fetchAll();
    $requiredCount = $pdo->prepare('SELECT COUNT(*) FROM degree_program_courses WHERE program_id=?');
    $layoutCount = $pdo->prepare('SELECT COUNT(*) FROM degree_program_course_layout WHERE program_id=?');

    echo "PROGRAM CONFIGURATION (no student data)\n";
    echo "===============================================================\n";
    if (!$programs) {
        echo "No degree programs exist.\n";
    }
    foreach ($programs as $p) {
        $id = (int) $p['program_id'];
        $requiredCount->execute([$id]);
        $req = (int) $requiredCount->fetchColumn();
        $layoutCount->execute([$id]);
        $layout = (int) $layoutCount->fetchColumn();
        printf("ID %-4d | %-28s | %-22s | catalog %-4s | courses %-3d | placed %-3d\n",
            $id, preg_replace('/\s+/', ' ', (string)$p['program_name']),
            (string)$p['degree_type'], (string)$p['catalog_year'], $req, $layout);
    }

    echo "\nACTIVE MAJOR MATCH AUDIT (student counts only)\n";
    echo "===============================================================\n";
    $groups = $pdo->query(
        "SELECT program_name, catalog_year, COUNT(DISTINCT student_id) AS student_count
           FROM student_programs
          WHERE program_type='Major' AND status='Active'
          GROUP BY program_name, catalog_year
          ORDER BY program_name, catalog_year"
    )->fetchAll();
    $findExact = $pdo->prepare(
        'SELECT program_id FROM degree_programs
          WHERE LOWER(TRIM(program_name))=LOWER(?) AND catalog_year=?
          ORDER BY program_id LIMIT 3'
    );
    $findNameOnly = $pdo->prepare(
        'SELECT program_id FROM degree_programs
          WHERE LOWER(TRIM(program_name))=LOWER(?)
          ORDER BY catalog_year DESC, program_id LIMIT 3'
    );
    if (!$groups) echo "No active majors in student_programs.\n";
    foreach ($groups as $group) {
        $name = trim((string) $group['program_name']);
        $rawYear = (string) ($group['catalog_year'] ?? '');
        $hasYear = preg_match('/(?:19|20)[0-9]{2}/', $rawYear, $matches) === 1;
        if ($hasYear) {
            $findExact->execute([$name, (int) $matches[0]]);
            $matchesIds = $findExact->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $findNameOnly->execute([$name]);
            $matchesIds = $findNameOnly->fetchAll(PDO::FETCH_COLUMN);
        }
        $matchCount = count($matchesIds);
        $result = $matchCount === 0 ? 'NO MATCH' : ($matchCount > 1 ? 'AMBIGUOUS' : 'MATCH');
        $idText = $matchCount === 1 ? ' => program ID ' . $matchesIds[0] : '';
        printf("%-28s | catalog %-12s | %2d student(s) | %-9s%s\n",
            preg_replace('/\s+/', ' ', $name), $rawYear ?: '(missing)',
            (int)$group['student_count'], $result, $idText);
    }
    echo "\nInterpretation:\n";
    echo "NO MATCH: fix the student's registered program/catalog or create the approved matching degree program.\n";
    echo "AMBIGUOUS: multiple degree types/rows share name and year; requires explicit degree_program_id mapping.\n";
    echo "MATCH with 0 courses: program resolved, but its course requirements are not populated.\n";
    echo "The audit is read-only. Never invent completed courses, grades, or graduation credits.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Audit failed: ' . $e->getMessage() . "\n");
    exit(1);
}
