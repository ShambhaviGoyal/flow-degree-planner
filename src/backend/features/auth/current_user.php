<?php

const NAVBAR_ROLES = ['student', 'advisor', 'admin'];

/** Name shown when no profile name is available: the email before "@" and any "+tag". */
function emailDisplayName(string $email): string
{
    $name = explode('+', explode('@', $email)[0])[0];
    return $name !== '' ? $name : 'Flow user';
}

function profileDisplayName(PDO $pdo, string $role, int $userId, string $email): ?string
{
    try {
        if ($role === 'student') {
            $query = $pdo->prepare('SELECT preferred_name, first_name, last_name FROM students
                WHERE user_id = ? OR email = ? ORDER BY (user_id = ?) DESC LIMIT 1');
            $query->execute([$userId, $email, $userId]);
        } else {
            $query = $pdo->prepare('SELECT NULL AS preferred_name, first_name, last_name
                FROM advisor_profiles WHERE user_id = ? LIMIT 1');
            $query->execute([$userId]);
        }
        $row = $query->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $error) {
        // A missing profile table must not break the navigation bar.
        return null;
    }
    if (!$row) return null;
    $preferred = trim((string)($row['preferred_name'] ?? ''));
    $full = trim(trim((string)$row['first_name']) . ' ' . trim((string)$row['last_name']));
    return $preferred !== '' ? $preferred : ($full !== '' ? $full : null);
}

/** Who is logged in, for the navigation bar; null when nobody is. */
function describeCurrentUser(array $session, ?PDO $pdo): ?array
{
    $role = $session['role'] ?? '';
    if (!isset($session['user_id']) || !in_array($role, NAVBAR_ROLES, true)) return null;
    $email = (string)($session['email'] ?? '');
    $name = $pdo ? profileDisplayName($pdo, $role, (int)$session['user_id'], $email) : null;
    return [
        'role' => $role,
        'email' => $email,
        'displayName' => $name ?? emailDisplayName($email),
    ];
}
