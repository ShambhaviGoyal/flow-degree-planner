<?php
declare(strict_types=1);

require_once __DIR__ . '/sign_in.php';
require_once __DIR__ . '/../courses/course_catalog.php';

function partnerResponse(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

function startPartnerHttpSession(): void
{
    $flag = getenv('FLOW_PARTNER_SCHOOLS');
    if ($flag === false) {
        $file = __DIR__ . '/../../config/partner_schools.php';
        $flag = is_file($file) && (require $file) === true ? '1' : '0';
    }
    if ($flag !== '1') {
        partnerResponse(503, ['success'=>false, 'message'=>'Partner-school access is not available yet.']);
    }
    // A distinct cookie and distinct account keys keep legacy UB controllers out of this session.
    session_name('FLOWPARTNERSESSID');
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'path'=>'/', 'httponly'=>true, 'secure'=>true, 'samesite'=>'Lax',
    ]);
    session_start();
    // Never reuse or delete an existing legacy session if its ID was supplied under the partner cookie.
    if (($_SESSION['flow_partner_session'] ?? false) !== true) {
        session_regenerate_id(false);
        $_SESSION = ['flow_partner_session'=>true];
    }
    $_SESSION['partner_csrf'] ??= bin2hex(random_bytes(32));
}

function partnerRequireCsrf(): void
{
    if (!hash_equals($_SESSION['partner_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        partnerResponse(403, ['success'=>false, 'message'=>'Reload the school sign-in page and try again.']);
    }
}

function partnerJsonInput(): array
{
    $body = file_get_contents('php://input', false, null, 0, 32769);
    if ($body === false || strlen($body) > 32768) {
        partnerResponse(422, ['success'=>false, 'message'=>'Invalid request.']);
    }
    try {
        $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        $data = null;
    }
    if (!is_array($data)) partnerResponse(422, ['success'=>false, 'message'=>'Invalid request.']);
    return $data;
}

/** Atomic fixed-window limit across browser sessions. */
function partnerAttemptAllowed(PDO $pdo, string $action, string $identity, int $limit): bool
{
    $bucket = hash('sha256', $action . ':' . $identity);
    $window = intdiv(time(), 900);
    $pdo->beginTransaction();
    try {
        $upsert = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'ON CONFLICT(bucket, window_id) DO UPDATE SET attempts = MIN(attempts + 1, 65535)'
            : 'ON DUPLICATE KEY UPDATE attempts = LEAST(attempts + 1, 65535)';
        $query = $pdo->prepare('INSERT INTO partner_request_limits (bucket, window_id, attempts)
            VALUES (?, ?, 1) ' . $upsert);
        $query->execute([$bucket, $window]);
        $query = $pdo->prepare('SELECT attempts FROM partner_request_limits WHERE bucket = ? AND window_id = ?');
        $query->execute([$bucket, $window]);
        $allowed = (int)$query->fetchColumn() <= $limit;
        $pdo->commit();
        return $allowed;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function currentPartnerAccount(PDO $pdo): ?array
{
    $id = $_SESSION['partner_account_id'] ?? null;
    if (!is_string($id)) return null;
    $query = $pdo->prepare('SELECT registration_id, school_key, role, school_email, profile_json,
        backup_verified_at, affiliation_approved_at FROM partner_accounts
        WHERE registration_id = ? AND backup_verified_at IS NOT NULL AND affiliation_approved_at IS NOT NULL');
    $query->execute([$id]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if ($row && ($_SERVER['REQUEST_METHOD']??'')==='POST' && str_contains(str_replace('\\','/',$_SERVER['SCRIPT_FILENAME']??''),'/controllers/partner-curriculum/') && partnerSchoolRuntimeReady($pdo,$row['school_key'],true)) {
        partnerResponse(409,['success'=>false,'message'=>'This previous workspace is read-only. Open your current school workspace to make changes.']);
    }
    return $row ?: null;
}

/** Old partner records remain readable after cutover; all new writes use the shared app. */
function partnerSchoolRuntimeReady(PDO $pdo,string $school,bool $includeInstalling=false): bool
{
    // Old writes and the installer share a connection-scoped lock. A transition
    // cannot snapshot an old plan while another request is changing it.
    if($includeInstalling&&$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'){
        if((int)$pdo->query("SELECT GET_LOCK('flow_partner_runtime_install',0)")->fetchColumn()!==1)return true;
    }
    try{$q=$pdo->prepare('SELECT active FROM flow_partner_schools WHERE school_key=?');$q->execute([$school]);$state=(int)$q->fetchColumn();return $state===1||($includeInstalling&&$state===2);}
    catch(PDOException $e){if($e->getCode()==='42S02'||($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'&&str_contains($e->getMessage(),'no such table')))return false;throw $e;}
}
