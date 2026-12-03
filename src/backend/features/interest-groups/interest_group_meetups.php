<?php

require_once __DIR__ . '/interest_groups.php';

const INTEREST_GROUP_MEETUP_DISPLAY_TIMEZONE = 'America/New_York';

class InterestGroupMeetupNotFoundException extends RuntimeException {}

class InterestGroupMeetupSlotNotFoundException extends RuntimeException {}

/** Only a UTC timestamp with whole seconds is accepted at the API boundary. */
function parseInterestGroupMeetupUtc(mixed $value): DateTimeImmutable
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $value)) {
        throw new InvalidArgumentException('Use an ISO 8601 UTC timestamp ending in Z.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
    if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $value) {
        throw new InvalidArgumentException('A valid UTC timestamp is required.');
    }
    return $date;
}

function validateInterestGroupMeetupSlotTimes(mixed $startsAt, mixed $endsAt): array
{
    $start = parseInterestGroupMeetupUtc($startsAt);
    $end = parseInterestGroupMeetupUtc($endsAt);
    if ($end <= $start) throw new InvalidArgumentException('End time must be after start time.');
    if ($start <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
        throw new InvalidArgumentException('Proposed slots must start in the future.');
    }
    return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
}

function formatInterestGroupMeetupUtc(string $value): string
{
    return str_replace(' ', 'T', $value) . 'Z';
}

function parseInterestGroupMeetupAvailability(mixed $value): ?string
{
    return in_array($value, ['available', 'maybe', 'unavailable'], true) ? $value : null;
}

function requireInterestGroupMeetupRole(PDO $pdo, int $studentId, int $groupId, bool $admin = false): void
{
    $lock = $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite' ? ' FOR UPDATE' : '';
    $statement = $pdo->prepare('SELECT `role` FROM interest_group_memberships WHERE group_id = ? AND student_id = ?' . $lock);
    $statement->execute([$groupId, $studentId]);
    $role = $statement->fetchColumn();
    if ($role === false) {
        if (!interestGroupExists($pdo, $groupId)) throw new InterestGroupNotFoundException();
        throw new InterestGroupMembershipRequiredException('Join this group to view its meetups.');
    }
    if ($admin && $role !== 'admin') throw new InterestGroupAdminRequiredException('Group admin access required.');
}

function interestGroupMeetupSlotRow(PDO $pdo, int $groupId, int $slotId): array
{
    $lock = $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite' ? ' FOR UPDATE' : '';
    $statement = $pdo->prepare('SELECT slot_id, group_id, starts_at_utc, ends_at_utc, publication_state
        FROM interest_group_meetup_slots WHERE group_id = ? AND slot_id = ?' . $lock);
    $statement->execute([$groupId, $slotId]);
    $slot = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$slot) throw new InterestGroupMeetupSlotNotFoundException();
    return $slot;
}

function formatInterestGroupMeetupSlot(array $row): array
{
    return [
        'slot_id' => (int)$row['slot_id'],
        'group_id' => (int)$row['group_id'],
        'starts_at' => formatInterestGroupMeetupUtc($row['starts_at_utc']),
        'ends_at' => formatInterestGroupMeetupUtc($row['ends_at_utc']),
        'availability' => $row['availability'] ?? null,
    ];
}

function listInterestGroupMeetupSlotsUnlocked(PDO $pdo, int $studentId, int $groupId): array
{
    requireInterestGroupMeetupRole($pdo, $studentId, $groupId);
    $statement = $pdo->prepare('SELECT slot.slot_id, slot.group_id, slot.starts_at_utc, slot.ends_at_utc,
            availability.status AS availability
        FROM interest_group_meetup_slots AS slot
        LEFT JOIN interest_group_meetup_availability AS availability
            ON availability.slot_id = slot.slot_id AND availability.group_id = slot.group_id
            AND availability.student_id = ?
        WHERE slot.group_id = ? AND slot.publication_state = \'proposed\' ORDER BY slot.starts_at_utc, slot.slot_id');
    $statement->execute([$studentId, $groupId]);
    return array_map('formatInterestGroupMeetupSlot', $statement->fetchAll(PDO::FETCH_ASSOC));
}

function createInterestGroupMeetupSlot(PDO $pdo, int $studentId, int $groupId,
    mixed $startsAt, mixed $endsAt): array
{
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        requireInterestGroupMeetupRole($pdo, $studentId, $groupId, true);
        [$start, $end] = validateInterestGroupMeetupSlotTimes($startsAt, $endsAt);
        $statement = $pdo->prepare('INSERT INTO interest_group_meetup_slots
            (group_id, starts_at_utc, ends_at_utc, created_by_student_id) VALUES (?, ?, ?, ?)');
        $statement->execute([$groupId, $start, $end, $studentId]);
        $slot = formatInterestGroupMeetupSlot([
            'slot_id' => (int)$pdo->lastInsertId(), 'group_id' => $groupId,
            'starts_at_utc' => $start, 'ends_at_utc' => $end,
        ]);
        $pdo->commit();
        return $slot;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && $error->getCode() === '23000') {
            throw new InterestGroupConflictException('This meetup slot already exists.');
        }
        throw $error;
    }
}

function saveInterestGroupMeetupAvailability(PDO $pdo, int $studentId, int $groupId,
    int $slotId, mixed $status): array
{
    $status = parseInterestGroupMeetupAvailability($status);
    if ($status === null) throw new InvalidArgumentException('A valid availability status is required.');
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        requireInterestGroupMeetupRole($pdo, $studentId, $groupId);
        $slot = interestGroupMeetupSlotRow($pdo, $groupId, $slotId);
        if ($slot['publication_state'] !== 'proposed') throw new InterestGroupConflictException('This proposal has already been consumed.');
        if ($slot['starts_at_utc'] <= gmdate('Y-m-d H:i:s')) {
            throw new InterestGroupConflictException('Availability cannot be changed after a slot starts.');
        }
        $statement = $pdo->prepare('SELECT status FROM interest_group_meetup_availability
            WHERE slot_id = ? AND student_id = ?');
        $statement->execute([$slotId, $studentId]);
        if ($statement->fetchColumn() === false) {
            $statement = $pdo->prepare('INSERT INTO interest_group_meetup_availability
                (slot_id, group_id, student_id, status) VALUES (?, ?, ?, ?)');
            $statement->execute([$slotId, $groupId, $studentId, $status]);
        } else {
            $statement = $pdo->prepare('UPDATE interest_group_meetup_availability
                SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE slot_id = ? AND student_id = ?');
            $statement->execute([$status, $slotId, $studentId]);
        }
        $pdo->commit();
        return ['slot_id' => $slotId, 'group_id' => $groupId, 'status' => $status];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function listInterestGroupMeetupAvailabilityUnlocked(PDO $pdo, int $studentId, int $groupId): array
{
    requireInterestGroupMeetupRole($pdo, $studentId, $groupId, true);
    $statement = $pdo->prepare('SELECT slot_id, group_id, starts_at_utc, ends_at_utc
        FROM interest_group_meetup_slots WHERE group_id = ? AND publication_state = \'proposed\' ORDER BY starts_at_utc, slot_id');
    $statement->execute([$groupId]);
    $slots = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $slot = formatInterestGroupMeetupSlot($row);
        unset($slot['availability']);
        $slot['counts'] = ['available' => 0, 'maybe' => 0, 'unavailable' => 0];
        $slot['responses'] = [];
        $slots[$slot['slot_id']] = $slot;
    }
    $statement = $pdo->prepare('SELECT response.slot_id, response.student_id, response.status,
            student.first_name, student.last_name
        FROM interest_group_meetup_availability AS response
        JOIN students AS student ON student.student_id = response.student_id
        WHERE response.group_id = ?
        ORDER BY response.slot_id, LOWER(student.first_name), LOWER(student.last_name), student.student_id');
    $statement->execute([$groupId]);
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $slotId = (int)$row['slot_id'];
        if (!isset($slots[$slotId])) continue;
        $slots[$slotId]['counts'][$row['status']]++;
        $slots[$slotId]['responses'][] = [
            'student_id' => (int)$row['student_id'],
            'full_name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'status' => $row['status'],
        ];
    }
    return array_values($slots);
}

function formatInterestGroupMeetup(array $row): array
{
    return [
        'meetup_id' => (int)$row['meetup_id'],
        'version' => (int)$row['version'],
        'source_times_match' => $row['starts_at_utc'] === $row['source_starts_at_utc'] && $row['ends_at_utc'] === $row['source_ends_at_utc'],
        'group_id' => (int)$row['group_id'],
        'slot_id' => (int)$row['selected_slot_id'],
        'title' => $row['title'],
        'location' => $row['location'],
        'starts_at' => formatInterestGroupMeetupUtc($row['starts_at_utc']),
        'ends_at' => formatInterestGroupMeetupUtc($row['ends_at_utc']),
    ];
}

function listInterestGroupMeetupsUnlocked(PDO $pdo, int $studentId, int $groupId): array
{
    requireInterestGroupMeetupRole($pdo, $studentId, $groupId);
    $statement = $pdo->prepare(interestGroupManagedMeetupSelect() . '
        WHERE m.group_id = ? AND m.starts_at_utc >= ? ORDER BY m.starts_at_utc, m.meetup_id');
    $statement->execute([$groupId, gmdate('Y-m-d H:i:s')]);
    return array_map(function ($row) use ($pdo) {
        $meetup = formatInterestGroupMeetup($row);
        $linked = interestGroupAnnouncement($pdo, 'meetup_id', $meetup['meetup_id']);
        $meetup['announcement'] = $linked ? formatInterestGroupAnnouncement($linked) : null;
        return $meetup;
    }, $statement->fetchAll(PDO::FETCH_ASSOC));
}

function publishInterestGroupMeetup(PDO $pdo, int $studentId, int $groupId, int $slotId,
    mixed $title, mixed $location): array
{
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        requireInterestGroupMeetupRole($pdo, $studentId, $groupId, true);
        $slot = interestGroupMeetupSlotRow($pdo, $groupId, $slotId);
        $title = validateInterestGroupName($title, 'Meeting title', 150);
        $location = validateInterestGroupName($location, 'Location', 200);
        if ($slot['publication_state'] !== 'proposed') {
            $existing = interestGroupAnnouncement($pdo, 'source_slot_id', $slotId);
            if (!$existing || $existing['meetup_id'] === null || $existing['state'] !== 'published') {
                throw new InterestGroupConflictException('This proposal has already been consumed.');
            }
            if ($existing['publication_title'] !== $title || $existing['publication_location'] !== $location) {
                throw new InterestGroupConflictException('This slot was published with different details.');
            }
            $q = $pdo->prepare(interestGroupManagedMeetupSelect().' WHERE m.meetup_id=? AND m.group_id=?');
            $q->execute([$existing['meetup_id'], $groupId]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new InterestGroupConflictException('This meetup is no longer available.');
            $meetup = formatInterestGroupMeetup($row);
            $meetup['announcement'] = formatInterestGroupAnnouncement($existing);
            $meetup['replayed'] = true;
            $pdo->commit();
            return $meetup;
        }
        if (!interestGroupAnnouncementSchemaAvailable($pdo)) {
            throw new InterestGroupPublicationUnavailableException('Apply migration 055 before publishing meetups.');
        }
        if (!notificationsAvailable($pdo)) {
            throw new InterestGroupPublicationUnavailableException('Apply the notification migration before publishing meetups.');
        }
        if ($slot['starts_at_utc'] <= gmdate('Y-m-d H:i:s')) {
            throw new InterestGroupConflictException('A past slot cannot be published.');
        }
        $statement = $pdo->prepare('INSERT INTO interest_group_meetups
            (group_id, selected_slot_id, title, location, starts_at_utc, ends_at_utc, published_by_student_id)
            VALUES (?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$groupId, $slotId, $title, $location,
            $slot['starts_at_utc'], $slot['ends_at_utc'], $studentId]);
        $meetupId = (int)$pdo->lastInsertId();
        $statement = $pdo->prepare("UPDATE interest_group_meetup_slots SET publication_state = 'consumed' WHERE slot_id = ? AND group_id = ?");
        $statement->execute([$slotId, $groupId]);
        $meetup = formatInterestGroupMeetup([
            'version' => 1, 'source_starts_at_utc' => $slot['starts_at_utc'], 'source_ends_at_utc' => $slot['ends_at_utc'],
            'meetup_id' => $meetupId, 'group_id' => $groupId,
            'selected_slot_id' => $slotId, 'title' => $title, 'location' => $location,
            'starts_at_utc' => $slot['starts_at_utc'], 'ends_at_utc' => $slot['ends_at_utc'],
        ]);
        $meetup['announcement'] = createInterestGroupMeetupAnnouncement($pdo, $studentId, $meetup);
        notifyInterestGroupMeetup($pdo, $meetup['meetup_id'], $studentId);
        $meetup['replayed'] = false;
        $pdo->commit();
        return $meetup;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}


function interestGroupManagedMeetupSelect(): string
{
    return 'SELECT m.*, s.starts_at_utc AS source_starts_at_utc, s.ends_at_utc AS source_ends_at_utc
        FROM interest_group_meetups AS m JOIN interest_group_meetup_slots AS s
        ON s.slot_id = m.selected_slot_id AND s.group_id = m.group_id';
}

/** Group -> current membership -> source slot -> meetup. All writers use the group gate.
 * The preliminary lookup only discovers the immutable source ID; authorization precedes it.
 */
function manageInterestGroupMeetup(PDO $pdo, int $studentId, int $groupId, int $meetupId,
    int $version, ?array $changes): array
{
    if ($version < 1) throw new InvalidArgumentException('A positive version is required.');
    $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        requireInterestGroupMeetupRole($pdo, $studentId, $groupId, true);
        $statement = $pdo->prepare('SELECT selected_slot_id FROM interest_group_meetups WHERE group_id = ? AND meetup_id = ?');
        $statement->execute([$groupId, $meetupId]);
        $slotId = $statement->fetchColumn();
        if ($slotId === false) throw new InterestGroupMeetupNotFoundException();
        interestGroupMeetupSlotRow($pdo, $groupId, (int)$slotId);
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
        $statement = $pdo->prepare('SELECT * FROM interest_group_meetups WHERE group_id = ? AND meetup_id = ?' . $lock);
        $statement->execute([$groupId, $meetupId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new InterestGroupMeetupNotFoundException();
        if ((int)$row['version'] !== $version) throw new InterestGroupConflictException('The meetup changed. Refresh before editing or deleting.');
        if ($changes === null) {
            $snapshot = formatInterestGroupMeetup([...$row, 'source_starts_at_utc'=>$row['starts_at_utc'], 'source_ends_at_utc'=>$row['ends_at_utc']]);
            syncInterestGroupMeetupAnnouncement($pdo, $snapshot, true);
            $statement = $pdo->prepare('DELETE FROM interest_group_meetups WHERE meetup_id = ? AND group_id = ? AND version = ?');
            $statement->execute([$meetupId, $groupId, $version]);
            $result = ['meetup_id' => $meetupId, 'group_id' => $groupId,
                'source_slot_id' => (int)$slotId, 'source_slot_state' => 'consumed'];
        } else {
            $title = validateInterestGroupName($changes['title'] ?? null, 'Meeting title', 150);
            $location = validateInterestGroupName($changes['location'] ?? null, 'Location', 200);
            $start = parseInterestGroupMeetupUtc($changes['starts_at'] ?? null);
            $end = parseInterestGroupMeetupUtc($changes['ends_at'] ?? null);
            if ($end <= $start) throw new InvalidArgumentException('End time must be after start time.');
            $startsAt = $start->format('Y-m-d H:i:s'); $endsAt = $end->format('Y-m-d H:i:s');
            $changedTime = $startsAt !== $row['starts_at_utc'] || $endsAt !== $row['ends_at_utc'];
            if ($changedTime && $start <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
                throw new InvalidArgumentException('Changed schedules must start in the future.');
            }
            $statement = $pdo->prepare('UPDATE interest_group_meetups SET title = ?, location = ?, starts_at_utc = ?, ends_at_utc = ?, version = version + 1
                WHERE meetup_id = ? AND group_id = ? AND version = ?');
            $statement->execute([$title, $location, $startsAt, $endsAt, $meetupId, $groupId, $version]);
            $statement = $pdo->prepare(interestGroupManagedMeetupSelect() . ' WHERE m.meetup_id = ? AND m.group_id = ?');
            $statement->execute([$meetupId, $groupId]);
            $result = ['meetup' => formatInterestGroupMeetup($statement->fetch(PDO::FETCH_ASSOC))];
            syncInterestGroupMeetupAnnouncement($pdo, $result['meetup']);
            $linked = interestGroupAnnouncement($pdo, 'meetup_id', $meetupId);
            $result['meetup']['announcement'] = $linked ? formatInterestGroupAnnouncement($linked) : null;
        }
        $pdo->commit();
        return $result;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

/** Serialize authorization and all response reads with membership/role changes. */
function readInterestGroupMeetupContent(PDO $pdo, int $groupId, callable $read): array
{
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        lockInterestGroupForRoleChange($pdo, $groupId);
        $result = $read();
        if ($ownsTransaction) $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function listInterestGroupMeetupSlots(PDO $pdo, int $studentId, int $groupId): array
{
    return readInterestGroupMeetupContent($pdo, $groupId, fn() => listInterestGroupMeetupSlotsUnlocked($pdo, $studentId, $groupId));
}

function listInterestGroupMeetupAvailability(PDO $pdo, int $studentId, int $groupId): array
{
    return readInterestGroupMeetupContent($pdo, $groupId, fn() => listInterestGroupMeetupAvailabilityUnlocked($pdo, $studentId, $groupId));
}

function listInterestGroupMeetups(PDO $pdo, int $studentId, int $groupId): array
{
    return readInterestGroupMeetupContent($pdo, $groupId, fn() => listInterestGroupMeetupsUnlocked($pdo, $studentId, $groupId));
}
