<?php

declare(strict_types=1);

function advisorRelationshipStudentId(PDO $pdo, int $userId): ?int
{
    $statement = $pdo->prepare('SELECT student_id FROM students WHERE user_id = ? LIMIT 1');
    $statement->execute([$userId]);
    $id = $statement->fetchColumn();
    return $id === false ? null : (int)$id;
}

function advisorRelationshipAvailableAdvisors(PDO $pdo): array
{
    $statement = $pdo->query(
        "SELECT u.id AS advisor_user_id, u.email, ap.first_name, ap.last_name,
                ap.department, ap.office_number
         FROM users AS u
         JOIN advisor_profiles AS ap ON ap.user_id = u.id
         WHERE u.role = 'advisor'
         ORDER BY ap.last_name, ap.first_name, u.id"
    );
    $advisors = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $advisors[] = [
            'id' => (int)$row['advisor_user_id'],
            'name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'email' => (string)$row['email'],
            'department' => $row['department'],
            'officeNumber' => $row['office_number'],
        ];
    }
    return $advisors;
}

function advisorRelationshipCurrentAdvisor(PDO $pdo, int $studentId): ?array
{
    $statement = $pdo->prepare(
        "SELECT r.advisor_user_id, u.email, ap.first_name, ap.last_name,
                ap.department, ap.office_number, r.created_at, r.updated_at
         FROM student_advisor_relationships AS r
         JOIN users AS u ON u.id = r.advisor_user_id
         JOIN advisor_profiles AS ap ON ap.user_id = r.advisor_user_id
         WHERE r.student_id = ?
         LIMIT 1"
    );
    $statement->execute([$studentId]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if ($row === false) return null;
    return [
        'id' => (int)$row['advisor_user_id'],
        'name' => trim($row['first_name'] . ' ' . $row['last_name']),
        'email' => (string)$row['email'],
        'department' => $row['department'],
        'officeNumber' => $row['office_number'],
        'since' => $row['created_at'],
        'updatedAt' => $row['updated_at'],
    ];
}

function advisorRelationshipLatestRequest(PDO $pdo, int $studentId): ?array
{
    $statement = $pdo->prepare(
        "SELECT r.request_id, r.advisor_user_id, r.status, r.requested_at, r.decided_at,
                ap.first_name, ap.last_name, ap.department
         FROM student_advisor_requests AS r
         JOIN advisor_profiles AS ap ON ap.user_id = r.advisor_user_id
         WHERE r.student_id = ?
         ORDER BY r.requested_at DESC, r.request_id DESC
         LIMIT 1"
    );
    $statement->execute([$studentId]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if ($row === false) return null;
    return [
        'id' => (int)$row['request_id'],
        'advisorId' => (int)$row['advisor_user_id'],
        'advisorName' => trim($row['first_name'] . ' ' . $row['last_name']),
        'department' => $row['department'],
        'status' => (string)$row['status'],
        'requestedAt' => $row['requested_at'],
        'decidedAt' => $row['decided_at'],
    ];
}

function advisorRelationshipPendingRequest(PDO $pdo, int $studentId): ?array
{
    $statement = $pdo->prepare(
        "SELECT request_id, advisor_user_id
         FROM student_advisor_requests
         WHERE student_id = ? AND status = 'Pending'
         ORDER BY request_id DESC LIMIT 1"
    );
    $statement->execute([$studentId]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : [
        'id' => (int)$row['request_id'],
        'advisorId' => (int)$row['advisor_user_id'],
    ];
}

function advisorRelationshipCreateRequest(PDO $pdo, int $studentId, int $advisorUserId): int
{
    $advisor = $pdo->prepare(
        "SELECT 1 FROM users AS u JOIN advisor_profiles AS ap ON ap.user_id = u.id
         WHERE u.id = ? AND u.role = 'advisor' LIMIT 1"
    );
    $advisor->execute([$advisorUserId]);
    if ($advisor->fetchColumn() === false) {
        throw new InvalidArgumentException('Select a valid advisor.');
    }

    $current = advisorRelationshipCurrentAdvisor($pdo, $studentId);
    if ($current !== null && (int)$current['id'] === $advisorUserId) {
        throw new DomainException('This advisor is already your current advisor.');
    }

    if (advisorRelationshipPendingRequest($pdo, $studentId) !== null) {
        throw new DomainException('You already have a pending advisor request.');
    }

    $statement = $pdo->prepare(
        "INSERT INTO student_advisor_requests(student_id, advisor_user_id, status)
         VALUES (?, ?, 'Pending')"
    );
    $statement->execute([$studentId, $advisorUserId]);
    return (int)$pdo->lastInsertId();
}

function advisorRelationshipPendingForAdvisor(PDO $pdo, int $advisorUserId): array
{
    $statement = $pdo->prepare(
        "SELECT r.request_id, r.student_id, r.requested_at,
                s.first_name, s.last_name, s.preferred_name,
                (SELECT sp.program_name FROM student_programs AS sp
                 WHERE sp.student_id = s.student_id
                   AND sp.program_type = 'Major' AND sp.status = 'Active'
                 ORDER BY sp.program_id LIMIT 1) AS program_name
         FROM student_advisor_requests AS r
         JOIN students AS s ON s.student_id = r.student_id
         WHERE r.advisor_user_id = ? AND r.status = 'Pending'
         ORDER BY r.requested_at ASC, r.request_id ASC"
    );
    $statement->execute([$advisorUserId]);
    $requests = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $preferred = trim((string)($row['preferred_name'] ?? ''));
        $requests[] = [
            'id' => (int)$row['request_id'],
            'studentId' => (int)$row['student_id'],
            'studentName' => $preferred !== '' ? $preferred : trim($row['first_name'] . ' ' . $row['last_name']),
            'programName' => $row['program_name'],
            'requestedAt' => $row['requested_at'],
        ];
    }
    return $requests;
}

function advisorRelationshipCurrentStudents(PDO $pdo, int $advisorUserId): array
{
    $statement = $pdo->prepare(
        "SELECT r.student_id, r.created_at, r.updated_at,
                s.first_name, s.last_name, s.preferred_name, s.email,
                (SELECT sp.program_name FROM student_programs AS sp
                 WHERE sp.student_id = s.student_id
                   AND sp.program_type = 'Major' AND sp.status = 'Active'
                 ORDER BY sp.program_id LIMIT 1) AS program_name
         FROM student_advisor_relationships AS r
         JOIN students AS s ON s.student_id = r.student_id
         WHERE r.advisor_user_id = ?
         ORDER BY s.last_name, s.first_name, s.student_id"
    );
    $statement->execute([$advisorUserId]);
    $students = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $preferred = trim((string)($row['preferred_name'] ?? ''));
        $students[] = [
            'id' => (int)$row['student_id'],
            'name' => $preferred !== '' ? $preferred : trim($row['first_name'] . ' ' . $row['last_name']),
            'email' => (string)$row['email'],
            'programName' => $row['program_name'],
            'since' => $row['created_at'],
            'updatedAt' => $row['updated_at'],
        ];
    }
    return $students;
}

function advisorRelationshipDecideRequest(PDO $pdo, int $advisorUserId, int $requestId, string $action): array
{
    if (!in_array($action, ['accept', 'decline'], true)) {
        throw new InvalidArgumentException('Invalid advisor request action.');
    }

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            "SELECT request_id, student_id, status
             FROM student_advisor_requests
             WHERE request_id = ? AND advisor_user_id = ?
             LIMIT 1"
        );
        $statement->execute([$requestId, $advisorUserId]);
        $request = $statement->fetch(PDO::FETCH_ASSOC);
        if ($request === false) throw new OutOfBoundsException('Advisor request not found.');
        if ($request['status'] !== 'Pending') throw new DomainException('This advisor request is no longer pending.');

        $studentId = (int)$request['student_id'];
        $decidedAt = gmdate('Y-m-d H:i:s');
        if ($action === 'accept') {
            $existing = $pdo->prepare('SELECT student_id FROM student_advisor_relationships WHERE student_id = ? LIMIT 1');
            $existing->execute([$studentId]);
            if ($existing->fetchColumn() === false) {
                $assign = $pdo->prepare(
                    'INSERT INTO student_advisor_relationships(student_id, advisor_user_id) VALUES (?, ?)'
                );
                $assign->execute([$studentId, $advisorUserId]);
            } else {
                $assign = $pdo->prepare(
                    'UPDATE student_advisor_relationships SET advisor_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE student_id = ?'
                );
                $assign->execute([$advisorUserId, $studentId]);
            }
            $update = $pdo->prepare(
                "UPDATE student_advisor_requests SET status = 'Accepted', decided_at = ? WHERE request_id = ?"
            );
            $update->execute([$decidedAt, $requestId]);
            $declineOthers = $pdo->prepare(
                "UPDATE student_advisor_requests SET status = 'Declined', decided_at = ?
                 WHERE student_id = ? AND status = 'Pending' AND request_id <> ?"
            );
            $declineOthers->execute([$decidedAt, $studentId, $requestId]);
        } else {
            $update = $pdo->prepare(
                "UPDATE student_advisor_requests SET status = 'Declined', decided_at = ? WHERE request_id = ?"
            );
            $update->execute([$decidedAt, $requestId]);
        }
        if ($ownsTransaction) $pdo->commit();
        return ['studentId' => $studentId, 'status' => $action === 'accept' ? 'Accepted' : 'Declined'];
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function advisorCanViewStudentFlowsheet(PDO $pdo, int $advisorUserId, int $studentId): bool
{
    $statement = $pdo->prepare(
        'SELECT 1 FROM student_advisor_relationships WHERE student_id = ? AND advisor_user_id = ? LIMIT 1'
    );
    $statement->execute([$studentId, $advisorUserId]);
    return $statement->fetchColumn() !== false;
}
