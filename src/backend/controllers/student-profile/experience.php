<?php
require_once __DIR__ . '/../../features/student-profile/http.php';
require_once __DIR__ . '/../../features/student-profile/experience.php';
$session = studentProfileSession(['GET', 'POST']);
try {
    $pdo = connectCourseDatabase();
    $id = profileStudentId($pdo, (int)$session['user_id'], $session['email'] ?? '');
    if ($id === null) studentProfileResponse(404, ['error' => 'Student profile not found.']);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw = $_POST['revision'] ?? null;
        if (!is_string($raw) || !preg_match('/\A(?:0|[1-9][0-9]{0,8})\z/D', $raw)) {
            throw new InvalidArgumentException('Reload your profile before saving.');
        }
        $action = $_POST['action'] ?? '';
        if (!is_string($action)) throw new InvalidArgumentException('Choose a valid profile action.');
        $value = null;
        if ($action === 'upload_resume') {
            $file = $_FILES['resume'] ?? null;
            if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK
                || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])
                || filesize($file['tmp_name']) > STUDENT_RESUME_LIMIT) {
                throw new InvalidArgumentException('Choose a PDF résumé no larger than 5 MB.');
            }
            $value = ['name' => $file['name'], 'bytes' => file_get_contents($file['tmp_name'])];
        } elseif ($action === 'save_internships') {
            $rawRows = $_POST['internships'] ?? '';
            if (!is_string($rawRows) || strlen($rawRows) > 100000) throw new InvalidArgumentException('Internship information is too large.');
            $value = json_decode($rawRows, true, 32, JSON_THROW_ON_ERROR);
        }
        $result = saveStudentExperience($pdo, $id, (int)$raw, $action, $value);
        studentProfileResponse(200, ['success' => true, 'csrfToken' => $session['profile_csrf']] + $result);
    }
    studentProfileResponse(200, ['success' => true, 'csrfToken' => $session['profile_csrf']] + readStudentExperience($pdo, $id));
} catch (StudentProfileConflict $error) {
    studentProfileResponse(409, ['error' => $error->getMessage()]);
} catch (InvalidArgumentException | JsonException $error) {
    studentProfileResponse(422, ['error' => $error instanceof JsonException ? 'Enter valid internship information.' : $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Student profile experience: ' . $error->getMessage());
    studentProfileResponse(503, ['error' => 'Unable to load or save profile experience. Please try again.']);
}
