<?php
declare(strict_types=1);
require_once __DIR__.'/../../features/partner-auth/http.php';
require_once __DIR__.'/../../features/partner-curriculum/catalog.php';
require_once __DIR__.'/../../features/partner-curriculum/review.php';
require_once __DIR__.'/../../features/partner-curriculum/student_plan.php';
require_once __DIR__.'/../../features/partner-curriculum/publish_course.php';
require_once __DIR__.'/../../features/partner-curriculum/audit.php';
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
    $year = 2026;
    if ($method === 'POST') {
        $input = partnerJsonInput();
        if (($input['action'] ?? '') === 'save-plan') {
            partnerResponse(200, ['success'=>true, 'plan'=>savePartnerStudentPlan($pdo, $account, $year, $input)]);
        }
        $action = $input['action'] ?? '';
        if (in_array($action, ['save-audit-rules', 'save-audit-progress'], true)) {
            $workspace = readPartnerCurriculum($pdo, $account, $year);
            if (!$workspace['program']) throw new InvalidArgumentException('Publish a degree first.');
            $catalog = array_column($workspace['courses'], 'credits', 'course_code');
            if ($action === 'save-audit-rules') {
                if ($account['role'] !== 'advisor') throw new DomainException('Only advisors can edit requirements.');
                $groups = partnerAuditGroups($input['groups'] ?? null, $catalog);
                $query = $pdo->prepare("UPDATE partner_degree_programs
                    SET definition_json = JSON_SET(definition_json, '$.auditGroups', JSON_EXTRACT(?, '$'))
                    WHERE school_key = ? AND catalog_year = ?");
                $query->execute([json_encode($groups, JSON_THROW_ON_ERROR), $account['school_key'], $year]);
            } else {
                $scope = partnerStudentScope($account, $year);
                $codes = partnerAuditCodes($input['completed'] ?? null, $catalog, true);
                $query = $pdo->prepare('INSERT INTO partner_audit_progress
                    (account_id, school_key, catalog_year, completed_json) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE completed_json = VALUES(completed_json)');
                $query->execute([...$scope, json_encode($codes, JSON_THROW_ON_ERROR)]);
            }
            partnerResponse(200, ['success'=>true, 'message'=>'Degree audit saved.']);
        }
        $code = $input['courseCode'] ?? '';
        if (!is_string($code)) throw new InvalidArgumentException('Choose a valid course.');
        if (($input['action'] ?? '') === 'publish-course') {
            publishPartnerCourse($pdo, $account, $year, $code, $input);
            partnerResponse(200, ['success'=>true, 'message'=>'Reviewed course published to your school catalog.']);
        }
        savePartnerCourseReview($pdo, $account, $year, $code, $input);
        partnerResponse(200, ['success'=>true, 'message'=>'Course draft saved.']);
    }
    $workspace = readPartnerCurriculum($pdo, $account, $year);
    if ($account['role'] === 'student') {
        $workspace['plan'] = readPartnerStudentPlan($pdo, $account, $year);
        $query = $pdo->prepare('SELECT completed_json FROM partner_audit_progress
            WHERE account_id = ? AND school_key = ? AND catalog_year = ?');
        $query->execute(partnerStudentScope($account, $year));
        $workspace['completed'] = json_decode($query->fetchColumn() ?: '[]', true, 16, JSON_THROW_ON_ERROR);
        $workspace['audit'] = evaluatePartnerAudit(
            $workspace['program']['definition']['auditGroups'] ?? [],
            $workspace['completed'],
            array_column($workspace['courses'], 'credits', 'course_code')
        );
    }
    if ($account['role'] === 'advisor') {
        $q = $pdo->prepare('SELECT course_code, title, credits, suggested_year, suggested_semester,
            source_url, note, verification_status, revision FROM partner_curriculum_review
            WHERE school_key = ? AND catalog_year = ? ORDER BY course_code');
        $q->execute([$account['school_key'], $year]);
        $workspace['drafts'] = $q->fetchAll(PDO::FETCH_ASSOC);
    }
    partnerResponse(200, ['success'=>true, 'workspace'=>$workspace]);
} catch (PartnerPlanConflict $error) {
    partnerResponse(409, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (DomainException $error) {
    partnerResponse(403, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (InvalidArgumentException $error) {
    partnerResponse(422, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (Throwable $error) {
    error_log('Partner workspace failed: ' . get_class($error));
    partnerResponse(503, ['success'=>false, 'message'=>'School workspace is unavailable.']);
}
