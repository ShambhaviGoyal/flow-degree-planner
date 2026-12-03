<?php
$migration = file_get_contents(__DIR__ . '/../database/migrations/018_add_interest_group_admin_roles.sql');
$failures = 0;
function checkAdminMigration(bool $condition, string $message): void
{
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}

checkAdminMigration(str_contains($migration, "ENUM('member','admin') NOT NULL DEFAULT 'member'"),
    'migration defines default member role');
checkAdminMigration(str_contains($migration, 'idx_interest_group_memberships_group_role'),
    'migration adds group and role index');
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] Migration backfill fixture requires PDO SQLite.\n";
    exit($failures === 0 ? 0 : 1);
}

// Run the portable backfill and audit SQL from the migration against isolated data.
preg_match('/UPDATE interest_group_memberships AS m\s+SET .*?;/s', $migration, $backfill);
preg_match('/SELECT g\.group_id, g\.group_name, g\.created_by_student_id\s+FROM interest_groups AS g\s+WHERE NOT EXISTS .*?ORDER BY g\.group_id;/s',
    $migration, $audit);
checkAdminMigration(isset($backfill[0]) && isset($audit[0]), 'backfill and orphan-group audit are present');
if (!isset($backfill[0], $audit[0])) exit(1);

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE interest_groups (group_id INTEGER PRIMARY KEY, group_name TEXT,
        created_by_student_id INTEGER NULL);
    CREATE TABLE interest_group_memberships (group_id INTEGER, student_id INTEGER,
        role TEXT NOT NULL DEFAULT "member", PRIMARY KEY (group_id, student_id));
    INSERT INTO interest_groups (group_id, group_name, created_by_student_id) VALUES
        (1, "Creator Present", 101), (2, "Creator Left", 102),
        (3, "Creator Deleted", NULL), (4, "Empty Group", 104);
    INSERT INTO interest_group_memberships (group_id, student_id) VALUES
        (1, 101), (1, 105), (2, 106), (3, 107);');
$pdo->exec($backfill[0]);
$roles = $pdo->query('SELECT group_id, student_id, role FROM interest_group_memberships
    ORDER BY group_id, student_id')->fetchAll(PDO::FETCH_ASSOC);
checkAdminMigration($roles === [
    ['group_id' => 1, 'student_id' => 101, 'role' => 'admin'],
    ['group_id' => 1, 'student_id' => 105, 'role' => 'member'],
    ['group_id' => 2, 'student_id' => 106, 'role' => 'member'],
    ['group_id' => 3, 'student_id' => 107, 'role' => 'member'],
], 'only a current creator membership becomes admin');
$orphans = $pdo->query($audit[0])->fetchAll(PDO::FETCH_COLUMN);
checkAdminMigration($orphans === [2, 3, 4], 'audit identifies groups without an admin');

echo $failures === 0 ? "All interest group admin migration tests passed.\n"
    : "$failures interest group admin migration test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
