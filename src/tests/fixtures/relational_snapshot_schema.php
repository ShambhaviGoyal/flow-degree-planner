<?php
/** Exercise the production child-table definitions using SQLite's SQL dialect. */
function installRelationalSnapshotSchema(PDO $pdo): void {
    $pdo->exec('ALTER TABLE student_flowsheet_snapshots ADD COLUMN admission_term TEXT NULL');
    $pdo->exec('ALTER TABLE student_flowsheet_snapshots ADD COLUMN normalized_at TEXT NULL');
    $sql=file_get_contents(__DIR__.'/../../database/migrations/044_relational_student_flowsheet.sql');
    $sql=substr($sql,strpos($sql,'CREATE TABLE student_flowsheet_snapshot_courses'));
    $sql=preg_replace('/\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;/',');',$sql);
    $sql=preg_replace('/UNIQUE KEY [a-z_]+\(/i','UNIQUE(',$sql);
    $pdo->exec($sql);
}
