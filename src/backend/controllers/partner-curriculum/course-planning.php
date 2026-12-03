<?php
declare(strict_types=1);
require_once __DIR__.'/../../features/partner-auth/http.php';
require_once __DIR__.'/../../features/partner-curriculum/course_planning.php';

startPartnerHttpSession();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    partnerResponse(405, ['success'=>false, 'message'=>'Method not allowed.']);
}
if ($method === 'POST') partnerRequireCsrf();
try {
    $pdo = connectCourseDatabase();
    $account = currentPartnerAccount($pdo);
    if (!$account) partnerResponse(401, ['success'=>false, 'message'=>'Sign in to your school workspace.']);
    $scope = [$account['school_key'], 2026];
    if ($method === 'POST') updatePartnerCoursePlanning($pdo, $account, $scope, partnerJsonInput());
    partnerResponse(200, ['success'=>true, 'csrfToken'=>$_SESSION['partner_csrf']]
        + readPartnerCoursePlanning($pdo, $account, $scope));
} catch (DomainException $error) {
    partnerResponse(403, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (InvalidArgumentException $error) {
    partnerResponse(422, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (Throwable $error) {
    error_log('Partner course planning failed: '.get_class($error));
    partnerResponse(503, ['success'=>false, 'message'=>'School course planning is unavailable.']);
}
