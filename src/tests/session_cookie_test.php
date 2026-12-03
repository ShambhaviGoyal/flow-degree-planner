<?php
// Session cookie protections: checked in separate processes because PHP locks cookie settings once output starts.
$failures = 0;
function checkCookie(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}
function cookieParams(array $server): array {
    $code = '$_SERVER = array_merge($_SERVER, ' . var_export($server, true) . ');'
        . 'require ' . var_export(realpath(__DIR__ . '/../backend/features/auth/session_cookie.php'), true) . ';'
        . 'configureSessionCookie(); echo json_encode(session_get_cookie_params());';
    return json_decode((string)shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -r ' . escapeshellarg($code)), true) ?? [];
}

// Bug: a script (XSS), or another website's request, can use the login cookie
$secure = cookieParams(['HTTPS' => 'on']);
checkCookie(($secure['httponly'] ?? false) === true, 'login cookie is HttpOnly so page scripts cannot read it');
checkCookie(($secure['samesite'] ?? '') === 'Lax', 'login cookie is SameSite=Lax so other sites cannot send it with forged requests');
checkCookie(($secure['secure'] ?? false) === true, 'login cookie is Secure when the page is served over https');
checkCookie(($secure['path'] ?? '') === '/' && ($secure['lifetime'] ?? -1) === 0, 'login cookie stays a session cookie for the whole site');

// Bug: Secure breaks login on plain http (local development)
$plain = cookieParams([]);
checkCookie(($plain['secure'] ?? true) === false, 'login cookie is not Secure on plain http so local login still works');
checkCookie(($plain['httponly'] ?? false) === true && ($plain['samesite'] ?? '') === 'Lax', 'HttpOnly and SameSite still apply on plain http');
checkCookie((cookieParams(['HTTPS' => 'off'])['secure'] ?? true) === false, 'HTTPS=off is treated as plain http');

// Bug: a file that creates a login session forgets the protections or applies them too late
foreach (['controllers/auth/login.php', 'controllers/student-registration/student-create-account.php'] as $file) {
    $code = file_get_contents(__DIR__ . '/../backend/' . $file);
    $configured = strpos($code, 'configureSessionCookie();');
    $started = strpos($code, 'session_start()');
    checkCookie($configured !== false && $started !== false && $configured < $started, "$file sets the cookie protections before the session starts");
    checkCookie(strpos($code, 'session_regenerate_id(true)') !== false, "$file still issues a fresh session id at login");
}
exit($failures === 0 ? 0 : 1);
