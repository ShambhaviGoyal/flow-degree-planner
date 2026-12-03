<?php
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/auth/logout.php';

// POST only, so a link or image on another site cannot log someone out.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['success'=>false, 'message'=>'Method not allowed.']);
    exit;
}

// Logging out is always allowed, even when the session has already ended.
endUserSession();
echo json_encode(['success'=>true, 'message'=>'You have successfully logged out.']);
