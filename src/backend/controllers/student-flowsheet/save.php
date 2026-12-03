<?php
/**
 * Flow Student Flowsheet V4: GET admission settings, POST atomically save
 * settings + multiple semester moves. No student ID may come from the client.
 */
declare(strict_types=1);
require_once __DIR__.'/../../features/validation/policy.php';
ini_set('display_errors', '0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/degree-plan/degree_plan.php';
require_once __DIR__ . '/../../features/student-flowsheet/student_flowsheet.php';

function flowsheetSaveResponse(int $code, array $body): never
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    flowsheetSaveResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$access = studentCourseAccessStatus($_SESSION);
if ($access !== null) {
    flowsheetSaveResponse($access, ['success' => false, 'message' => $access === 401 ? 'Authentication required.' : 'Student access required.']);
}
if ($method === 'POST' && !degreePlanCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    flowsheetSaveResponse(403, ['success' => false, 'message' => 'Please refresh your Degree Plan and try again.']);
}
$_SESSION['degree_plan_csrf'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['degree_plan_csrf'];
$userId = (int)$_SESSION['user_id'];
session_write_close();

try {
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) {
        flowsheetSaveResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }

    if ($method === 'GET') {
        $statement = $pdo->prepare('SELECT admission_term, admission_year FROM student_flowsheet_preferences WHERE student_id = ?');
        $statement->execute([$studentId]);
        $settings = $statement->fetch(PDO::FETCH_ASSOC);
        flowsheetSaveResponse(200, [
            'success' => true,
            'admissionTerm' => $settings['admission_term'] ?? null,
            'admissionYear' => isset($settings['admission_year']) ? (int)$settings['admission_year'] : null,
        ]);
    }

    $term = $_POST['admissionTerm'] ?? null;
    $year = $_POST['admissionYear'] ?? null;
    if (!in_array($term, ['Fall', 'Spring'], true)) {
        throw new InvalidArgumentException('Admission semester must be Fall or Spring.');
    }
    if (!is_string($year) || !preg_match('/^[0-9]{4}$/D', $year) || (int)$year > 2196) {
        throw new InvalidArgumentException('Enter a four-digit admission year no later than 2196. New years must be 2016 or later.');
    }
    $prior=$pdo->prepare('SELECT admission_term,admission_year FROM student_flowsheet_preferences WHERE student_id=?');
    $prior->execute([$studentId]); $baseline=$prior->fetch(PDO::FETCH_ASSOC);
    flowYear($year,'Admission year',$baseline['admission_year'] ?? null);
    $cohortYear = (int)$year;
    $rawMoves = $_POST['moves'] ?? null;
    if (!is_string($rawMoves) || strlen($rawMoves) > 32768) {
        throw new InvalidArgumentException('Invalid course moves.');
    }
    $moves = json_decode($rawMoves, true, 16);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($moves) || !array_is_list($moves) || count($moves) > 80) {
        throw new InvalidArgumentException('Invalid course moves.');
    }
    $validated = [];
    foreach ($moves as $move) {
        if (!is_array($move)) throw new InvalidArgumentException('Invalid course move.');
        $id = parseStudentCourseId(isset($move['id']) ? (string)$move['id'] : null);
        $yearNumber = $move['yearNumber'] ?? null;
        $semester = $move['semester'] ?? null;
        if ($id === null || !is_int($yearNumber) || $yearNumber < 1 || $yearNumber > 4
            || !in_array($semester, ['Fall', 'Spring'], true) || isset($validated[$id])) {
            throw new InvalidArgumentException('Invalid or duplicate course move.');
        }
        // The server computes actual calendar years; client-supplied years are ignored.
        $calendarYear = $cohortYear + $yearNumber - (
            $term === 'Fall' ? ($semester === 'Fall' ? 1 : 0) : 1
        );
        $validated[$id] = ['courseId' => $id, 'term' => $semester, 'year' => $calendarYear];
    }

    $rawChoices = $_POST['choices'] ?? '{}';
    if (!is_string($rawChoices) || strlen($rawChoices) > 32768) {
        throw new InvalidArgumentException('Invalid requirement choices.');
    }
    $choicesObject = json_decode($rawChoices, false, 32, JSON_THROW_ON_ERROR);
    if (!($choicesObject instanceof stdClass) || count(get_object_vars($choicesObject)) > 100) {
        throw new InvalidArgumentException('Invalid requirement choices.');
    }
    $choices = (array) $choicesObject;
    $major = flowsheetActiveMajor($pdo, $studentId);
    $programId = $major ? flowsheetDegreeProgramId($pdo, $major) : null;
    if ($choices && $programId === null) {
        throw new InvalidArgumentException('A matching advisor degree program is required.');
    }
    $pdo->beginTransaction();
    try {
        $locked=$pdo->prepare('SELECT admission_year FROM student_flowsheet_preferences WHERE student_id=? FOR UPDATE');
        $locked->execute([$studentId]); $savedYear=$locked->fetchColumn();
        flowYear($year,'Admission year',$savedYear===false ? null : $savedYear);
        $snapshot = null;
        $requirements = [];
        if ($programId !== null) {
            // Choose the correct published admission variant before the student's
            // immutable snapshot is first created. Existing snapshots remain unchanged.
            $existingSnapshot = flowsheetExistingSnapshot($pdo, $studentId, $programId);
            if ($existingSnapshot !== null && isset($existingSnapshot['admissionTerm'])
                && $existingSnapshot['admissionTerm'] !== $term) {
                throw new InvalidArgumentException('Your saved degree requirements belong to '
                    . $existingSnapshot['admissionTerm'] . ' admission. Contact your advisor to change the curriculum version.');
            }
            $snapshot = v5Snapshot($pdo, $studentId, $programId,
                flowsheetPublishedTemplate($pdo, $programId, $term));
            v5EnsurePlan($pdo, $studentId, $programId, $snapshot, $cohortYear, $term);
            $requirements = $snapshot['requirements'] ?? [];
            v5ValidateChoices($choices, $requirements, v5Choices($pdo, $studentId, $programId), $snapshot['courses'] ?? []);
        }
        if ($programId !== null) {
            v5SaveChoices($pdo, $studentId, $programId, $snapshot, $choices, $cohortYear, $term);
        }
        $getExisting = $pdo->prepare('SELECT term, year, status, grade, comments FROM student_degree_plan WHERE student_id = ? AND course_id = ? FOR UPDATE');
        foreach ($validated as $move) {
            $id = $move['courseId'];
            $getExisting->execute([$studentId, $id]);
            $old = $getExisting->fetch(PDO::FETCH_ASSOC);
            $payload = [
                'courseId' => (string)$id,
                'term' => $move['term'],
                'year' => (string)$move['year'],
                'status' => $old !== false ? (string)$old['status'] : 'planned',
                'grade' => $old !== false ? (string)($old['grade'] ?? '') : '',
                'comments' => $old !== false ? (string)($old['comments'] ?? '') : '',
            ];
            saveDegreePlanEntry($pdo, $studentId, validateDegreePlanEntry($payload, $old ?: null), $old !== false);
        }
        $prefs = $pdo->prepare('INSERT INTO student_flowsheet_preferences (student_id, admission_term, admission_year)
             VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE admission_term = VALUES(admission_term), admission_year = VALUES(admission_year)');
        $prefs->execute([$studentId, $term, $cohortYear]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    flowsheetSaveResponse(200, [
        'success' => true,
        'entries' => listDegreePlan($pdo, $studentId),
        'csrfToken' => $token,
        'admissionTerm' => $term,
        'admissionYear' => $cohortYear,
        'savedMoves' => count($validated),
        'selectedRequirements' => $programId !== null ? v5Choices($pdo, $studentId, $programId) : [],
    ]);
} catch (InvalidArgumentException $error) {
    flowsheetSaveResponse(422, ['success' => false, 'message' => $error->getMessage()]);
} catch (DegreePlanGradeLockedException $error) {
    flowsheetSaveResponse(409, ['success' => false, 'message' => $error->getMessage()]);
} catch (StudentCourseNotFoundException | DegreePlanNotFoundException $error) {
    flowsheetSaveResponse(404, ['success' => false, 'message' => 'A moved course was not found in the shared Course Catalog or your Degree Plan.']);
} catch (Throwable $error) {
    error_log('Flowsheet save error: ' . $error->getMessage());
    flowsheetSaveResponse(503, ['success' => false, 'message' => 'Could not save Flowsheet. Check the V5 database migrations and server logs.']);
}
