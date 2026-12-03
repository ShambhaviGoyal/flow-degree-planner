<?php
declare(strict_types=1);
require_once __DIR__ . '/../school-runtime/database.php';

/** Add dedicated message tables to existing namespaces only. MySQL DDL is repeat-safe, not transactional. */
function applyAdvisingMessageSchema(PDO $pdo, bool $apply, string $migration): array
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') throw new RuntimeException('Messaging schema requires MySQL 8.');
    $q = $pdo->query("SELECT GET_LOCK('flow_advising_messages_schema',10)");
    if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Another messaging schema update is running.');
    try {
        $sqlSource = preg_replace('/^\s*--[^\n]*$/m', '', file_get_contents($migration));
        $statements = array_values(array_filter(array_map('trim', explode(';', $sqlSource))));
        $required = [
            'advising_messages' => ['message_id','student_id','advisor_user_id','sender_user_id','body','created_at','edited_at'],
            'advising_message_versions' => ['message_id','version_number','body','created_at'],
            'advising_message_requests' => ['sender_user_id','request_key','operation','student_id','advisor_user_id','message_id','body'],
        ];
        $exists = function (string $table) use ($pdo): bool {
            $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $q->execute([$table]); return (int)$q->fetchColumn() === 1;
        };
        $plans = []; $skipped = [];
        foreach (['' => '', 'buffalo-state' => 'flow_bfs_', 'stony-brook' => 'flow_sbu_', 'binghamton' => 'flow_bing_'] as $school => $prefix) {
            if (!$exists($prefix . 'users') && $school !== '') { $skipped[] = $school; continue; }
            foreach (['users','students','advisor_profiles','student_advisor_relationships'] as $base) {
                if (!$exists($prefix . $base)) throw new RuntimeException('Required existing table missing: ' . $prefix . $base);
            }
            foreach ($required as $table => $columns) {
                if ($exists($prefix . $table)) {
                    $q = $pdo->query('SHOW COLUMNS FROM `' . $prefix . $table . '`');
                    if (array_diff($columns, array_column($q->fetchAll(PDO::FETCH_ASSOC), 'Field'))) {
                        throw new RuntimeException('Existing messaging table needs review: ' . $prefix . $table);
                    }
                }
            }
            foreach ($statements as $sql) {
                if (!preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/', $sql, $match)) throw new RuntimeException('Unexpected messaging migration statement.');
                if ($exists($prefix . $match[1])) continue;
                if ($school !== '') {
                    $sql = schoolRuntimeSql($sql, $school);
                    $sql = preg_replace_callback('/CONSTRAINT\s+(\w+)/i', fn($m) => 'CONSTRAINT ' . $prefix . $m[1], $sql);
                }
                $plans[] = ['table' => $prefix . $match[1], 'sql' => $sql];
            }
        }
        // Validate every namespace before the first CREATE. Existing records are never updated or seeded.
        if ($apply) foreach ($plans as $plan) $pdo->exec($plan['sql']);
        return ['success' => true, 'applied' => $apply, 'tables' => array_column($plans, 'table'), 'skippedMissingSchools' => $skipped];
    } finally { $pdo->query("SELECT RELEASE_LOCK('flow_advising_messages_schema')"); }
}
