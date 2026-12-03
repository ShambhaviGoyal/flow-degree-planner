<?php
declare(strict_types=1);
require_once __DIR__.'/../../features/partner-auth/http.php';
startPartnerHttpSession();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'GET') {
    partnerResponse(200, ['success'=>true, 'csrfToken'=>$_SESSION['partner_csrf']]);
}
if ($method !== 'POST') {
    header('Allow: GET, POST');
    partnerResponse(405, ['success'=>false, 'message'=>'Method not allowed.']);
}
partnerRequireCsrf();
$input = partnerJsonInput();
try {
    $pdo = connectCourseDatabase();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
    if (!partnerAttemptAllowed($pdo, 'login-ip', $ip, 25) ||
        !partnerAttemptAllowed($pdo, 'login-email', $email, 8)) {
        partnerResponse(429, ['success'=>false, 'message'=>'Too many attempts. Try again later.']);
    }
    $identity = authenticatePartnerAccount($pdo, $input);
    if (!$identity) partnerResponse(401, ['success'=>false, 'message'=>'Sign-in failed. Check your details and account approval.']);
    session_regenerate_id(true);
    $_SESSION = ['flow_partner_session'=>true, 'partner_account_id'=>$identity['registration_id'], 'partner_csrf'=>bin2hex(random_bytes(32))];
    $runtimeReady=false;
    if(is_file(dirname(__DIR__,3).'/schools/'.$identity['school_key'].'/backend/controllers/school-runtime/entry.php')){
        try{$q=$pdo->prepare('SELECT active FROM flow_partner_schools WHERE school_key=?');$q->execute([$identity['school_key']]);$runtimeReady=(int)$q->fetchColumn()===1;}catch(PDOException $e){$runtimeReady=false;}
    }
    partnerResponse(200, ['success'=>true, 'role'=>$identity['role'], 'runtimeReady'=>$runtimeReady]);
} catch (Throwable $error) {
    error_log('Partner sign-in failed: ' . get_class($error));
    partnerResponse(503, ['success'=>false, 'message'=>'School sign-in is unavailable. Try again later.']);
}
