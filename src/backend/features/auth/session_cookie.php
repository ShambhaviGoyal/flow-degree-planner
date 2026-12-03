<?php
/**
 * Session cookie protections, applied before a login session is started:
 * HttpOnly keeps scripts from reading the cookie, SameSite stops other sites from sending it
 * with their requests, and Secure keeps it off plain http when the page is served over https.
 */
function configureSessionCookie(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
