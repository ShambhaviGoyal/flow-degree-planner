<?php
declare(strict_types=1);
require_once __DIR__ . '/../student-profile/profile.php';

class AdvisorProfileConflict extends RuntimeException {}

function advisorProfileSchemaMissing(PDOException $error): bool
{
    return in_array($error->getCode(), ['42S02', '42S22'], true)
        || preg_match('/no such (?:table|column)|has no column named/i', $error->getMessage()) === 1;
}

function advisorProfileAvailable(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT about_me,interests_json,inspiration_message,inspiration_published_at,profile_revision FROM advisor_profiles LIMIT 0');
        return true;
    } catch (PDOException $error) {
        if (advisorProfileSchemaMissing($error)) return false;
        throw $error;
    }
}

function advisorProfileStudents(PDO $pdo, int $advisorId): array
{
    try {
        $q = $pdo->prepare('SELECT s.student_id,s.first_name,s.last_name,s.preferred_name,s.email
            FROM student_advisor_relationships r JOIN students s ON s.student_id=r.student_id
            WHERE r.advisor_user_id=? ORDER BY s.last_name,s.first_name,s.student_id');
        $q->execute([$advisorId]); $students = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int)$row['student_id']; $resume = null; $internships = [];
            try {
                $media = $pdo->prepare('SELECT resume_filename,LENGTH(resume_data) AS bytes,resume_uploaded_at,internships_json FROM student_profile_extensions WHERE student_id=?');
                $media->execute([$id]); $experience = $media->fetch(PDO::FETCH_ASSOC);
                if ($experience) {
                    $decoded = json_decode($experience['internships_json'] ?? '[]', true);
                    $internships = is_array($decoded) && array_is_list($decoded) ? $decoded : [];
                    if ($experience['bytes']) $resume = [
                        'name' => $experience['resume_filename'], 'bytes' => (int)$experience['bytes'],
                        'uploadedAt' => $experience['resume_uploaded_at'],
                        'url' => '../backend/controllers/student-profile/resume.php?studentId=' . $id,
                    ];
                }
            } catch (PDOException $error) {
                // Basic advisor profiles remain usable before student storage is upgraded.
                if (!advisorProfileSchemaMissing($error)) throw $error;
            }
            $students[] = [
                'id' => $id, 'name' => trim(($row['preferred_name'] ?: $row['first_name']) . ' ' . $row['last_name']),
                'email' => $row['email'], 'resume' => $resume, 'internships' => $internships,
            ];
        }
        return $students;
    } catch (PDOException $error) {
        if (advisorProfileSchemaMissing($error)) return [];
        throw $error;
    }
}

function readAdvisorAccountProfile(PDO $pdo, int $advisorId): array
{
    $q = $pdo->prepare("SELECT ap.*,u.email,u.id AS account_id FROM users u LEFT JOIN advisor_profiles ap ON ap.user_id=u.id
        WHERE u.id=? AND u.role='advisor'");
    $q->execute([$advisorId]); $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new InvalidArgumentException('Advisor profile not found.');
    $interests = json_decode($row['interests_json'] ?? '[]', true);
    $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    return [
        'id' => $advisorId, 'name' => $name ?: explode('@', $row['email'], 2)[0], 'email' => $row['email'],
        'department' => $row['department'] ?? '', 'officeNumber' => $row['office_number'] ?? '',
        'aboutMe' => $row['about_me'] ?? '',
        'interests' => is_array($interests) ? array_values(array_filter($interests, 'is_string')) : [],
        'message' => $row['inspiration_message'] ?? '', 'publishedAt' => $row['inspiration_published_at'] ?? null,
        'revision' => (int)($row['profile_revision'] ?? 0),
        'canEdit' => !empty($row['user_id']) && advisorProfileAvailable($pdo),
        'students' => advisorProfileStudents($pdo, $advisorId),
    ];
}

function validateAdvisorInterests(mixed $input): array
{
    if (!is_array($input) || !array_is_list($input) || count($input) > 20) {
        throw new InvalidArgumentException('Use no more than 20 advisor interests.');
    }
    $result = []; $seen = [];
    foreach ($input as $item) {
        $item = profileText($item, 100, 'Advisor interest', true); $key = mb_strtolower($item);
        if (!isset($seen[$key])) $result[] = $item;
        $seen[$key] = true;
    }
    return $result;
}

function saveAdvisorAccountProfile(PDO $pdo, int $advisorId, int $revision, string $action, array $input): array
{
    if (!advisorProfileAvailable($pdo)) throw new RuntimeException('Advisor profile storage is not available yet.');
    if (!in_array($action, ['save_profile', 'publish_message', 'hide_message'], true)) {
        throw new InvalidArgumentException('Choose a valid advisor profile action.');
    }
    $about = $interests = $message = null;
    if ($action === 'save_profile') {
        $about = profileText($input['aboutMe'] ?? '', 3000, 'About me');
        $interests = validateAdvisorInterests($input['interests'] ?? []);
    } elseif ($action === 'publish_message') {
        $message = profileText($input['message'] ?? '', 1000, 'Your message', true);
    }
    $pdo->beginTransaction();
    try {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $q = $pdo->prepare("SELECT ap.profile_revision FROM advisor_profiles ap JOIN users u ON u.id=ap.user_id
            WHERE ap.user_id=? AND u.role='advisor'" . $lock);
        $q->execute([$advisorId]); $current = $q->fetchColumn();
        if ($current === false) throw new InvalidArgumentException('Advisor profile not found.');
        if ((int)$current !== $revision) throw new AdvisorProfileConflict('Your advisor profile changed in another tab. Reload before saving again.');
        if ($action === 'save_profile') {
            $pdo->prepare('UPDATE advisor_profiles SET about_me=?,interests_json=?,profile_revision=profile_revision+1 WHERE user_id=?')
                ->execute([$about, json_encode($interests, JSON_THROW_ON_ERROR), $advisorId]);
        } elseif ($action === 'publish_message') {
            $pdo->prepare('UPDATE advisor_profiles SET inspiration_message=?,inspiration_published_at=?,profile_revision=profile_revision+1 WHERE user_id=?')
                ->execute([$message, gmdate('Y-m-d H:i:s'), $advisorId]);
        } else {
            // Keep the text so the advisor can republish without losing it.
            $pdo->prepare('UPDATE advisor_profiles SET inspiration_published_at=NULL,profile_revision=profile_revision+1 WHERE user_id=?')->execute([$advisorId]);
        }
        $result = readAdvisorAccountProfile($pdo, $advisorId); $pdo->commit(); return $result;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
