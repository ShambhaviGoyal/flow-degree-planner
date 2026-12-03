<?php
declare(strict_types=1);
require_once __DIR__.'/../../features/partner-auth/http.php';
startPartnerHttpSession();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'GET') partnerResponse(200, ['success'=>true, 'csrfToken'=>$_SESSION['partner_csrf']]);
if ($method !== 'POST') {
    header('Allow: GET, POST');
    partnerResponse(405, ['success'=>false, 'message'=>'Method not allowed.']);
}
partnerRequireCsrf();
$input = partnerJsonInput();
try {
    $pdo = connectCourseDatabase();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (($input['action'] ?? '') === 'verify') {
        $id = $_SESSION['partner_registration_id'] ?? '';
        $code = $input['code'] ?? '';
        if (!is_string($code) || !verifyPartnerBackupEmail($pdo, $id, $code, time())) {
            partnerResponse(422, ['success'=>false, 'message'=>'The code is invalid, expired, or has too many attempts.']);
        }
        unset($_SESSION['partner_registration_id']);
        partnerResponse(200, ['success'=>true, 'message'=>'Backup email verified. Your school affiliation is pending approval.']);
    }
    if (!in_array($input['action'] ?? '', ['start', 'resend'], true)) {
        partnerResponse(422, ['success'=>false, 'message'=>'Choose a valid registration action.']);
    }
    // Reuse the sender already configured for Flow password recovery.
    $config = require __DIR__ . '/../../config/database_information.php';
    $sender = trim((string)(getenv('FLOW_PARTNER_MAIL_FROM') ?: ($config['mail_from'] ?? '')));
    if (!$sender || !filter_var($sender, FILTER_VALIDATE_EMAIL)) {
        partnerResponse(503, ['success'=>false, 'message'=>'School registration email is unavailable.']);
    }
    $sendCode = static fn(string $email, string $code): bool => mail(
        $email, 'Your Flow backup email verification code',
        "Your verification code is: $code\nIt expires in 10 minutes.",
        ['From'=>$sender, 'Content-Type'=>'text/plain; charset=UTF-8']
    );
    if (!partnerAttemptAllowed($pdo, 'register-ip', $ip, 10)) {
        partnerResponse(429, ['success'=>false, 'message'=>'Too many requests. Try again later.']);
    }
    if ($input['action'] === 'resend') {
        $id = $_SESSION['partner_registration_id'] ?? '';
        if (!partnerAttemptAllowed($pdo, 'register-resend', $id, 3) ||
            !resendPartnerVerification($pdo, $id, $sendCode, time())) {
            partnerResponse(429, ['success'=>false, 'message'=>'No pending verification, or a code was sent recently. Try again later.']);
        }
    } else {
        $backup = is_string($input['backupEmail'] ?? null) ? strtolower(trim($input['backupEmail'])) : '';
        if (!partnerAttemptAllowed($pdo, 'register-backup', $backup, 3)) {
            partnerResponse(429, ['success'=>false, 'message'=>'Too many requests. Try again later.']);
        }
        $_SESSION['partner_registration_id'] = startPartnerVerification($pdo, $input, $sendCode, time());
    }
    partnerResponse(202, ['success'=>true, 'message'=>'Check your backup email for a verification code.']);
} catch (InvalidArgumentException $error) {
    partnerResponse(422, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (PDOException $error) {
    if (($error->errorInfo[1] ?? null) === 1062) {
        partnerResponse(409, ['success'=>false, 'message'=>'Registration already exists. Contact Flow for help.']);
    }
    error_log('Partner registration database error: ' . $error->getCode());
    partnerResponse(503, ['success'=>false, 'message'=>'School registration is unavailable.']);
} catch (Throwable $error) {
    error_log('Partner registration failed: ' . get_class($error));
    partnerResponse(503, ['success'=>false, 'message'=>'School registration is unavailable.']);
}
