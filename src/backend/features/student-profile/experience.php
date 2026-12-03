<?php
declare(strict_types=1);
require_once __DIR__ . '/profile.php';

const STUDENT_RESUME_LIMIT = 5 * 1024 * 1024;

function studentResumeUploadLimit(): int
{
    $limit = STUDENT_RESUME_LIMIT;
    foreach (['upload_max_filesize', 'post_max_size'] as $setting) {
        $raw = trim((string)ini_get($setting));
        if (!preg_match('/\A([0-9]+)\s*([KMG]?)\z/iD', $raw, $match)) continue;
        $bytes = (int)$match[1] * (1024 ** (array_search(strtoupper($match[2]), ['', 'K', 'M', 'G'], true)));
        if ($bytes <= 0) continue;
        if ($setting === 'post_max_size') $bytes = max(0, $bytes - 65536);
        $limit = min($limit, $bytes);
    }
    return $limit;
}

function profileMissingSchema(PDOException $error): bool
{
    return in_array($error->getCode(), ['42S02', '42S22'], true)
        || preg_match('/no such (?:table|column)|has no column named/i', $error->getMessage()) === 1;
}

function profileExperienceAvailable(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT resume_filename, resume_data, resume_uploaded_at, internships_json FROM student_profile_extensions LIMIT 0');
        return true;
    } catch (PDOException $error) {
        if (profileMissingSchema($error)) return false;
        throw $error;
    }
}

function studentProfileGroups(PDO $pdo, int $studentId): array
{
    try {
        $q = $pdo->prepare('SELECT g.group_id, g.group_name, g.interest_name, g.visibility, m.role,
            (SELECT COUNT(*) FROM interest_group_memberships c WHERE c.group_id=g.group_id) AS member_count
            FROM interest_group_memberships m JOIN interest_groups g ON g.group_id=m.group_id
            WHERE m.student_id=? ORDER BY g.group_name, g.group_id');
        $q->execute([$studentId]);
        return array_map(static fn($r) => [
            'id' => (int)$r['group_id'], 'name' => $r['group_name'], 'topic' => $r['interest_name'],
            'visibility' => $r['visibility'], 'role' => $r['role'], 'memberCount' => (int)$r['member_count'],
        ], $q->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $error) {
        if (profileMissingSchema($error)) return [];
        throw $error;
    }
}

function studentProfileClasses(PDO $pdo, int $studentId): array
{
    try {
        $q = $pdo->prepare("SELECT c.course_id, c.course_code, c.title, c.credits, p.term, p.year
            FROM student_degree_plan p JOIN courses c ON c.course_id=p.course_id
            WHERE p.student_id=? AND p.status='in-progress' ORDER BY p.year DESC, p.term, c.course_code");
        $q->execute([$studentId]);
        return array_map(static fn($r) => [
            'id' => (int)$r['course_id'], 'code' => $r['course_code'], 'title' => $r['title'],
            'credits' => (float)$r['credits'], 'term' => $r['term'], 'year' => (int)$r['year'],
        ], $q->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $error) {
        if (profileMissingSchema($error)) return [];
        throw $error;
    }
}

function profileAssignedAdvisor(PDO $pdo, int $studentId): ?array
{
    try {
        $q = $pdo->prepare("SELECT ap.*, u.email FROM student_advisor_relationships r
            JOIN users u ON u.id=r.advisor_user_id AND u.role='advisor'
            JOIN advisor_profiles ap ON ap.user_id=u.id WHERE r.student_id=?");
        $q->execute([$studentId]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $published = !empty($row['inspiration_published_at']) && trim($row['inspiration_message'] ?? '') !== '';
        $interests = json_decode($row['interests_json'] ?? '[]', true);
        return [
            'id' => (int)$row['user_id'], 'name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'email' => $row['email'], 'department' => $row['department'] ?? '',
            'officeNumber' => $row['office_number'] ?? '', 'aboutMe' => $row['about_me'] ?? '',
            'interests' => is_array($interests) ? array_values(array_filter($interests, 'is_string')) : [],
            // Draft/hidden messages are never exposed to students.
            'inspiration' => $published ? [
                'message' => $row['inspiration_message'], 'publishedAt' => $row['inspiration_published_at'],
            ] : null,
        ];
    } catch (PDOException $error) {
        if (profileMissingSchema($error)) return null;
        throw $error;
    }
}

function studentResumeMetadata(PDO $pdo, int $studentId): ?array
{
    if (!profileExperienceAvailable($pdo)) return null;
    $q = $pdo->prepare('SELECT resume_filename, LENGTH(resume_data) AS bytes, resume_uploaded_at, revision
        FROM student_profile_extensions WHERE student_id=?');
    $q->execute([$studentId]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || !$row['bytes']) return null;
    return [
        'name' => $row['resume_filename'], 'bytes' => (int)$row['bytes'], 'uploadedAt' => $row['resume_uploaded_at'],
        'url' => '../backend/controllers/student-profile/resume.php?v=' . (int)$row['revision'],
    ];
}

function studentInternships(PDO $pdo, int $studentId): array
{
    if (!profileExperienceAvailable($pdo)) return [];
    $q = $pdo->prepare('SELECT internships_json FROM student_profile_extensions WHERE student_id=?');
    $q->execute([$studentId]);
    $rows = json_decode($q->fetchColumn() ?: '[]', true);
    return is_array($rows) ? $rows : [];
}

function readStudentExperience(PDO $pdo, int $studentId): array
{
    $q = $pdo->prepare('SELECT revision FROM student_profile_extensions WHERE student_id=?');
    $q->execute([$studentId]);
    return [
        'revision' => (int)($q->fetchColumn() ?: 0),
        'resumeMaxBytes' => studentResumeUploadLimit(),
        'experience' => [
            'storageAvailable' => profileExperienceAvailable($pdo),
            'joinedGroups' => studentProfileGroups($pdo, $studentId),
            'currentClasses' => studentProfileClasses($pdo, $studentId),
            'resume' => studentResumeMetadata($pdo, $studentId),
            'internships' => studentInternships($pdo, $studentId),
            'advisor' => profileAssignedAdvisor($pdo, $studentId),
        ],
    ];
}

function validateStudentInternships(mixed $input, ?string $today = null, array $saved = []): array
{
    if (!is_array($input) || !array_is_list($input) || count($input) > 20) {
        throw new InvalidArgumentException('Use no more than 20 internships.');
    }
    $saved = array_column($saved, null, 'id');
    $today ??= gmdate('Y-m');
    $result = []; $seen = [];
    foreach ($input as $row) {
        if (!is_array($row)) throw new InvalidArgumentException('Enter valid internship information.');
        $id = $row['id'] ?? null;
        if ($id === null) $id = bin2hex(random_bytes(8));
        if (!is_string($id) || !preg_match('/\A[a-f0-9]{16}\z/D', $id) || isset($seen[$id])) {
            throw new InvalidArgumentException('Reload your internships before saving again.');
        }
        $seen[$id] = true;
        $value = ['id' => $id];
        foreach (['company' => 150, 'role' => 150, 'description' => 2000] as $key => $limit) {
            $value[$key] = profileText($row[$key] ?? '', $limit, ucfirst($key), $key !== 'description');
        }
        foreach (['start', 'end'] as $key) {
            $month = $row[$key] ?? null;
            if (!is_string($month) || !preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])\z/D', $month)) {
                throw new InvalidArgumentException('Enter internship dates as YYYY-MM.');
            }
            flowDate($month, 'Internship '.$key, $saved[$id][$key] ?? null, true);
            $value[$key] = $month;
        }
        if ($value['end'] < $value['start']) throw new InvalidArgumentException('End date must be on or after the start date.');
        if ($value['end'] > $today) throw new InvalidArgumentException('Past internships cannot end in the future.');
        $result[] = $value;
    }
    return $result;
}

function validateStudentResume(string $bytes, string $filename): array
{
    if ($bytes === '' || strlen($bytes) > STUDENT_RESUME_LIMIT) {
        throw new InvalidArgumentException('Choose a PDF résumé no larger than 5 MB.');
    }
    if (strlen($filename) > 255 || preg_match('/[\x00-\x1f\x7f\\\\\/]/', $filename)
        || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'pdf'
        || !str_starts_with($bytes, '%PDF-') || !str_contains(substr($bytes, -1024), '%%EOF')
        || (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'application/pdf') {
        throw new InvalidArgumentException('Choose a valid PDF résumé.');
    }
    return ['name' => $filename, 'bytes' => $bytes];
}

function saveStudentExperience(PDO $pdo, int $studentId, int $revision, string $action, mixed $value = null): array
{
    if (!in_array($action, ['upload_resume', 'remove_resume', 'save_internships'], true)) {
        throw new InvalidArgumentException('Choose a valid profile action.');
    }
    if (!profileExperienceAvailable($pdo)) throw new RuntimeException('Profile experience storage is not available yet.');
    $pdo->beginTransaction();
    try {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $q = $pdo->prepare('SELECT student_id FROM students WHERE student_id=?' . $lock);
        $q->execute([$studentId]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('Student profile not found.');
        $q = $pdo->prepare('SELECT revision FROM student_profile_extensions WHERE student_id=?' . $lock);
        $q->execute([$studentId]);
        $current = $q->fetchColumn();
        if ((int)($current === false ? 0 : $current) !== $revision) {
            throw new StudentProfileConflict('Your profile changed in another tab. Reload before saving again.');
        }
        if ($current === false) {
            $pdo->prepare('INSERT INTO student_profile_extensions(student_id,revision) VALUES(?,0)')->execute([$studentId]);
        }
        if ($action === 'save_internships') {
            $rows = validateStudentInternships($value, null, studentInternships($pdo,$studentId));
            $pdo->prepare('UPDATE student_profile_extensions SET internships_json=?,revision=revision+1 WHERE student_id=?')
                ->execute([json_encode($rows, JSON_THROW_ON_ERROR), $studentId]);
        } elseif ($action === 'upload_resume') {
            if (!is_array($value)) throw new InvalidArgumentException('Choose a PDF résumé.');
            $resume = validateStudentResume($value['bytes'] ?? '', $value['name'] ?? '');
            $q = $pdo->prepare('UPDATE student_profile_extensions SET resume_filename=?,resume_data=?,resume_uploaded_at=?,revision=revision+1 WHERE student_id=?');
            $q->bindValue(1, $resume['name']); $q->bindValue(2, $resume['bytes'], PDO::PARAM_LOB);
            $q->bindValue(3, gmdate('Y-m-d H:i:s')); $q->bindValue(4, $studentId, PDO::PARAM_INT); $q->execute();
        } else {
            $pdo->prepare('UPDATE student_profile_extensions SET resume_filename=NULL,resume_data=NULL,resume_uploaded_at=NULL,revision=revision+1 WHERE student_id=?')->execute([$studentId]);
        }
        $result = readStudentExperience($pdo, $studentId);
        $pdo->commit();
        return $result;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function profileResumeOwner(PDO $pdo, array $session, ?int $requestedId): ?int
{
    $role = $session['role'] ?? '';
    if ($role === 'student') {
        $id = profileStudentId($pdo, (int)$session['user_id'], $session['email'] ?? '');
        return $requestedId === null || $requestedId === $id ? $id : null;
    }
    if ($role !== 'advisor' || $requestedId === null) return null;
    $q = $pdo->prepare('SELECT student_id FROM student_advisor_relationships WHERE student_id=? AND advisor_user_id=?');
    $q->execute([$requestedId, (int)$session['user_id']]);
    return $q->fetchColumn() === false ? null : $requestedId;
}
