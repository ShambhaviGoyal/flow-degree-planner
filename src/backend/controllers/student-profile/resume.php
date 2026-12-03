<?php
require_once __DIR__ . '/../../features/student-profile/http.php';
require_once __DIR__ . '/../../features/student-profile/experience.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { header('Allow: GET'); studentProfileResponse(405, ['error' => 'Method not allowed.']); }
if (!isset($_SESSION['user_id'])) studentProfileResponse(401, ['error' => 'Please log in to view a résumé.']);
if (!in_array($_SESSION['role'] ?? '', ['student', 'advisor'], true)) studentProfileResponse(403, ['error' => 'Résumé access is not available for this account.']);
$session = $_SESSION; session_write_close();
try {
    $requested = null;
    if (isset($_GET['studentId'])) {
        $requested = filter_var($_GET['studentId'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($requested === false) throw new InvalidArgumentException('Select a valid student.');
    }
    $pdo = connectCourseDatabase(); $id = profileResumeOwner($pdo, $session, $requested);
    if ($id === null || !profileExperienceAvailable($pdo)) studentProfileResponse(404, ['error' => 'Résumé not found.']);
    $q = $pdo->prepare('SELECT resume_filename,resume_data FROM student_profile_extensions WHERE student_id=?');
    $q->execute([$id]); $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || empty($row['resume_data'])) studentProfileResponse(404, ['error' => 'Résumé not found.']);
    header('Content-Type: application/pdf'); header('Content-Length: ' . strlen($row['resume_data']));
    header('Content-Disposition: inline; filename="resume.pdf"; filename*=UTF-8\'\'' . rawurlencode($row['resume_filename']));
    header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; sandbox; frame-ancestors 'none'");
    header('Cache-Control: private, no-store'); echo $row['resume_data'];
} catch (InvalidArgumentException $error) { studentProfileResponse(422, ['error' => $error->getMessage()]); }
catch (Throwable $error) { error_log('Student résumé: ' . $error->getMessage()); studentProfileResponse(503, ['error' => 'Unable to load this résumé.']); }
