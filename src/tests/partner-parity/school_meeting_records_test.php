<?php
declare(strict_types=1);
require_once __DIR__.'/../../backend/features/meeting-records/advisor_records.php';
require_once __DIR__.'/../../backend/features/school-runtime/database.php';
require_once __DIR__.'/../fixtures/meeting_records.php';

// Same IDs in UB and every school expose accidental cross-namespace reads/writes.
$file = tempnam(sys_get_temp_dir(), 'school-meeting-records-');
$checks = 0;
function schoolMeetingCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
}
try {
    $raw = meetingFixture($file);
    $schemas = $raw->query("SELECT name,sql FROM sqlite_master WHERE type='table'")->fetchAll();
    $raw->exec('CREATE TABLE flow_partner_schools(school_key TEXT PRIMARY KEY, table_prefix TEXT, active INTEGER)');
    foreach (array_keys(FLOW_SCHOOL_DIRECTORY) as $school) {
        $prefix = schoolRuntimeTablePrefix($school);
        $raw->prepare('INSERT INTO flow_partner_schools VALUES(?,?,1)')->execute([$school, $prefix]);
        foreach ($schemas as $schema) {
            $name = $schema['name'];
            $raw->exec(preg_replace('/^CREATE TABLE (\w+)/', 'CREATE TABLE '.$prefix.'$1', $schema['sql']));
            $raw->exec("INSERT INTO {$prefix}{$name} SELECT * FROM {$name}");
        }
    }
    $student = ['id'=>1, 'role'=>'student'];
    $advisor = ['id'=>2, 'role'=>'advisor'];
    foreach (array_keys(FLOW_SCHOOL_DIRECTORY) as $school) {
        $pdo = new SchoolScopedPDO('sqlite:'.$file, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC], $school);
        schoolMeetingCheck(count(ownedMeetings($pdo, $student)) === 5, "$school: only owned meetings listed");
        $studentText = "$school private student note";
        $advisorText = "$school private advisor note";
        $record = saveMeetingRecord($pdo, $student, ['action'=>'note','meetingId'=>101,'revision'=>0,'body'=>$studentText]);
        schoolMeetingCheck($record['privateNote']['body'] === $studentText, "$school: student note saved");
        schoolMeetingCheck(meetingRecord($pdo, $advisor, 101)['privateNote']['body'] === '', "$school: advisor cannot see student note");
        saveMeetingRecord($pdo, $advisor, ['action'=>'note','meetingId'=>101,'revision'=>0,'body'=>$advisorText]);
        schoolMeetingCheck(meetingRecord($pdo, $student, 101)['privateNote']['body'] === $studentText, "$school: notes remain role-private");
        saveMeetingRecord($pdo, $advisor, ['action'=>'publish','meetingId'=>101,'revision'=>0,'body'=>"$school shared summary",'actions'=>'Review the plan']);
        $record = meetingRecord($pdo, $student, 101);
        schoolMeetingCheck($record['summary']['body'] === "$school shared summary", "$school: published summary shared with student");
        schoolMeetingCheck($record['summary']['actions'] === 'Review the plan', "$school: next steps saved");
        schoolMeetingCheck(!isset($record['draft']), "$school: advisor draft excluded from student response");
        try {
            saveMeetingRecord($pdo, $student, ['action'=>'publish','meetingId'=>101,'revision'=>1,'body'=>'Unauthorized']);
            throw new LogicException('Student publication accepted');
        } catch (UnexpectedValueException $expected) {
            schoolMeetingCheck(true, "$school: student publication rejected");
        }
        try {
            meetingRecord($pdo, $student, 104);
            throw new LogicException('Unrelated meeting accepted');
        } catch (MeetingRecordMissing $expected) {
            schoolMeetingCheck(true, "$school: unrelated student denied");
        }
    }
    foreach (array_keys(FLOW_SCHOOL_DIRECTORY) as $school) {
        $prefix = schoolRuntimeTablePrefix($school);
        schoolMeetingCheck($raw->query("SELECT published_body FROM {$prefix}meeting_summaries WHERE meeting_id=101")->fetchColumn() === "$school shared summary", "$school: another school did not overwrite its summary");
    }
    schoolMeetingCheck((int)$raw->query('SELECT COUNT(*) FROM meeting_private_notes')->fetchColumn() === 0, 'UB private notes untouched');
    schoolMeetingCheck((int)$raw->query('SELECT COUNT(*) FROM meeting_summaries')->fetchColumn() === 0, 'UB summaries untouched');
    echo "$checks school meeting-record checks passed\n";
} finally {
    @unlink($file);
}
