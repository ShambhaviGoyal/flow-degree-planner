<?php
require_once __DIR__ . '/../notifications/notifications.php';

/** Existing Aptitude availability uses Eastern calendar dates and half-hour rows. */
function usesBlockAvailability(PDO $pdo): bool
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $q = $pdo->query("SHOW COLUMNS FROM advisor_availability LIKE 'block_index'");
        return (bool)$q->fetch();
    }
    foreach ($pdo->query('PRAGMA table_info(advisor_availability)')->fetchAll() as $column) {
        if ($column['name'] === 'block_index') return true;
    }
    return false;
}

function blockTimes(string $date, int $start, int $end): array
{
    if ($start < 0 || $end > 28 || $end <= $start) {
        throw new InvalidArgumentException('Invalid meeting time.');
    }
    $time = sprintf('%02d:%02d', 7 + intdiv($start, 2), ($start % 2) * 30);
    $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $time", new DateTimeZone('America/New_York'));
    if (!$local || $local->format('Y-m-d H:i') !== "$date $time") {
        throw new InvalidArgumentException('Invalid meeting date.');
    }
    $utc = $local->setTimezone(new DateTimeZone('UTC'));
    return [$utc->format('Y-m-d H:i:s'), $utc->modify('+' . (($end - $start) * 30) . ' minutes')->format('Y-m-d H:i:s')];
}

function blockSlotId(int $advisor, string $date, int $row): string
{
    return "$advisor:$date:$row";
}

function blockRequestInput(array $input): array
{
    $id = $input['slotId'] ?? '';
    if (!is_string($id) || !preg_match('/^([1-9][0-9]*):(\d{4}-\d{2}-\d{2}):([0-9]{1,2})$/D', $id, $m)) {
        throw new InvalidArgumentException('Choose an available time.');
    }
    $times = blockTimes($m[2], (int)$m[3], (int)$m[3] + 1);
    $mode = $input['mode'] ?? '';
    $note = $input['note'] ?? '';
    $building = $input['building'] ?? '';
    $room = $input['room'] ?? '';
    if (!in_array($mode, ['Online', 'In person'], true) || !is_string($note) || !is_string($building) || !is_string($room)) {
        throw new InvalidArgumentException('Choose a meeting type and valid meeting details.');
    }
    $note = trim($note); $building = trim($building); $room = trim($room);
    if (mb_strlen($note) > 1000 || mb_strlen($building) > 150 || mb_strlen($room) > 100) {
        throw new InvalidArgumentException('Use at most 1,000 characters for notes, 150 for building, and 100 for room.');
    }
    if ($mode === 'In person' && ($building === '' || $room === '')) {
        throw new InvalidArgumentException('Enter the building and room for your meeting request.');
    }
    return ['advisor' => (int)$m[1], 'date' => $m[2], 'row' => (int)$m[3], 'startsAt' => $times[0],
        'mode' => $mode === 'Online' ? 'online' : 'in-person', 'note' => $note,
        'building' => $mode === 'Online' ? null : $building, 'room' => $mode === 'Online' ? null : $room];
}

function blockLock(PDO $pdo, int $user, string $role): void
{
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $q = $pdo->prepare('SELECT id FROM users WHERE id=? AND role=?' . $lock);
    $q->execute([$user, $role]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException(ucfirst($role) . ' account required.');
}

function publishAvailability(PDO $pdo, int $advisor, array $keys): void
{
    if (!usesBlockAvailability($pdo)) { slotPublishAvailability($pdo, $advisor, $keys); return; }
    // Validate dates and row bounds using the same 90-day contract as the slot schema.
    availabilityBlocks($keys);
    $pdo->beginTransaction();
    try {
        blockLock($pdo, $advisor, 'advisor');
        $today = (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->format('Y-m-d');
        $selected = array_fill_keys($keys, true);
        $q = $pdo->prepare("SELECT meeting_date,start_block,end_block FROM appointment_requests WHERE advisor_id=? AND status='accepted' AND meeting_date>=?");
        $q->execute([$advisor, $today]);
        foreach ($q->fetchAll() as $meeting) {
            for ($row = (int)$meeting['start_block']; $row < (int)$meeting['end_block']; $row++) {
                if (blockTimes($meeting['meeting_date'], $row, $row + 1)[0] > gmdate('Y-m-d H:i:s') && !isset($selected[$meeting['meeting_date'] . ':' . $row])) {
                    throw new AppointmentConflict('A confirmed meeting uses these times. Keep its availability.');
                }
            }
        }
        $pdo->prepare('DELETE FROM advisor_availability WHERE advisor_id=? AND available_date>=?')->execute([$advisor, $today]);
        $q = $pdo->prepare('INSERT INTO advisor_availability(advisor_id,available_date,block_index) VALUES(?,?,?)');
        foreach (array_unique($keys) as $key) {
            [$date, $row] = explode(':', $key);
            $q->execute([$advisor, $date, (int)$row]);
        }
        // Invalidate stale editors in the appointment backend, which shares this table.
        $hasVersions = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? (bool)$pdo->query("SHOW TABLES LIKE 'advisor_schedules'")->fetch()
            : (bool)$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='advisor_schedules'")->fetch();
        if ($hasVersions) {
            $q = $pdo->prepare('SELECT advisor_id FROM advisor_schedules WHERE advisor_id=?');
            $q->execute([$advisor]);
            if ($q->fetchColumn()) $pdo->prepare('UPDATE advisor_schedules SET version=version+1 WHERE advisor_id=?')->execute([$advisor]);
            else $pdo->prepare('INSERT INTO advisor_schedules(advisor_id,version) VALUES(?,1)')->execute([$advisor]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** The time window every new request (or rescheduled request) has to be in. */
function blockAssertBookable(array $data, string $now): void
{
    if ($data['startsAt'] <= $now || $data['startsAt'] > gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') + 90 * 86400)) {
        throw new AppointmentConflict('This time is no longer available. Choose another time.');
    }
}

/** Inserts a pending request. The caller holds the transaction and the advisor and student locks. */
function blockInsertRequest(PDO $pdo, int $student, array $data): int
{
    $q = $pdo->prepare('SELECT student_id FROM students WHERE user_id=?');
    $q->execute([$student]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Create your student profile before requesting a meeting.');
    $q = $pdo->prepare('SELECT block_index FROM advisor_availability WHERE advisor_id=? AND available_date=? AND block_index=?');
    $q->execute([$data['advisor'], $data['date'], $data['row']]);
    if ($q->fetchColumn() === false) throw new AppointmentConflict('This time is no longer available. Choose another time.');
    $q = $pdo->prepare("SELECT request_id FROM appointment_requests WHERE status IN ('pending','accepted') AND (advisor_id=? OR student_user_id=?) AND meeting_date=? AND start_block<? AND end_block>?");
    $q->execute([$data['advisor'], $student, $data['date'], $data['row'] + 1, $data['row']]);
    if ($q->fetch()) throw new AppointmentConflict('This time is already reserved or overlaps another appointment. Choose another time.');
    $q = $pdo->prepare("INSERT INTO appointment_requests(advisor_id,student_user_id,meeting_date,start_block,end_block,meeting_mode,building,room,notes,status) VALUES(?,?,?,?,?,?,?,?,?,'pending')");
    $q->execute([$data['advisor'], $student, $data['date'], $data['row'], $data['row'] + 1, $data['mode'], $data['building'], $data['room'], $data['note']]);
    return (int)$pdo->lastInsertId();
}

function requestAppointment(PDO $pdo, int $student, array $input, ?string $now = null): int
{
    if (!usesBlockAvailability($pdo)) {
        // Both frontends send separate building and room fields now.
        if (($input['mode'] ?? '') === 'In person' && isset($input['building'], $input['room'])) {
            if (!is_string($input['building']) || !is_string($input['room'])) throw new InvalidArgumentException('Enter valid meeting details.');
            $input['location'] = trim($input['building']) . ', Room ' . trim($input['room']);
        }
        return slotRequestAppointment($pdo, $student, $input, $now);
    }
    $data = blockRequestInput($input);
    $now ??= gmdate('Y-m-d H:i:s');
    blockAssertBookable($data, $now);
    $pdo->beginTransaction();
    try {
        // All booking paths in this API serialize against advisor and student account rows.
        blockLock($pdo, $data['advisor'], 'advisor');
        blockLock($pdo, $student, 'student');
        $id = blockInsertRequest($pdo, $student, $data);
        $pdo->commit();
        notifyQuietly(fn() => notifyMeetingEvent($pdo, 'requested', $id));
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function decideAppointment(PDO $pdo, int $advisor, int $id, string $decision): void
{
    if (!usesBlockAvailability($pdo)) { slotDecideAppointment($pdo, $advisor, $id, $decision); return; }
    if (!in_array($decision, ['Scheduled', 'Denied'], true) || $id < 1) throw new InvalidArgumentException('Choose accept or deny.');
    $pdo->beginTransaction();
    try {
        blockLock($pdo, $advisor, 'advisor');
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $q = $pdo->prepare("SELECT * FROM appointment_requests WHERE request_id=? AND advisor_id=? AND status='pending'" . $lock);
        $q->execute([$id, $advisor]);
        $row = $q->fetch();
        if (!$row || blockTimes($row['meeting_date'], (int)$row['start_block'], (int)$row['end_block'])[0] <= gmdate('Y-m-d H:i:s')) {
            throw new AppointmentConflict('This request has already changed or expired. Refresh the requests.');
        }
        if ($decision === 'Scheduled') {
            blockLock($pdo, (int)$row['student_user_id'], 'student');
            $q = $pdo->prepare('SELECT block_index FROM advisor_availability WHERE advisor_id=? AND available_date=? AND block_index>=? AND block_index<?' . $lock);
            $q->execute([$advisor, $row['meeting_date'], $row['start_block'], $row['end_block']]);
            if (count($q->fetchAll()) !== (int)$row['end_block'] - (int)$row['start_block']) {
                throw new AppointmentConflict('This time is no longer available.');
            }
            $q = $pdo->prepare("SELECT request_id FROM appointment_requests WHERE request_id<>? AND status='accepted' AND (advisor_id=? OR student_user_id=?) AND meeting_date=? AND start_block<? AND end_block>?" . $lock);
            $q->execute([$id, $advisor, $row['student_user_id'], $row['meeting_date'], $row['end_block'], $row['start_block']]);
            if ($q->fetch()) throw new AppointmentConflict('This request conflicts with a confirmed meeting.');
        }
        $pdo->prepare("UPDATE appointment_requests SET status=? WHERE request_id=? AND advisor_id=? AND status='pending'")->execute([$decision === 'Scheduled' ? 'accepted' : 'denied', $id, $advisor]);
        $pdo->commit();
        notifyQuietly(fn() => notifyMeetingEvent($pdo, $decision === 'Scheduled' ? 'accepted' : 'denied', $id));
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Cancelling needs migration 027; older databases keep working and report that it is not available yet. */
function supportsCancellation(PDO $pdo): bool
{
    $needed = ['cancelled_by', 'cancelled_at', 'cancel_reason'];
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        foreach ($needed as $column) {
            if (!$pdo->query("SHOW COLUMNS FROM appointment_requests LIKE '$column'")->fetch()) return false;
        }
        return true;
    }
    $present = array_column($pdo->query('PRAGMA table_info(appointment_requests)')->fetchAll(), 'name');
    return !array_diff($needed, $present);
}

/** Rescheduling needs migration 028 on top of 027. */
function supportsReschedule(PDO $pdo): bool
{
    $needed = ['reschedule_requested', 'rescheduled_from_request_id'];
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        foreach ($needed as $column) {
            if (!$pdo->query("SHOW COLUMNS FROM appointment_requests LIKE '$column'")->fetch()) return false;
        }
        return true;
    }
    $present = array_column($pdo->query('PRAGMA table_info(appointment_requests)')->fetchAll(), 'name');
    return !array_diff($needed, $present);
}

function blockCancelReason($value): ?string
{
    if ($value === null || $value === '') return null;
    if (!is_string($value)) throw new InvalidArgumentException('Enter a valid reason.');
    $clean = preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
    if ($clean === null) throw new InvalidArgumentException('Enter a valid reason.');
    $clean = trim($clean);
    if (mb_strlen($clean) > 500) throw new InvalidArgumentException('Reason must be 500 characters or fewer.');
    return $clean === '' ? null : $clean;
}

/**
 * The student or the advisor on a future pending or accepted meeting can cancel it. The time becomes
 * bookable again because only pending and accepted requests block a slot. Returns the details a
 * notification needs. A meeting that is not yours looks the same as one that does not exist.
 */
function cancelAppointment(PDO $pdo, int $user, string $role, int $id, $reason = '', bool $askReschedule = false): array
{
    if (!in_array($role, ['student', 'advisor'], true) || $id < 1) throw new InvalidArgumentException('Select a valid meeting.');
    if ($askReschedule && $role !== 'advisor') throw new InvalidArgumentException('Only an advisor can ask a student to reschedule.');
    if (!usesBlockAvailability($pdo)) throw new InvalidArgumentException('Cancelling meetings is not available for this schedule.');
    if (!supportsCancellation($pdo)) throw new InvalidArgumentException('Cancelling meetings is not available yet.');
    if ($askReschedule && !supportsReschedule($pdo)) throw new InvalidArgumentException('Rescheduling meetings is not available yet.');
    $reason = blockCancelReason($reason);
    $owner = $role === 'advisor' ? 'advisor_id' : 'student_user_id';
    $unavailable = 'This meeting has already changed or can no longer be cancelled. Refresh your meetings.';
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare("SELECT advisor_id,student_user_id FROM appointment_requests WHERE request_id=? AND $owner=?");
        $q->execute([$id, $user]);
        $parties = $q->fetch();
        if (!$parties) throw new AppointmentConflict($unavailable);
        // Same lock order as booking and deciding: advisor first, then student.
        blockLock($pdo, (int)$parties['advisor_id'], 'advisor');
        blockLock($pdo, (int)$parties['student_user_id'], 'student');
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $q = $pdo->prepare("SELECT * FROM appointment_requests WHERE request_id=? AND $owner=?" . $lock);
        $q->execute([$id, $user]);
        $row = $q->fetch();
        if (!$row || !in_array($row['status'], ['pending', 'accepted'], true)) throw new AppointmentConflict($unavailable);
        if (blockTimes($row['meeting_date'], (int)$row['start_block'], (int)$row['end_block'])[0] <= gmdate('Y-m-d H:i:s')) {
            throw new AppointmentConflict('Past meetings cannot be cancelled.');
        }
        $flag = $askReschedule ? ',reschedule_requested=1' : '';
        $q = $pdo->prepare("UPDATE appointment_requests SET status='cancelled',cancelled_by=?,cancelled_at=?,cancel_reason=?$flag WHERE request_id=? AND $owner=? AND status IN ('pending','accepted')");
        $q->execute([$role, gmdate('Y-m-d H:i:s'), $reason, $id, $user]);
        if ($q->rowCount() !== 1) throw new AppointmentConflict($unavailable);
        $pdo->commit();
        notifyQuietly(fn() => notifyMeetingEvent($pdo, 'cancelled', $id));
        return ['id' => $id, 'advisorId' => (int)$row['advisor_id'], 'studentUserId' => (int)$row['student_user_id'],
            'previousStatus' => $row['status'], 'cancelledBy' => $role, 'rescheduleRequested' => $askReschedule, 'date' => $row['meeting_date'], 'startBlock' => (int)$row['start_block']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * A student moves a pending or accepted meeting to another time with the same advisor. The old meeting is
 * cancelled and a new pending request is created in one step, so a failure leaves the old meeting untouched.
 * The advisor reviews the new time. Returns the details a notification will need.
 */
function rescheduleAppointment(PDO $pdo, int $student, int $id, array $input, ?string $now = null): array
{
    if ($id < 1) throw new InvalidArgumentException('Select a valid meeting.');
    if (!usesBlockAvailability($pdo)) throw new InvalidArgumentException('Rescheduling meetings is not available for this schedule.');
    if (!supportsCancellation($pdo) || !supportsReschedule($pdo)) throw new InvalidArgumentException('Rescheduling meetings is not available yet.');
    $unavailable = 'This meeting has already changed or can no longer be rescheduled. Refresh your meetings.';
    $now ??= gmdate('Y-m-d H:i:s');
    $reason = blockCancelReason($input['reason'] ?? '');
    $q = $pdo->prepare('SELECT * FROM appointment_requests WHERE request_id=? AND student_user_id=?');
    $q->execute([$id, $student]);
    $old = $q->fetch();
    // Not yours and does not exist look the same.
    if (!$old) throw new AppointmentConflict($unavailable);
    // Anything the student leaves out keeps the old meeting's details.
    $input['mode'] = $input['mode'] ?? ($old['meeting_mode'] === 'online' ? 'Online' : 'In person');
    $input['building'] = $input['building'] ?? ($old['building'] ?? '');
    $input['room'] = $input['room'] ?? ($old['room'] ?? '');
    $input['note'] = $input['note'] ?? ($old['notes'] ?? '');
    $data = blockRequestInput($input);
    blockAssertBookable($data, $now);
    if ($data['advisor'] !== (int)$old['advisor_id']) throw new InvalidArgumentException('Choose a time with the same advisor.');
    if ($data['date'] === $old['meeting_date'] && $data['row'] === (int)$old['start_block']) throw new InvalidArgumentException('Choose a different time.');
    $pdo->beginTransaction();
    try {
        blockLock($pdo, (int)$old['advisor_id'], 'advisor');
        blockLock($pdo, $student, 'student');
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $q = $pdo->prepare('SELECT * FROM appointment_requests WHERE request_id=? AND student_user_id=?' . $lock);
        $q->execute([$id, $student]);
        $row = $q->fetch();
        if (!$row || !in_array($row['status'], ['pending', 'accepted'], true)) throw new AppointmentConflict($unavailable);
        if (blockTimes($row['meeting_date'], (int)$row['start_block'], (int)$row['end_block'])[0] <= $now) {
            throw new AppointmentConflict('Past meetings cannot be rescheduled.');
        }
        $q = $pdo->prepare("UPDATE appointment_requests SET status='cancelled',cancelled_by='student',cancelled_at=?,cancel_reason=? WHERE request_id=? AND student_user_id=? AND status IN ('pending','accepted')");
        $q->execute([$now, $reason, $id, $student]);
        if ($q->rowCount() !== 1) throw new AppointmentConflict($unavailable);
        $newId = blockInsertRequest($pdo, $student, $data);
        $pdo->prepare('UPDATE appointment_requests SET rescheduled_from_request_id=? WHERE request_id=?')->execute([$id, $newId]);
        $pdo->commit();
        notifyQuietly(fn() => notifyMeetingEvent($pdo, 'rescheduled', $newId, $id));
        return ['cancelledId' => $id, 'newId' => $newId, 'advisorId' => (int)$row['advisor_id'], 'studentUserId' => $student,
            'previousStatus' => $row['status'], 'date' => $data['date'], 'startBlock' => $data['row']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function blockMeeting(array $row): array
{
    [$start, $end] = blockTimes($row['meeting_date'], (int)$row['start_block'], (int)$row['end_block']);
    $status = ['pending' => 'Requested', 'accepted' => 'Scheduled', 'denied' => 'Denied', 'cancelled' => 'Cancelled'][$row['status']];
    // An accepted meeting whose end time has passed is Completed; the stored status stays 'accepted'.
    if ($status === 'Scheduled' && $end <= gmdate('Y-m-d H:i:s')) $status = 'Completed';
    return ['id' => (int)$row['request_id'], 'advisorId' => (int)$row['advisor_id'],
        'advisorName' => explode('@', $row['advisor_email'] ?? '')[0],
        'startsAt' => str_replace(' ', 'T', $start) . 'Z', 'endsAt' => str_replace(' ', 'T', $end) . 'Z',
        'status' => $status,
        'cancelledBy' => $row['cancelled_by'] ?? null,
        'cancelReason' => $row['cancel_reason'] ?? null,
        'rescheduleRequested' => !empty($row['reschedule_requested']),
        'rescheduledFromId' => isset($row['rescheduled_from_request_id']) ? (int)$row['rescheduled_from_request_id'] : null,
        'mode' => $row['meeting_mode'] === 'online' ? 'Online' : 'In person',
        'location' => $row['meeting_mode'] === 'online' ? 'Online' : $row['building'] . ', Room ' . $row['room'],
        'note' => $row['notes']];
}

/** Keep the frontend response contract independent of the deployed table layout. */
function blockCalendarData(PDO $pdo, int $user, string $role): array
{
    $now = gmdate('Y-m-d H:i:s');
    $today = (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->format('Y-m-d');
    if ($role === 'advisor') {
        $q = $pdo->prepare('SELECT * FROM advisor_availability WHERE advisor_id=? AND available_date>=? ORDER BY available_date,block_index');
        $q->execute([$user, $today]);
        $availability = [];
        foreach ($q->fetchAll() as $row) {
            [$start, $end] = blockTimes($row['available_date'], (int)$row['block_index'], (int)$row['block_index'] + 1);
            if ($start > $now) $availability[] = ['starts_at' => $start, 'ends_at' => $end];
        }
        $q = $pdo->prepare("SELECT r.*,s.first_name,s.last_name FROM appointment_requests r LEFT JOIN students s ON s.user_id=r.student_user_id WHERE r.advisor_id=? AND ((r.status='pending' AND r.meeting_date>=?) OR (r.status='accepted' AND r.meeting_date>=?)) ORDER BY r.meeting_date,r.start_block");
        // Ended accepted meetings stay in the list for 90 days so the advisor can reach their notes.
        $q->execute([$user, $today, (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->modify('-90 days')->format('Y-m-d')]);
        $requests = [];
        foreach ($q->fetchAll() as $row) {
            $m = blockMeeting($row);
            if ($m['status'] === 'Requested' && str_replace('T', ' ', substr($m['startsAt'], 0, 19)) <= $now) continue;
            $requests[] = ['appointment_id' => $m['id'], 'first_name' => $row['first_name'] ?? 'Student', 'last_name' => $row['last_name'] ?? '',
                'starts_at' => str_replace('T', ' ', substr($m['startsAt'], 0, 19)), 'ends_at' => str_replace('T', ' ', substr($m['endsAt'], 0, 19)),
                'status' => $m['status'], 'meeting_mode' => $m['mode'], 'location' => $m['location'], 'student_note' => $m['note']];
        }
        return ['availability' => $availability, 'requests' => $requests];
    }
    $q = $pdo->prepare('SELECT student_id FROM students WHERE user_id=?'); $q->execute([$user]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Create your student profile before requesting a meeting.');
    $advisors = $pdo->query("SELECT id,email FROM users WHERE role='advisor' ORDER BY email")->fetchAll();
    $q = $pdo->prepare("SELECT * FROM appointment_requests WHERE status IN ('pending','accepted') AND meeting_date>=? AND (student_user_id=? OR advisor_id IN (SELECT id FROM users WHERE role='advisor'))");
    $q->execute([$today, $user]); $reserved = $q->fetchAll();
    $q = $pdo->prepare("SELECT v.* FROM advisor_availability v JOIN users u ON u.id=v.advisor_id AND u.role='advisor' WHERE v.available_date>=? AND v.available_date<=? ORDER BY v.available_date,v.block_index,v.advisor_id");
    $q->execute([$today, (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->modify('+90 days')->format('Y-m-d')]);
    $slots = [];
    foreach ($q->fetchAll() as $row) {
        [$start, $end] = blockTimes($row['available_date'], (int)$row['block_index'], (int)$row['block_index'] + 1);
        if ($start <= $now || $start > gmdate('Y-m-d H:i:s', time() + 90 * 86400)) continue;
        $occupied = false;
        foreach ($reserved as $r) {
            if (($r['advisor_id'] == $row['advisor_id'] || $r['student_user_id'] == $user) && $r['meeting_date'] === $row['available_date'] && $r['start_block'] <= $row['block_index'] && $r['end_block'] > $row['block_index']) { $occupied = true; break; }
        }
        if (!$occupied) $slots[] = ['id' => blockSlotId((int)$row['advisor_id'], $row['available_date'], (int)$row['block_index']), 'advisorId' => (int)$row['advisor_id'], 'startsAt' => str_replace(' ', 'T', $start) . 'Z', 'endsAt' => str_replace(' ', 'T', $end) . 'Z'];
    }
    $q = $pdo->prepare('SELECT r.*,u.email AS advisor_email FROM appointment_requests r JOIN users u ON u.id=r.advisor_id WHERE r.student_user_id=? ORDER BY r.meeting_date DESC,r.start_block DESC');
    $q->execute([$user]);
    return ['advisors' => array_map(fn($a) => ['id' => (int)$a['id'], 'name' => explode('@', $a['email'])[0], 'email' => $a['email']], $advisors),
        'slots' => $slots, 'appointments' => array_map('blockMeeting', $q->fetchAll())];
}
