<?php
declare(strict_types=1);
require_once __DIR__ . '/scope.php';
ini_set('display_errors','0');
// This file is used only in a packaged school backend, never in the UB backend.
$runtime = require __DIR__ . '/../../config/school_runtime.php';
$school = $runtime['school'] ?? '';
if(!defined('FLOW_RUNTIME_SCHOOL'))define('FLOW_RUNTIME_SCHOOL',$school);
require_once __DIR__.'/database.php';
if (!isset(FLOW_SCHOOL_DIRECTORY[$school])) throw new RuntimeException('Unknown school deployment.');
if (session_status() === PHP_SESSION_NONE) {
    // Card #294: keep school sessions out of the folder UB reads.
    try {
        // 'session_base' in config/school_runtime.php can name another private folder outside the web root.
        schoolRuntimeUseSessionStorage($school, $runtime['session_base'] ?? null);
    } catch (Throwable $error) {
        error_log('School session storage unavailable: ' . get_class($error));
        http_response_code(503);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'message' => 'Your school workspace is not ready. Please contact Flow.']);
        exit;
    }
    session_name(schoolRuntimeSessionName($school));
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'path' => $runtime['cookie_path'], 'secure' => true,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
}
session_start();
// PHP shares its session storage across cookie names. Reject a valid UB/other-school
// session ID supplied under this school's cookie instead of trusting its user_id.
if (($_SESSION['school'] ?? null) !== $school) {
    session_regenerate_id(false);
    $_SESSION = ['school' => $school];
}
// Prevent anonymous access to the canonical UB registration/login endpoints in this runtime.
$script = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
foreach (['/controllers/auth/login.php', '/controllers/student-registration/', '/controllers/advisor-registration/', '/controllers/password-recovery/'] as $blocked) {
    if (str_contains($script, $blocked)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'message' => 'Use school registration or school password recovery.']);
        exit;
    }
}
if (str_ends_with($script,'/controllers/auth/logout.php')) {
    require_once __DIR__.'/logout.php';
    serveSchoolLogout();
}
if (str_ends_with($script,'/controllers/advisor-dashboard/advisor-home.php')) {
    require_once __DIR__.'/dashboard.php';
    serveSchoolAdvisorDashboard();
}
