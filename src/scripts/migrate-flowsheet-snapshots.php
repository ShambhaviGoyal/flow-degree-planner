<?php
/** CLI only: php src/scripts/migrate-flowsheet-snapshots.php --check|--apply
 * Apply migration 044 first, with old application writers stopped.
 * --check validates every legacy document without writing. --apply preflights all
 * documents, then converts each snapshot atomically; rerunning skips converted rows.
 * Legacy JSON stays intact as a recovery copy. No personal plan rows are changed.
 */
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../backend/features/courses/course_catalog.php';
require_once __DIR__.'/../backend/features/student-flowsheet/snapshot_storage.php';
$mode=$argv[1] ?? '';
if (!in_array($mode,['--check','--apply'],true) || count($argv)!==2) {
    fwrite(STDERR,"Usage: php src/scripts/migrate-flowsheet-snapshots.php --check|--apply\n"); exit(2);
}
try {
    $pdo=connectCourseDatabase();
    $rows=$pdo->query('SELECT student_id,program_id FROM student_flowsheet_snapshots WHERE normalized_at IS NULL ORDER BY student_id,program_id')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $snapshot=snapshotRead($pdo,(int)$row['student_id'],(int)$row['program_id']);
        if ($snapshot===null) throw new RuntimeException('A snapshot disappeared during validation.');
        snapshotRows($snapshot);
    }
    echo count($rows)." legacy snapshots validated.\n";
    if ($mode==='--check') exit(0);
    $converted=0;
    foreach ($rows as $row) $converted+=(int)snapshotBackfill($pdo,(int)$row['student_id'],(int)$row['program_id']);
    echo $converted." snapshots converted and verified. Legacy recovery copies retained.\n";
} catch (Throwable $e) {
    fwrite(STDERR,"Snapshot conversion stopped: ".$e->getMessage()."\nLegacy data has not been deleted. Correct the error and rerun.\n"); exit(1);
}
