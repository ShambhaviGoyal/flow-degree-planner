<?php

/** End the current login session for any role and expire its cookie. */
function endUserSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies') && !headers_sent()) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $cookie['path'], $cookie['domain'],
            $cookie['secure'], $cookie['httponly']);
    }
    session_destroy();
}
