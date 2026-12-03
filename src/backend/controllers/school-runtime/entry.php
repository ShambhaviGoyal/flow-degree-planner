<?php
declare(strict_types=1);
// The packager installs this as a school-local controller. It is not a UB endpoint.
$runtimePath = __DIR__ . '/../../config/school_runtime.php';
if (!is_file($runtimePath)) { http_response_code(404); exit; }
$runtime = require $runtimePath;
require_once $runtime['central_backend'] . '/features/partner-auth/http.php';
startPartnerHttpSession();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    partnerResponse(405,['success'=>false,'message'=>'Method not allowed.']);
}
partnerRequireCsrf();
try {
    $central = connectCourseDatabase();
    $account = currentPartnerAccount($central);
    if (!$account) partnerResponse(401,['success'=>false,'message'=>'Sign in to your school account.']);
    // The identity query above is authoritative. Retrieve its hash only on the server.
    $q=$central->prepare('SELECT password_hash,backup_email FROM partner_accounts WHERE registration_id=?');
    $q->execute([$account['registration_id']]);
    $account += $q->fetch(PDO::FETCH_ASSOC) ?: [];
    require_once __DIR__ . '/../../features/school-runtime/provision.php';
    if (!schoolRuntimeAccountAllowed($account,$runtime['school'])) {
        partnerResponse(403,['success'=>false,'message'=>'This account belongs to a different school.']);
    }
    $config=require $runtime['central_backend'].'/config/database_information.php';
    if(!defined('FLOW_RUNTIME_SCHOOL'))define('FLOW_RUNTIME_SCHOOL',$runtime['school']);
    require_once __DIR__.'/../../features/school-runtime/database.php';
    $pdo=new SchoolScopedPDO("mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",$config['username'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    schoolRuntimeVerifyDatabase($pdo,$runtime['school']);
    $identity=provisionSchoolRuntimeAccount($pdo,$account,$runtime['school']);
    session_write_close();
    // Card #294: the school session is stored apart from the folder UB reads.
    schoolRuntimeUseSessionStorage($runtime['school'], $runtime['session_base'] ?? null);
    // Changing the cookie name alone retains PHP's previous session ID. Clear it
    // before opening the school session so regeneration cannot delete the central login.
    session_id('');
    session_name(schoolRuntimeSessionName($runtime['school']));
    session_set_cookie_params(['path'=>$runtime['cookie_path'],'secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    session_start();session_regenerate_id(true);
    $_SESSION=$identity;
    partnerResponse(200,['success'=>true,'destination'=>$runtime['app_path'].'#/'.($identity['role']==='advisor'?'advisor-dashboard':'dashboard')]);
} catch (Throwable $error) {
    error_log('School runtime entry failed: '.get_class($error));
    partnerResponse(503,['success'=>false,'message'=>'Your school workspace is not ready. Please contact Flow.']);
}
