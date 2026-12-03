<?php
declare(strict_types=1);

class PartnerAdvisingConflict extends RuntimeException {}

function partnerAdvisingIdentity(array $account): array
{
    $school = $account['school_key'] ?? null;
    $id = $account['registration_id'] ?? null;
    $role = $account['role'] ?? null;
    if (!is_string($id) || !preg_match('/\A[a-f0-9]{48}\z/', $id) ||
        !in_array($school, ['buffalo-state','stony-brook','binghamton'], true) ||
        !in_array($role, ['student','advisor'], true) ||
        empty($account['backup_verified_at']) || empty($account['affiliation_approved_at'])) {
        throw new DomainException('An approved school account is required.');
    }
    return [$school,$id,$role];
}

function partnerAdvisingTime(string $input, int $now): string
{
    $zone = new DateTimeZone('America/New_York');
    $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $input, $zone);
    if (!$time || $time->format('Y-m-d\TH:i') !== $input ||
        !in_array($time->format('i'), ['00','30'], true) ||
        (int)$time->format('H') < 7 || (int)$time->format('H') >= 21 ||
        $time->getTimestamp() <= $now || $time->getTimestamp() > $now + 90 * 86400) {
        throw new InvalidArgumentException('Choose a future half-hour time from 7 AM to 9 PM Eastern within 90 days.');
    }
    return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function listPartnerAdvising(PDO $pdo, array $account, int $now): array
{
    [$school,$id,$role] = partnerAdvisingIdentity($account);
    $column = $role === 'advisor' ? 'advisor_id' : 'student_id';
    $query = $pdo->prepare("SELECT id,starts_at,status,note FROM partner_advising_slots
        WHERE school_key = ? AND $column = ? ORDER BY starts_at DESC LIMIT 200");
    $query->execute([$school,$id]);
    $meetings = $query->fetchAll(PDO::FETCH_ASSOC);
    $open = [];
    if ($role === 'student') {
        $query = $pdo->prepare("SELECT s.id,s.starts_at,a.school_email AS advisor
            FROM partner_advising_slots s JOIN partner_accounts a
            ON a.registration_id=s.advisor_id AND a.school_key=s.school_key
            WHERE s.school_key=? AND s.status='open' AND s.starts_at>?
            AND a.backup_verified_at IS NOT NULL AND a.affiliation_approved_at IS NOT NULL
            ORDER BY s.starts_at LIMIT 200");
        $query->execute([$school,gmdate('Y-m-d H:i:s',$now)]);
        $open = $query->fetchAll(PDO::FETCH_ASSOC);
    }
    return ['open'=>$open,'meetings'=>$meetings];
}

function updatePartnerAdvising(PDO $pdo, array $account, array $input, int $now): void
{
    [$school,$id,$role] = partnerAdvisingIdentity($account);
    $action = $input['action'] ?? '';
    if ($action === 'publish') {
        if ($role !== 'advisor') throw new DomainException('Only advisors can publish availability.');
        $time = $input['time'] ?? null;
        if (!is_string($time)) throw new InvalidArgumentException('Choose a date and time.');
        $start = partnerAdvisingTime($time,$now);
        try {
            $pdo->prepare('INSERT INTO partner_advising_slots (id,school_key,advisor_id,starts_at) VALUES (?,?,?,?)')
                ->execute([bin2hex(random_bytes(16)),$school,$id,$start]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') throw new PartnerAdvisingConflict('That time is already listed.');
            throw $e;
        }
        return;
    }

    $slot = $input['slotId'] ?? null;
    if (!is_string($slot) || !preg_match('/\A[a-f0-9]{32}\z/', $slot)) {
        throw new InvalidArgumentException('Choose a valid meeting.');
    }
    $future = gmdate('Y-m-d H:i:s',$now);
    if ($action === 'request') {
        if ($role !== 'student') throw new DomainException('Only students can request meetings.');
        $note = $input['note'] ?? '';
        if (!is_string($note) || !mb_check_encoding($note,'UTF-8') || mb_strlen($note)>1000)
            throw new InvalidArgumentException('Keep the discussion note to 1000 characters.');
        $pdo->beginTransaction();
        try {
            // Serialize requests for one student so two tabs cannot reserve the same time.
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
            $q = $pdo->prepare('SELECT registration_id FROM partner_accounts WHERE registration_id=? AND school_key=?'.$lock);
            $q->execute([$id,$school]);
            if (!$q->fetchColumn()) throw new DomainException('An approved student account is required.');
            $q = $pdo->prepare("SELECT s.starts_at FROM partner_advising_slots s JOIN partner_accounts a
                ON a.registration_id=s.advisor_id AND a.school_key=s.school_key
                WHERE s.id=? AND s.school_key=? AND s.status='open' AND s.starts_at>?
                AND a.backup_verified_at IS NOT NULL AND a.affiliation_approved_at IS NOT NULL".$lock);
            $q->execute([$slot,$school,$future]);
            $time = $q->fetchColumn();
            if (!$time) throw new PartnerAdvisingConflict('This time is no longer available.');
            $q = $pdo->prepare("SELECT 1 FROM partner_advising_slots
                WHERE school_key=? AND student_id=? AND starts_at=? AND status IN ('pending','confirmed')");
            $q->execute([$school,$id,$time]);
            if ($q->fetchColumn()) throw new PartnerAdvisingConflict('You already have a meeting at this time.');
            $pdo->prepare("UPDATE partner_advising_slots SET student_id=?, status='pending', note=?
                WHERE id=? AND school_key=? AND status='open'")->execute([$id,trim($note),$slot,$school]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return;
    }
    if (in_array($action,['accept','deny'],true) && $role==='advisor') {
        $status = $action==='accept' ? 'confirmed' : 'denied';
        $q = $pdo->prepare("UPDATE partner_advising_slots SET status=?
            WHERE id=? AND school_key=? AND advisor_id=? AND status='pending' AND starts_at>?");
        $q->execute([$status,$slot,$school,$id,$future]);
    } elseif ($action==='cancel') {
        $column = $role==='advisor' ? 'advisor_id' : 'student_id';
        $q = $pdo->prepare("UPDATE partner_advising_slots SET status='cancelled'
            WHERE id=? AND school_key=? AND $column=? AND status IN ('open','pending','confirmed') AND starts_at>?");
        $q->execute([$slot,$school,$id,$future]);
    } else {
        throw new DomainException('This action is unavailable for your account.');
    }
    if ($q->rowCount() !== 1) throw new PartnerAdvisingConflict('This meeting can no longer be changed.');
}
