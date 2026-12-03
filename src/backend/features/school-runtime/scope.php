<?php
declare(strict_types=1);

const FLOW_SCHOOL_DIRECTORY = [
    'buffalo-state' => ['name' => 'Buffalo State University', 'domain' => 'buffalostate.edu'],
    'stony-brook' => ['name' => 'Stony Brook University', 'domain' => 'stonybrook.edu'],
    'binghamton' => ['name' => 'Binghamton University', 'domain' => 'binghamton.edu'],
];

/** School namespaces are fixed server-side, never supplied as a request table name. */
function schoolRuntimeTablePrefix(string $school): string
{
    $prefixes=['buffalo-state'=>'flow_bfs_','stony-brook'=>'flow_sbu_','binghamton'=>'flow_bing_'];
    if(!isset($prefixes[$school]))throw new InvalidArgumentException('Unknown school.');
    return $prefixes[$school];
}

function schoolRuntimeAccountAllowed(array $account, string $school): bool
{
    return isset(FLOW_SCHOOL_DIRECTORY[$school]) && ($account['school_key'] ?? '') === $school &&
        in_array($account['role'] ?? '', ['student', 'advisor'], true) &&
        !empty($account['backup_verified_at']) && !empty($account['affiliation_approved_at']) &&
        is_string($account['registration_id'] ?? null) &&
        preg_match('/\A[a-f0-9]{48}\z/D', $account['registration_id']) === 1 &&
        strtolower((string)substr(strrchr($account['school_email'] ?? '', '@') ?: '', 1)) === FLOW_SCHOOL_DIRECTORY[$school]['domain'];
}

function schoolRuntimeSessionName(string $school): string
{
    if (!isset(FLOW_SCHOOL_DIRECTORY[$school])) throw new InvalidArgumentException('Unknown school.');
    return 'FLOWSCHOOL' . strtoupper(str_replace('-', '', $school));
}

/**
 * Card #294: a school's sessions live in a folder of their own. PHP keeps every session in
 * one shared folder whatever the cookie is called, so a school user could send their school
 * session ID to a UB page as PHPSESSID and be treated as the UB user with the same number.
 * A UB page cannot open a session file that is not in its folder.
 */
function schoolRuntimeSessionDirectory(string $school, ?string $base = null): string
{
    schoolRuntimeSessionName($school); // rejects an unknown school
    $owner = (int)(function_exists('posix_geteuid') ? posix_geteuid() : getmyuid());
    $root = rtrim($base ?? sys_get_temp_dir(), '/\\') . '/flow-school-sessions-' . $owner;
    $folder = $root . '/' . $school;
    foreach ([$root, $folder] as $path) {
        if (is_link($path)) throw new RuntimeException('School session folder is not safe.');
        if (!is_dir($path) && !@mkdir($path, 0700) && !is_dir($path)) throw new RuntimeException('School session folder could not be created.');
        clearstatcache(true, $path);
        if ((fileperms($path) & 0077) !== 0) @chmod($path, 0700);
        clearstatcache(true, $path);
        if ((fileperms($path) & 0077) !== 0 || !is_writable($path)) throw new RuntimeException('School session folder is not private.');
    }
    return $folder;
}

/** The session settings PHP had before a school folder was chosen. UB and the central partner login keep using them. */
function schoolRuntimeCentralSessionSettings(): array
{
    static $settings;
    return $settings ??= [
        'path' => (string)ini_get('session.save_path'),
        'gc_probability' => (string)ini_get('session.gc_probability'),
        'gc_divisor' => (string)ini_get('session.gc_divisor'),
    ];
}

/** Call before session_start() for a school session. Fails closed: never falls back to the shared folder. */
function schoolRuntimeUseSessionStorage(string $school, ?string $base = null): void
{
    if (session_status() === PHP_SESSION_ACTIVE) throw new LogicException('Choose the school session folder before a session starts.');
    $folder = schoolRuntimeSessionDirectory($school, $base);
    schoolRuntimeCentralSessionSettings(); // remember the old settings first so logout can switch back
    session_save_path($folder);
    // Servers that clean the default folder with a cron job would never clean this one.
    if ((int)ini_get('session.gc_probability') === 0) {
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    }
}

/** Logout needs the central partner session, which lives in the folder UB uses. */
function schoolRuntimeRestoreSessionStorage(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) throw new LogicException('Close the school session before switching folders.');
    $central = schoolRuntimeCentralSessionSettings();
    session_save_path($central['path']);
    ini_set('session.gc_probability', $central['gc_probability']);
    ini_set('session.gc_divisor', $central['gc_divisor']);
}

function schoolRuntimeVerifyDatabase(PDO $pdo,string $school): void
{
    if (!isset(FLOW_SCHOOL_DIRECTORY[$school])) throw new RuntimeException('Unknown school.');
    $q=$pdo->prepare("SELECT setting_value FROM school_runtime_settings WHERE setting_key='school_key'");
    $q->execute();
    if ($q->fetchColumn()!==$school) throw new RuntimeException('School database identity does not match this deployment.');
}
