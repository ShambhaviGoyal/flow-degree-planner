<?php
declare(strict_types=1);
require_once __DIR__.'/../../features/partner-auth/http.php';
startPartnerHttpSession();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'POST') {
    partnerRequireCsrf();
    $_SESSION = [];
    session_destroy();
    partnerResponse(200, ['success'=>true]);
}
if ($method !== 'GET') {
    header('Allow: GET, POST');
    partnerResponse(405, ['success'=>false, 'message'=>'Method not allowed.']);
}
try {
    $account = currentPartnerAccount(connectCourseDatabase());
    if (!$account) partnerResponse(401, ['success'=>false, 'message'=>'Sign in to your school workspace.']);
    partnerResponse(200, ['success'=>true, 'account'=>[
        'school'=>$account['school_key'], 'role'=>$account['role'], 'email'=>$account['school_email'],
        'profile'=>json_decode($account['profile_json'], true, 16, JSON_THROW_ON_ERROR),
    ], 'csrfToken'=>$_SESSION['partner_csrf'], 'runtimeReady'=>partnerSchoolRuntimeReady(connectCourseDatabase(),$account['school_key'])]);
} catch (Throwable $error) {
    error_log('Partner session failed: ' . get_class($error));
    partnerResponse(503, ['success'=>false, 'message'=>'School workspace is unavailable.']);
}
