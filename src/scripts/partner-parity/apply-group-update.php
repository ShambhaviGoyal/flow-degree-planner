<?php
// Install only reviewed school backend files; default is a dry run.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$options = getopt('', ['target:', 'files:', 'apply']);
$target = realpath($options['target'] ?? '');
$files = realpath($options['files'] ?? '');
if (!$target || !$files || !is_file($files.'/manifest.json')) exit("Provide the existing school --target and staged --files folder.\n");
$manifest = json_decode(file_get_contents($files.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
if (!in_array($manifest['school'] ?? '', ['buffalo-state','stony-brook','binghamton'], true)) exit("Unknown school.\n");
$lines = []; $status = 0;
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($files.'/check-group-update.php').' --target='.escapeshellarg($target).' --files='.escapeshellarg($files).' 2>&1', $lines, $status);
if ($status !== 0 || !in_array('File baseline and school storage checks passed. No files or records changed.', $lines, true)) exit(implode("\n", $lines)."\nStopped; no live files changed.\n");
function checkedPath(string $root, string $relative): string {
    if (!preg_match('~\Abackend/(?:controllers|features|config)/[A-Za-z0-9_./-]+\z~D', $relative) || str_contains($relative, '..')) throw new RuntimeException('Invalid manifest path');
    $path = $root.'/'.$relative;
    $cursor = $root;
    foreach (explode('/', $relative) as $part) { $cursor .= '/'.$part; if (is_link($cursor)) throw new RuntimeException('Symlink target preserved: '.$relative); }
    return $path;
}
function replaceSchoolFile(string $dest, string $bytes, int $mode): void {
    $temporary = tempnam(dirname($dest), '.flow-group-');
    if ($temporary === false) throw new RuntimeException('Cannot stage '.$dest);
    try {
        if (file_put_contents($temporary, $bytes) !== strlen($bytes) || !chmod($temporary, $mode) || !rename($temporary, $dest)) throw new RuntimeException('Cannot replace '.$dest);
    } finally { if (is_file($temporary)) unlink($temporary); }
}
$pending = [];
try {
    foreach ($manifest['files'] as $relative => $hashes) {
        $dest = checkedPath($target, $relative);
        $source = checkedPath($files, $relative);
        if (!is_file($source) || hash_file('sha256', $source) !== $hashes['after']) throw new RuntimeException('Prepared file changed: '.$relative);
        $actual = is_file($dest) ? hash_file('sha256', $dest) : null;
        if (!in_array($actual, [$hashes['before'], $hashes['after']], true)) throw new RuntimeException('Live changes preserved: '.$relative);
        if ($actual === $hashes['after']) continue;
        $parent = dirname($dest);
        while (!is_dir($parent)) $parent = dirname($parent);
        if (!is_writable($parent)) throw new RuntimeException('Directory permission needed: '.$relative);
        if (is_file($dest) && ((fileperms($parent) & 01000) !== 0) && function_exists('posix_geteuid') && fileowner($parent) !== posix_geteuid() && fileowner($dest) !== posix_geteuid()) throw new RuntimeException('Sticky directory prevents replacement: '.$relative);
        $pending[$relative] = ['dest'=>$dest, 'source'=>$source, 'before'=>$actual, 'mode'=>is_file($dest) ? (fileperms($dest) & 0666) : 0664];
    }
} catch (Throwable $error) { exit($error->getMessage()."\nStopped; no live files changed.\n"); }
if (!isset($options['apply'])) exit(count($pending)." files ready. No files changed. Add --apply to deploy.\n");
if (!$pending) exit("All listed school backend files are already up to date.\n");
umask(0002);
$backup = $files.'/backup-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
$installed = [];
try {
    // Complete every backup before replacing any live file.
    foreach ($pending as $relative => $item) {
        if (!is_file($item['dest'])) continue;
        $saved = $backup.'/'.$relative;
        if (!is_dir(dirname($saved)) && !mkdir(dirname($saved), 0700, true)) throw new RuntimeException('Cannot create backup');
        if (!copy($item['dest'], $saved) || hash_file('sha256', $saved) !== $item['before']) throw new RuntimeException('Backup failed or live file changed: '.$relative);
    }
    foreach ($pending as $relative => $item) {
        $actual = is_file($item['dest']) ? hash_file('sha256', $item['dest']) : null;
        if ($actual !== $item['before']) throw new RuntimeException('Concurrent live change preserved: '.$relative);
        if (!is_dir(dirname($item['dest'])) && !mkdir(dirname($item['dest']), 0775, true)) throw new RuntimeException('Cannot create destination directory');
        replaceSchoolFile($item['dest'], file_get_contents($item['source']), $item['mode']);
        $installed[$relative] = $item;
    }
} catch (Throwable $error) {
    echo $error->getMessage()."\n";
    foreach (array_reverse($installed, true) as $relative => $item) {
        try {
            if (hash_file('sha256', $item['dest']) !== $manifest['files'][$relative]['after']) { echo "Concurrent change preserved; review $relative\n"; continue; }
            if ($item['before'] === null) unlink($item['dest']);
            else replaceSchoolFile($item['dest'], file_get_contents($backup.'/'.$relative), $item['mode']);
        } catch (Throwable $rollback) { echo "Manual restore needed: $relative from $backup\n"; }
    }
    exit("Deployment stopped. Backup: $backup\n");
}
echo count($installed)." school backend files updated. Backup: $backup\nUB, frontend files, and database records unchanged.\n";
