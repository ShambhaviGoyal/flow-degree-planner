<?php
declare(strict_types=1);
require_once __DIR__.'/../validation/policy.php';

const PARTNER_SCHOOL_DOMAINS = [
    'buffalo-state' => 'buffalostate.edu',
    'stony-brook' => 'stonybrook.edu',
    'binghamton' => 'binghamton.edu',
];

function partnerProfileInput(array $input, string $role): array
{
    $limits = ['firstName'=>100, 'lastName'=>100];
    $limits += $role === 'student' ? [
        'preferredName'=>100, 'universityId'=>50, 'classYear'=>20,
        'graduationSeason'=>10, 'graduationYear'=>4, 'summary'=>1000,
        'careerGoals'=>1000, 'comments'=>1000,
    ] : ['department'=>150, 'officeNumber'=>100, 'availability'=>1000];
    $result = [];
    foreach ($limits as $key=>$length) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $length) {
            throw new InvalidArgumentException("Invalid value for $key.");
        }
        $result[$key] = trim($value);
    }
    if ($result['firstName'] === '' || $result['lastName'] === '')
        throw new InvalidArgumentException('Enter your first and last name.');
    if ($role === 'student') {
        if (!in_array($result['classYear'], ['Freshman','Sophomore','Junior','Senior','Graduate'], true) ||
            !in_array($result['graduationSeason'], ['Spring','Summer','Fall','Winter'], true) ||
            !preg_match('/\A(?:19|20|21)[0-9]{2}\z/', $result['graduationYear']) ||
            $result['universityId'] === '') {
            throw new InvalidArgumentException('Enter your student ID, class year, and graduation term.');
        }
        flowTerm($result['graduationSeason'], $result['graduationYear'], 'planned', null, $input['school'] ?? 'ub');
        foreach (['interests','careerInterests'] as $field) {
            $items = $input[$field] ?? [];
            if (!is_array($items) || !array_is_list($items) || count($items) > 25)
                throw new InvalidArgumentException('Choose up to 25 interests per category.');
            $result[$field] = [];
            foreach ($items as $item) {
                if (!is_string($item) || trim($item) === '' || !mb_check_encoding($item, 'UTF-8') || mb_strlen($item) > 100)
                    throw new InvalidArgumentException('Enter valid interests.');
                $result[$field][] = trim($item);
            }
            $result[$field] = array_values(array_unique($result[$field]));
        }
    }
    return $result;
}

function partnerRegistrationInput(array $input): array
{
    $read = static fn(string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';
    $school = $read('school');
    $role = $read('role');
    $email = strtolower(trim($read('email')));
    $backup = strtolower(trim($read('backupEmail')));
    $password = $read('password');
    if (!isset(PARTNER_SCHOOL_DOMAINS[$school]) || !in_array($role, ['student', 'advisor'], true)) {
        throw new InvalidArgumentException('Choose a supported school and account type.');
    }
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        substr(strrchr($email, '@'), 1) !== PARTNER_SCHOOL_DOMAINS[$school]) {
        throw new InvalidArgumentException('Enter an email from your selected school.');
    }
    if (strlen($backup) > 254 || !filter_var($backup, FILTER_VALIDATE_EMAIL) || $backup === $email) {
        throw new InvalidArgumentException('Enter a valid backup email different from your school email.');
    }
    if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new InvalidArgumentException('Choose a password between 8 and 72 bytes.');
    }
    return ['school' => $school, 'role' => $role, 'email' => $email, 'backup' => $backup,
        'profile' => partnerProfileInput($input, $role),
        'passwordHash' => password_hash($password, PASSWORD_DEFAULT)];
}

/** The caller must rate-limit requests before invoking the mail transport. */
function startPartnerVerification(PDO $pdo, array $input, callable $send, int $now): string
{
    $data = partnerRegistrationInput($input);
    $id = bin2hex(random_bytes(24));
    $code = sprintf('%06d', random_int(0, 999999));
    $hash = password_hash($code, PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare('INSERT INTO partner_accounts
            (registration_id, school_key, role, school_email, backup_email, password_hash,
             profile_json, code_hash, code_expires_at, code_attempts)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)');
        $query->execute([$id, $data['school'], $data['role'], $data['email'], $data['backup'],
            $data['passwordHash'], json_encode($data['profile'], JSON_THROW_ON_ERROR), $hash, $now + 600]);
        if (!$send($data['backup'], $code)) {
            throw new RuntimeException('Unable to send a verification code.');
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function verifyPartnerBackupEmail(PDO $pdo, string $id, string $code, int $now): bool
{
    if (!preg_match('/\A[a-f0-9]{48}\z/', $id) || !preg_match('/\A[0-9]{6}\z/', $code)) {
        return false;
    }
    $pdo->beginTransaction();
    try {
        // Increment atomically before checking the code so parallel attempts share one limit.
        $query = $pdo->prepare('UPDATE partner_accounts SET code_attempts = code_attempts + 1
            WHERE registration_id = ? AND backup_verified_at IS NULL AND code_expires_at > ?
            AND code_attempts < 5');
        $query->execute([$id, $now]);
        if ($query->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }
        $query = $pdo->prepare('SELECT code_hash FROM partner_accounts WHERE registration_id = ?');
        $query->execute([$id]);
        $hash = $query->fetchColumn();
        $valid = is_string($hash) && password_verify($code, $hash);
        if ($valid) {
            $query = $pdo->prepare('UPDATE partner_accounts SET backup_verified_at = ?, code_hash = NULL
                WHERE registration_id = ?');
            $query->execute([$now, $id]);
        }
        $pdo->commit();
        return $valid;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function resendPartnerVerification(PDO $pdo, string $id, callable $send, int $now): bool
{
    if (!preg_match('/\A[a-f0-9]{48}\z/', $id)) return false;
    $pdo->beginTransaction();
    try {
        // Require a minute between codes, including when attempts are exhausted.
        $code = sprintf('%06d', random_int(0, 999999));
        $query = $pdo->prepare('UPDATE partner_accounts
            SET code_hash = ?, code_expires_at = ?, code_attempts = 0
            WHERE registration_id = ? AND backup_verified_at IS NULL AND code_expires_at <= ?');
        $query->execute([password_hash($code, PASSWORD_DEFAULT), $now + 600, $id, $now + 540]);
        if ($query->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }
        $query = $pdo->prepare('SELECT backup_email FROM partner_accounts WHERE registration_id = ?');
        $query->execute([$id]);
        if (!$send((string)$query->fetchColumn(), $code)) {
            throw new RuntimeException('Unable to send a verification code.');
        }
        $pdo->commit();
        return true;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}
