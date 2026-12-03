<?php

require_once __DIR__ . '/course_catalog.php';

class StudentCourseNotFoundException extends RuntimeException
{
}

class StudentFavoriteConflictException extends RuntimeException
{
}

class StudentFavoriteNotFoundException extends RuntimeException
{
}

/** Student course operations require a real student login, never a demo ID. */
function studentCourseAccessStatus(array $session): ?int
{
    $userId = filter_var($session['user_id'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]);
    if ($userId === false || $userId === null) return 401;
    return ($session['role'] ?? '') === 'student' ? null : 403;
}

function studentCourseCsrfValid(array $session, string $token): bool
{
    return isset($session['course_favorites_csrf'])
        && is_string($session['course_favorites_csrf'])
        && hash_equals($session['course_favorites_csrf'], $token);
}

/** The only accepted student identity is the one linked to the session user. */
function studentIdForCourseUser(PDO $pdo, int $userId): ?int
{
    $statement = $pdo->prepare('SELECT student_id FROM students WHERE user_id = ?');
    $statement->execute([$userId]);
    $id = $statement->fetchColumn();
    return $id === false ? null : (int)$id;
}

function parseStudentCourseId(mixed $value): ?int
{
    if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value)) return null;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

/** Use the advisor's field formatter, retaining SQL NULL for student descriptions. */
function formatStudentCourse(array $row): array
{
    $course = formatCourse($row);
    $course['description'] = $row['description'];
    $course['isFavorite'] = $row['favorite_course_id'] !== null;
    return $course;
}

function listStudentCourses(PDO $pdo, int $studentId, bool $favoritesOnly = false): array
{
    $sql = 'SELECT c.*, f.course_id AS favorite_course_id
        FROM courses AS c
        LEFT JOIN student_course_favorites AS f
            ON f.course_id = c.course_id AND f.student_id = ?';
    if ($favoritesOnly) $sql .= ' WHERE f.course_id IS NOT NULL';
    $sql .= ' ORDER BY c.course_code';
    $statement = $pdo->prepare($sql);
    $statement->execute([$studentId]);
    return array_map('formatStudentCourse', $statement->fetchAll(PDO::FETCH_ASSOC));
}

function studentCourseExists(PDO $pdo, int $courseId): bool
{
    $statement = $pdo->prepare('SELECT 1 FROM courses WHERE course_id = ?');
    $statement->execute([$courseId]);
    return $statement->fetchColumn() !== false;
}

function studentFavoriteExists(PDO $pdo, int $studentId, int $courseId): bool
{
    $statement = $pdo->prepare(
        'SELECT 1 FROM student_course_favorites WHERE student_id = ? AND course_id = ?'
    );
    $statement->execute([$studentId, $courseId]);
    return $statement->fetchColumn() !== false;
}

function addStudentCourseFavorite(PDO $pdo, int $studentId, int $courseId): void
{
    if (!studentCourseExists($pdo, $courseId)) throw new StudentCourseNotFoundException();
    if (studentFavoriteExists($pdo, $studentId, $courseId)) throw new StudentFavoriteConflictException();
    try {
        $statement = $pdo->prepare(
            'INSERT INTO student_course_favorites (student_id, course_id) VALUES (?, ?)'
        );
        $statement->execute([$studentId, $courseId]);
    } catch (PDOException $error) {
        // Handle a concurrent favorite or course deletion without exposing SQL errors.
        if ($error->getCode() === '23000') {
            if (studentFavoriteExists($pdo, $studentId, $courseId)) {
                throw new StudentFavoriteConflictException();
            }
            if (!studentCourseExists($pdo, $courseId)) throw new StudentCourseNotFoundException();
        }
        throw $error;
    }
}

function removeStudentCourseFavorite(PDO $pdo, int $studentId, int $courseId): void
{
    $statement = $pdo->prepare(
        'DELETE FROM student_course_favorites WHERE student_id = ? AND course_id = ?'
    );
    $statement->execute([$studentId, $courseId]);
    if ($statement->rowCount() === 0) throw new StudentFavoriteNotFoundException();
}
