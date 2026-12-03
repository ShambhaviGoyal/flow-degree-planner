<?php
// Read-only preflight: reject stale baselines and missing school storage.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$options = getopt('', ['target:', 'files:']);
$target = realpath($options['target'] ?? '');
$files = realpath($options['files'] ?? '');
if (!$target || !$files || !is_file($files.'/manifest.json')) exit("Provide --target for the existing school folder and --files for the prepared update.\n");
$manifest = json_decode(file_get_contents($files.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$runtime = require $target.'/backend/config/school_runtime.php';
if (($runtime['school'] ?? '') !== $manifest['school']) exit("Wrong school target; no files changed.\n");
foreach ($manifest['files'] as $relative => $hashes) {
    $source = $files.'/'.$relative;
    $live = $target.'/'.$relative;
    if (!is_file($source) || hash_file('sha256', $source) !== $hashes['after']) exit("Prepared file changed: $relative\n");
    $actual = is_file($live) ? hash_file('sha256', $live) : null;
    if (!in_array($actual, [$hashes['before'], $hashes['after']], true)) exit("Teammate/live changes preserved. Review: $relative\n");
}
// The delta intentionally omits unchanged helpers. Load the existing school's
// namespace definitions before the staged database helper.
$scope = $files.'/backend/features/school-runtime/scope.php';
if (!is_file($scope)) {
    exit("Missing staged scope.php helper. Copy the existing school's helper into the staging folder; no live files changed.\n");
}
require_once $files.'/backend/features/school-runtime/database.php';
$config = require $target.'/backend/config/database_information.php';
try {
    $pdo = new SchoolScopedPDO("mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4", $config['username'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION], $manifest['school']);
    $checks = [
        'interest_group_post_attachments' => 'attachment_id,post_id,storage_key,original_filename,mime_type,size_bytes,width,height,position',
        'interest_group_attachment_contents' => 'attachment_id,content',
        'interest_group_attachment_cleanup' => 'storage_key',
        'interest_group_meetup_announcements' => 'source_slot_id,group_id,meetup_id,post_id,publication_title,publication_location,state,event_title,event_location,starts_at_utc,ends_at_utc',
        'interest_group_meetup_rsvps' => 'meetup_id,group_id,student_id,created_at',
    ];
    foreach ($checks as $table => $columns) {
        try { $pdo->query("SELECT $columns FROM $table LIMIT 0"); }
        catch (PDOException $error) { exit("Missing or outdated school storage: $table. No files or records changed.\n"); }
    }
 } catch (Throwable $error) {
    // Report only known diagnostic codes/messages, never connection credentials.
    if ($error instanceof PDOException) {
        $driver = (int)($error->errorInfo[1] ?? 0);
        $reasons = [1045 => 'Database login was rejected for CLI PHP.',
            1049 => 'The configured database was not found.',
            1142 => 'Database account cannot read a required table.',
            1146 => 'The existing school registry table was not found.',
            1054 => 'The existing school registry has an unexpected column layout.',
            2002 => 'CLI PHP cannot reach the configured MySQL socket or host.',
            2003 => 'CLI PHP cannot connect to the configured MySQL server.'];
        $reason = $reasons[$driver] ?? 'PDO connection or school registry query failed.';
        if (str_contains($error->getMessage(), 'could not find driver')) $reason = 'CLI PHP does not have the PDO MySQL driver.';
        echo $reason.' SQLSTATE: '.preg_replace('/[^A-Za-z0-9]/', '', (string)$error->getCode()).'; driver: '.$driver.".\n";
    } elseif ($error instanceof RuntimeException && $error->getMessage() === 'This school workspace is not initialized.') {
        echo "The school registry does not mark Stony Brook active with prefix flow_sbu_.\n";
    } else {
        echo 'School connection check failed with '.get_class($error).".\n";
    }
    exit("No files or records changed.\n");
}
echo "File baseline and school storage checks passed. No files or records changed.\n";
