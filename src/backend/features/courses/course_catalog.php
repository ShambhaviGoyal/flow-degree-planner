<?php
require_once __DIR__.'/../validation/policy.php';

require_once __DIR__ . '/../notifications/events.php';

class DuplicateCourseException extends RuntimeException
{
}

class CourseNotFoundException extends RuntimeException
{
}

// Advisors and admins are the same audience for catalog management.
const COURSE_MANAGER_ROLES = ['advisor', 'admin'];

function courseResponse(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

/** Returns 401 when nobody is logged in, 403 for other roles, or null when allowed. */
function courseAccessStatus(array $session): ?int
{
    if (!isset($session['user_id'])) return 401;
    return in_array($session['role'] ?? '', COURSE_MANAGER_ROLES, true) ? null : 403;
}

/** Per-session secret that add, edit and delete requests must send back, so other sites cannot forge them. */
function courseManagementToken(array &$session): string
{
    if (!isset($session['course_management_csrf']) || !is_string($session['course_management_csrf'])) {
        $session['course_management_csrf'] = bin2hex(random_bytes(32));
    }
    return $session['course_management_csrf'];
}

function courseManagementCsrfValid(array $session, $token): bool
{
    return is_string($token) && $token !== ''
        && isset($session['course_management_csrf'])
        && is_string($session['course_management_csrf'])
        && hash_equals($session['course_management_csrf'], $token);
}

function courseAccessMessage(int $status): string
{
    return $status === 401
        ? 'Please log in as an advisor to manage courses.'
        : 'Only advisors can manage courses.';
}

function validateCourse(array $input): array
{
    $labels = ['courseCode'=>'Course ID', 'title'=>'Course title', 'credits'=>'Credits',
        'professor'=>'Professor', 'meetingTime'=>'Time', 'location'=>'Location'];
    $limits = ['courseCode'=>20, 'title'=>150, 'professor'=>100, 'meetingTime'=>50, 'location'=>100];
    $data = [];
    foreach ($labels as $key => $label) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8')) throw new InvalidArgumentException("Invalid value for $label.");
        $data[$key] = trim(preg_replace('/\s+/', ' ', $value));
    }
    foreach (['courseCode', 'title', 'credits'] as $requiredField) {
        if ($data[$requiredField] === '') {
            throw new InvalidArgumentException(
                'Course ID, title, and credits are required.'
            );
        }
    }
    foreach ($limits as $key => $limit) {
        if (mb_strlen($data[$key]) > $limit) {
            throw new InvalidArgumentException("{$labels[$key]} must be $limit characters or fewer.");
        }
    }
    // Store codes in one canonical form so "cse115" and "CSE 115" are the same course.
    if (!preg_match('/^([A-Z]{2,4}) ?([0-9]{3}[A-Z]?)$/', strtoupper($data['courseCode']), $match)) {
        throw new InvalidArgumentException('Enter a course ID like CSE 115.');
    }
    $data['courseCode'] = $match[1] . ' ' . $match[2];
    if (!preg_match('/^[0-9]{1,2}$/', $data['credits']) || (int)$data['credits'] < 1 || (int)$data['credits'] > 12) {
        throw new InvalidArgumentException('Credits must be a whole number from 1 to 12.');
    }
    $data['credits'] = (int)$data['credits'];
    // Description is optional free text; keep its line breaks.
    $description = $input['description'] ?? '';
    if (!is_string($description)) throw new InvalidArgumentException('Invalid value for Description.');
    $data['description'] = trim($description);
    if (mb_strlen($data['description']) > 2000) {
        throw new InvalidArgumentException('Description must be 2000 characters or fewer.');
    }
    foreach (['professor', 'meetingTime', 'location'] as $field) {
        if ($data[$field] === '') {
            $data[$field] = null;
        }
    }

    return $data;
}

function connectCourseDatabase(): PDO
{
    $configPath = dirname(__DIR__, 2) . '/config/database_information.php';
    if (!file_exists($configPath)) throw new RuntimeException('Database configuration is unavailable.');
    $config = require $configPath;
    return new PDO(
        "mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]
    );
}

function formatCourse(array $row): array
{
    return [
        'id' => (int)$row['course_id'],
        'courseCode' => $row['course_code'],
        'title' => $row['title'],
        'credits' => $row['credits'] + 0,
        'professor' => $row['professor'] ?? '',
        'meetingTime' => $row['meeting_time'] ?? '',
        'location' => $row['location'] ?? '',
        'description' => $row['description'] ?? '',
    ];
}

/** Inserts a validated course; the unique course_code key rejects duplicates. */
function addCourse(PDO $pdo, array $data, int $userId): array
{
    try {
        $query = $pdo->prepare('INSERT INTO courses
            (course_code, title, credits, professor, meeting_time, location, description, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $query->execute([$data['courseCode'], $data['title'], $data['credits'],
            $data['professor'], $data['meetingTime'], $data['location'],
            $data['description'] === '' ? null : $data['description'], $userId]);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') throw new DuplicateCourseException('This course already exists.');
        throw $error;
    }
    return formatCourse([
        'course_id' => $pdo->lastInsertId(), 'course_code' => $data['courseCode'],
        'title' => $data['title'], 'credits' => $data['credits'], 'professor' => $data['professor'],
        'meeting_time' => $data['meetingTime'], 'location' => $data['location'],
        'description' => $data['description'],
    ]);
}

function parseCourseId($value): int
{
    if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,9}$/', $value)) {
        throw new InvalidArgumentException('Choose a course from the catalog.');
    }
    return (int)$value;
}

function requireCourseExists(PDO $pdo, int $courseId): void
{
    $query = $pdo->prepare('SELECT 1 FROM courses WHERE course_id = ?');
    $query->execute([$courseId]);
    if ($query->fetchColumn() === false) throw new CourseNotFoundException('This course no longer exists.');
}

/** Replaces every field of an existing course; the new course ID must not belong to another course. */
function updateCourse(PDO $pdo, int $courseId, array $data): array
{
    requireCourseExists($pdo, $courseId);
    // Students who saved this course are told what changed, so the saved details are read first.
    $before = null;
    if (notificationsAvailable($pdo)) {
        $query = $pdo->prepare('SELECT course_code, title, credits, professor, meeting_time, location, description FROM courses WHERE course_id = ?');
        $query->execute([$courseId]);
        $before = $query->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    try {
        $query = $pdo->prepare('UPDATE courses SET course_code = ?, title = ?, credits = ?, professor = ?,
            meeting_time = ?, location = ?, description = ? WHERE course_id = ?');
        $query->execute([$data['courseCode'], $data['title'], $data['credits'],
            $data['professor'], $data['meetingTime'], $data['location'],
            $data['description'] === '' ? null : $data['description'], $courseId]);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') throw new DuplicateCourseException('Another course already uses this course ID.');
        throw $error;
    }
    if ($before) notifyQuietly(fn() => notifyFavoritedCourseUpdated($pdo, $courseId, $before, $data));
    return formatCourse([
        'course_id' => $courseId, 'course_code' => $data['courseCode'],
        'title' => $data['title'], 'credits' => $data['credits'], 'professor' => $data['professor'],
        'meeting_time' => $data['meetingTime'], 'location' => $data['location'],
        'description' => $data['description'],
    ]);
}

/** Deletes a course; the database also removes it from favorites and degree programs. */
function deleteCourse(PDO $pdo, int $courseId): void
{
    $query = $pdo->prepare('DELETE FROM courses WHERE course_id = ?');
    $query->execute([$courseId]);
    if ($query->rowCount() === 0) throw new CourseNotFoundException('This course no longer exists.');
}

function listCourses(PDO $pdo): array
{
    $rows = $pdo->query('SELECT course_id, course_code, title, credits, professor, meeting_time, location,
        description FROM courses ORDER BY course_code')->fetchAll(PDO::FETCH_ASSOC);
    return array_map('formatCourse', $rows);
}
