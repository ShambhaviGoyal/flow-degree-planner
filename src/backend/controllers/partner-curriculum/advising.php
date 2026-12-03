<?php
declare(strict_types=1);
require_once __DIR__.'/../../features/partner-auth/http.php';
require_once __DIR__.'/../../features/partner-curriculum/advising.php';
startPartnerHttpSession();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method,['GET','POST'],true)) {
    header('Allow: GET, POST');
    partnerResponse(405,['success'=>false,'message'=>'Method not allowed.']);
}
if ($method==='POST') partnerRequireCsrf();
try {
    $pdo = connectCourseDatabase();
    $account = currentPartnerAccount($pdo);
    if (!$account) partnerResponse(401,['success'=>false,'message'=>'Sign in to your school workspace.']);
    $now = time();
    if ($method==='POST') updatePartnerAdvising($pdo,$account,partnerJsonInput(),$now);
    partnerResponse(200,['success'=>true,'advising'=>listPartnerAdvising($pdo,$account,$now)]);
} catch (PartnerAdvisingConflict $e) {
    partnerResponse(409,['success'=>false,'message'=>$e->getMessage()]);
} catch (DomainException $e) {
    partnerResponse(403,['success'=>false,'message'=>$e->getMessage()]);
} catch (InvalidArgumentException $e) {
    partnerResponse(422,['success'=>false,'message'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('Partner advising failed: '.get_class($e));
    partnerResponse(503,['success'=>false,'message'=>'School advising is unavailable.']);
}
