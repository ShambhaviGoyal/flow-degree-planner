<?php
declare(strict_types=1);

require_once __DIR__ . '/registration.php';

/**
 * Returns only server-owned account identity. Callers must rate-limit sign-in.
 * Backup inbox ownership does not grant access to school records.
 */
function authenticatePartnerAccount(PDO $pdo, array $input): ?array
{
    foreach (['school', 'role', 'email', 'password'] as $key) {
        if (!is_string($input[$key] ?? null)) return null;
    }
    $school = $input['school'];
    $role = $input['role'];
    $email = strtolower(trim($input['email']));
    $password = $input['password'];
    if (!isset(PARTNER_SCHOOL_DOMAINS[$school]) || !in_array($role, ['student', 'advisor'], true) ||
        strlen($email) > 254 || strlen($password) < 8 || strlen($password) > 72 ||
        str_contains($password, "\0")) {
        return null;
    }

    $query = $pdo->prepare('SELECT registration_id, school_key, role, school_email, password_hash,
        backup_verified_at, affiliation_approved_at FROM partner_accounts
        WHERE school_key = ? AND school_email = ? AND role = ?');
    $query->execute([$school, $email, $role]);
    $account = $query->fetch(PDO::FETCH_ASSOC);
    // A public dummy bcrypt hash keeps missing-account attempts on the same verification path.
    $dummy = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $passwordMatches = password_verify($password, $account['password_hash'] ?? $dummy);
    if (!$account || !$passwordMatches || !$account['backup_verified_at'] || !$account['affiliation_approved_at']) {
        return null;
    }
    unset($account['password_hash']);
    return $account;
}
