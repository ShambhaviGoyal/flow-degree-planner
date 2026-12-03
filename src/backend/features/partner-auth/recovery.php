<?php
declare(strict_types=1);
require_once __DIR__.'/registration.php';

function startPartnerRecovery(PDO $pdo, string $school, string $email, callable $send, int $now): string
{
    $email=strtolower(trim($email));
    if (!isset(PARTNER_SCHOOL_DOMAINS[$school]) || !filter_var($email,FILTER_VALIDATE_EMAIL) ||
        substr(strrchr($email,'@') ?: '',1)!==PARTNER_SCHOOL_DOMAINS[$school]) {
        throw new InvalidArgumentException('Enter your school email and select its school.');
    }
    // Always return an indistinguishable opaque ID, including for unknown accounts.
    $id=bin2hex(random_bytes(24));
    $q=$pdo->prepare('SELECT registration_id,backup_email FROM partner_accounts WHERE school_key=? AND school_email=? AND backup_verified_at IS NOT NULL AND affiliation_approved_at IS NOT NULL');
    $q->execute([$school,$email]);$account=$q->fetch(PDO::FETCH_ASSOC);
    if (!$account) return $id;
    $code=sprintf('%06d',random_int(0,999999));
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE partner_password_recovery SET used_at=? WHERE registration_id=? AND used_at IS NULL')->execute([$now,$account['registration_id']]);
        $pdo->prepare('INSERT INTO partner_password_recovery (recovery_id,registration_id,code_hash,expires_at,attempts,used_at) VALUES (?,?,?,?,0,NULL)')
            ->execute([$id,$account['registration_id'],password_hash($code,PASSWORD_DEFAULT),$now+600]);
        if (!$send($account['backup_email'],$code)) throw new RuntimeException('Recovery email is unavailable.');
        $pdo->commit();return $id;
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function finishPartnerRecovery(PDO $pdo,string $id,string $code,string $password,int $now): bool
{
    if (!preg_match('/\A[a-f0-9]{48}\z/D',$id) || !preg_match('/\A[0-9]{6}\z/D',$code) ||
        strlen($password)<8 || strlen($password)>72 || str_contains($password,"\0")) {
        throw new InvalidArgumentException('Enter the six-digit code and a password containing 8 to 72 bytes.');
    }
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('UPDATE partner_password_recovery SET attempts=attempts+1 WHERE recovery_id=? AND used_at IS NULL AND expires_at>? AND attempts<5');
        $q->execute([$id,$now]);
        if($q->rowCount()!==1){$pdo->rollBack();return false;}
        $q=$pdo->prepare('SELECT registration_id,code_hash FROM partner_password_recovery WHERE recovery_id=?');$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
        if(!password_verify($code,$r['code_hash'])){$pdo->commit();return false;}
        $q=$pdo->prepare('UPDATE partner_accounts SET password_hash=? WHERE registration_id=? AND backup_verified_at IS NOT NULL AND affiliation_approved_at IS NOT NULL');
        $q->execute([password_hash($password,PASSWORD_DEFAULT),$r['registration_id']]);
        if($q->rowCount()!==1){$pdo->rollBack();return false;}
        $pdo->prepare('UPDATE partner_password_recovery SET used_at=? WHERE registration_id=? AND used_at IS NULL')->execute([$now,$r['registration_id']]);
        $pdo->commit();return true;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
