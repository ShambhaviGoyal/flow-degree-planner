<?php
declare(strict_types=1);
require __DIR__.'/../backend/features/partner-auth/sign_in.php';
function checkPartner(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE partner_accounts (
 registration_id TEXT PRIMARY KEY, school_key TEXT, role TEXT, school_email TEXT UNIQUE,
 backup_email TEXT, password_hash TEXT, profile_json TEXT, code_hash TEXT, code_expires_at INTEGER,
 code_attempts INTEGER, backup_verified_at INTEGER, affiliation_approved_at INTEGER
)');
$data = ['school'=>'stony-brook','role'=>'student','email'=>'student@stonybrook.edu',
 'backupEmail'=>'backup@example.com','password'=>'Sample-only-password', 'firstName'=>'Alex',
 'lastName'=>'Example', 'classYear'=>'Junior', 'graduationSeason'=>'Spring',
 'graduationYear'=>'2028','universityId'=>'TEST001','interests'=>['Math']];
$send = static function(string $recipient, string $code) use (&$mail): bool {
    $mail = [$recipient, $code];
    return true;
};
foreach (['email'=>'student@stonybrook.edu.example.com','backupEmail'=>'student@stonybrook.edu','school'=>'ub'] as $key=>$value) {
    try { startPartnerVerification($pdo, array_replace($data, [$key=>$value]), $send, 1000); }
    catch (InvalidArgumentException) { checkPartner(true, "rejects invalid $key"); continue; }
    checkPartner(false, "rejects invalid $key");
}
$id = startPartnerVerification($pdo, $data, $send, 1000);
$row = $pdo->query('SELECT * FROM partner_accounts')->fetch(PDO::FETCH_ASSOC);
checkPartner($mail[0] === $data['backupEmail'] && password_verify($mail[1], $row['code_hash']), 'code goes to backup email and is hashed');
checkPartner(password_verify($data['password'], $row['password_hash']), 'password stored as a hash');
$profile = json_decode($row['profile_json'], true, 16, JSON_THROW_ON_ERROR);
checkPartner($profile['firstName']==='Alex' && $profile['interests']===['Math'] &&
    !isset($profile['password'], $profile['backupEmail']), 'profile survives registration without storing credentials in profile JSON');
checkPartner(!verifyPartnerBackupEmail($pdo, $id, $mail[1], 1600), 'expired code rejected');
checkPartner(verifyPartnerBackupEmail($pdo, $id, $mail[1], 1500), 'valid code verifies backup email');
checkPartner(!verifyPartnerBackupEmail($pdo, $id, $mail[1], 1501), 'code cannot be reused');
$row = $pdo->query('SELECT * FROM partner_accounts')->fetch(PDO::FETCH_ASSOC);
checkPartner($row['affiliation_approved_at'] === null && $row['code_hash'] === null, 'backup verification does not approve school affiliation');
checkPartner(authenticatePartnerAccount($pdo, $data) === null, 'verified backup email alone cannot sign in');
$pdo->prepare('UPDATE partner_accounts SET affiliation_approved_at = ? WHERE registration_id = ?')->execute([1502, $id]);
$identity = authenticatePartnerAccount($pdo, $data);
checkPartner(($identity['registration_id'] ?? null) === $id && $identity['school_key'] === 'stony-brook' &&
    !isset($identity['password_hash']), 'approved account signs in with server-owned school identity');
foreach (['school'=>'binghamton','role'=>'advisor','password'=>'Incorrect-password'] as $key=>$value) {
    checkPartner(authenticatePartnerAccount($pdo, array_replace($data, [$key=>$value])) === null, "sign-in rejects wrong $key");
}
$second = startPartnerVerification($pdo, array_replace($data, ['email'=>'two@stonybrook.edu']), $send, 1000);
$wrong = $mail[1] === '000000' ? '111111' : '000000';
for ($i = 0; $i < 5; $i++) checkPartner(!verifyPartnerBackupEmail($pdo, $second, $wrong, 1100), 'wrong code rejected');
checkPartner(!verifyPartnerBackupEmail($pdo, $second, $mail[1], 1100), 'attempt limit applies to correct code too');
try {
    startPartnerVerification($pdo, array_replace($data,['email'=>'three@stonybrook.edu']), static fn()=>false, 1000);
    checkPartner(false, 'failed mail rolls back registration');
} catch (RuntimeException) {
    checkPartner((int)$pdo->query('SELECT COUNT(*) FROM partner_accounts')->fetchColumn() === 2, 'failed mail rolls back registration');
}
checkPartner(!resendPartnerVerification($pdo, $id, $send, 1700), 'verified account cannot request another registration code');
checkPartner(!resendPartnerVerification($pdo, $second, $send, 1030), 'resend has a cooldown');
checkPartner(resendPartnerVerification($pdo, $second, $send, 1601), 'expired code can be replaced for pending account');
checkPartner($mail[0] === $data['backupEmail'] && verifyPartnerBackupEmail($pdo, $second, $mail[1], 1602), 'replacement goes to original backup and verifies after attempt limit');
