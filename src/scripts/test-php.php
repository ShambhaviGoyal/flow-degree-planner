<?php
// Run each standalone suite in its own process to avoid global name collisions.
$failed = false;
foreach (glob(__DIR__ . '/../tests/*_test.php') as $file) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file), $status);
    $failed = $failed || $status !== 0;
}
exit($failed ? 1 : 0);
