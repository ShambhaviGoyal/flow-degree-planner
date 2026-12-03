<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../../backend/features/school-runtime/database.php';
require_once __DIR__.'/../../backend/features/school-runtime/curriculum_readiness.php';
require_once __DIR__.'/../../backend/features/degree-programs/publishing.php';
$options = getopt('', ['school:', 'program-id:', 'apply']);
try {
    $school = $options['school'] ?? '';
    $id = filter_var($options['program-id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($id === false) throw new InvalidArgumentException('Specify a school curriculum program ID.');
    $c = require __DIR__.'/../../backend/config/database_information.php';
    $pdo = new SchoolScopedPDO("mysql:host={$c['host']};dbname={$c['database']};charset=utf8mb4",
        $c['username'], $c['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false], $school);
    $report = schoolCurriculumReadiness($pdo, $school, $id);
    if (!$report['ready']) {
        echo json_encode($report, JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
        exit(1);
    }
    if (array_key_exists('apply', $options)) {
        $published = publishDraftProgram($pdo, $id);
        $report['status'] = $published['status'];
    } else $report['status'] = 'checked-only';
    echo json_encode($report, JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
