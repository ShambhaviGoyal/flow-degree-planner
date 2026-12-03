<?php
declare(strict_types=1);
// Add only the three message table names to EXISTING runtime allowlists. Never replace whole helpers.
function advisingScopePatch(string $code): string
{
    if (!preg_match('/const\s+FLOW_SCHOOL_TABLES\s*=\s*\[(.*?)\];/s', $code, $match, PREG_OFFSET_CAPTURE)) {
        throw new RuntimeException('School table allowlist not recognized; existing file preserved.');
    }
    $list = $match[1][0]; $missing = [];
    foreach (['advising_messages','advising_message_versions','advising_message_requests'] as $name) {
        if (!preg_match('/[\'\"]' . preg_quote($name, '/') . '[\'\"]/', $list)) $missing[] = "'" . $name . "'";
    }
    if (!$missing) return $code;
    $addition = "\n " . implode(',', $missing) . ',';
    return substr_replace($code, $addition, $match[1][1], 0);
}
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;
$options = getopt('', ['target:', 'backup-dir:', 'apply']); $changed = [];
try {
    $target = realpath($options['target'] ?? dirname(__DIR__));
    if (!$target || !is_dir($target . '/backend')) throw new RuntimeException('Provide the existing team root with --target.');
    $plans = [];
    foreach (['backend', 'schools/buffalo-state/backend', 'schools/stony-brook/backend', 'schools/binghamton/backend'] as $backend) {
        $path = $target . '/' . $backend . '/features/school-runtime/database.php';
        if (!is_dir($target . '/' . $backend) && $backend !== 'backend') continue;
        if (!is_file($path) || is_link($path) || !str_starts_with(realpath(dirname($path)) . '/', $target . '/')) {
            throw new RuntimeException('Existing runtime helper missing or unsafe: ' . $backend);
        }
        $old = file_get_contents($path); if ($old === false) throw new RuntimeException('Cannot read ' . $backend);
        $new = advisingScopePatch($old);
        if ($new !== $old) $plans[] = ['path'=>$path,'relative'=>$backend . '/features/school-runtime/database.php','old'=>$old,'new'=>$new];
    }
    if (!isset($options['apply'])) {
        echo json_encode(['success'=>true,'checkOnly'=>true,'files'=>array_column($plans,'relative')], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR) . PHP_EOL; exit;
    }
    $backup = $options['backup-dir'] ?? '';
    if (!$backup || (!is_dir($backup) && !mkdir($backup,0770,true))) throw new RuntimeException('Use a new --backup-dir outside the website.');
    $backup = realpath($backup);
    if (!$backup || str_starts_with($backup . '/', $target . '/')) throw new RuntimeException('Backups must be outside the website.');
    foreach ($plans as $plan) {
        if (!is_writable(dirname($plan['path']))) throw new RuntimeException('Directory is not writable: ' . $plan['relative']);
        if (file_exists($backup . '/' . $plan['relative'])) throw new RuntimeException('Backup already exists; use a new backup folder.');
    }
    foreach ($plans as $plan) {
        if (file_get_contents($plan['path']) !== $plan['old']) throw new RuntimeException('Newer teammate edits preserved: ' . $plan['relative']);
        $save = $backup . '/' . $plan['relative'];
        if (!is_dir(dirname($save)) && !mkdir(dirname($save),0770,true)) throw new RuntimeException('Cannot create backup.');
        if (file_put_contents($save,$plan['old']) !== strlen($plan['old'])) throw new RuntimeException('Cannot back up ' . $plan['relative']);
        $temp = tempnam(dirname($plan['path']), '.flow-msg-scope-');
        try {
            if (!$temp || file_put_contents($temp,$plan['new']) !== strlen($plan['new']) || !chmod($temp,fileperms($plan['path']) & 0777)) throw new RuntimeException('Cannot stage ' . $plan['relative']);
            if (file_get_contents($plan['path']) !== $plan['old']) throw new RuntimeException('Newer teammate edits preserved: ' . $plan['relative']);
            if (!rename($temp,$plan['path'])) throw new RuntimeException('Cannot install ' . $plan['relative']);
        } finally { if ($temp && is_file($temp)) unlink($temp); }
        $changed[] = $plan['relative'];
    }
    echo json_encode(['success'=>true,'changed'=>$changed,'note'=>'Only missing messaging table names were added. All other helper code is preserved.'], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Messaging scope update stopped: ' . $e->getMessage() . PHP_EOL);
    if ($changed) fwrite(STDERR, 'Already updated (safe to rerun): ' . implode(', ', $changed) . PHP_EOL); exit(1);
}
