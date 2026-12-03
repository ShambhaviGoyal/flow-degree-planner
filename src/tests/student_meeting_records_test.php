<?php
require __DIR__.'/../backend/features/meeting-records/records.php';
require __DIR__.'/fixtures/meeting_records.php';
$failures=0;
function studentMeetingCheck(bool $ok,string $label): void {global $failures;echo ($ok?'[PASS] ':'[FAIL] ').$label."\n";if(!$ok)$failures++;}
function studentMeetingReject(callable $fn,string $class,string $label): void {try{$fn();studentMeetingCheck(false,$label);}catch(Throwable $e){studentMeetingCheck($e instanceof $class,$label);}}
$pdo=meetingFixture();$student=['id'=>1,'role'=>'student'];
studentMeetingCheck(count(ownedMeetings($pdo,$student))===5,'student meeting list excludes unrelated accounts');
$record=meetingRecord($pdo,$student,101);
studentMeetingCheck(!isset($record['draft']),'student detail never includes advisor draft fields');
studentMeetingCheck($record['summary']['publishedAt']===null,'unpublished summary has an explicit empty state');
$payload=['meetingId'=>101,'action'=>'note','revision'=>0,'body'=>'Ask about internship credit.'];
$record=saveMeetingRecord($pdo,$student,$payload);
studentMeetingCheck($record['privateNote']['body']===$payload['body'],'student note survives a fresh database read');
studentMeetingCheck(meetingRecord($pdo,['id'=>2,'role'=>'advisor'],101)['privateNote']['body']==='','student note is private from the owning advisor');
studentMeetingReject(fn()=>meetingRecord($pdo,['id'=>3,'role'=>'student'],101),MeetingRecordMissing::class,'another student cannot read a meeting by its ID');
studentMeetingReject(fn()=>saveMeetingRecord($pdo,['id'=>3,'role'=>'student'],$payload),MeetingRecordMissing::class,'another student cannot write a meeting by its ID');
studentMeetingReject(fn()=>saveMeetingRecord($pdo,$student,$payload),MeetingRecordConflict::class,'stale note cannot overwrite newer content');
studentMeetingReject(fn()=>saveMeetingRecord($pdo,$student,[...$payload,'action'=>'publish','actions'=>'']),UnexpectedValueException::class,'student cannot publish a summary');
studentMeetingReject(fn()=>saveMeetingRecord($pdo,$student,[...$payload,'body'=>str_repeat('x',10001)]),InvalidArgumentException::class,'oversized note rejected');
studentMeetingReject(fn()=>saveMeetingRecord($pdo,$student,[...$payload,'meetingId'=>'101 OR 1=1']),InvalidArgumentException::class,'SQL expression cannot be used as a meeting ID');
$sqlText="Robert'); DROP TABLE students; --";
$record=saveMeetingRecord($pdo,$student,[...$payload,'revision'=>1,'body'=>$sqlText]);
studentMeetingCheck($record['privateNote']['body']===$sqlText&&(int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn()===2,'SQL-like note stored literally without changing tables');
$html='<img src=x onerror="alert(1)"><script>alert(1)</script>';
$record=saveMeetingRecord($pdo,$student,[...$payload,'revision'=>2,'body'=>$html]);
studentMeetingCheck($record['privateNote']['body']===$html,'HTML-like note stays text for React escaping');
$record=saveMeetingRecord($pdo,$student,[...$payload,'revision'=>3,'body'=>'']);
studentMeetingCheck($record['privateNote']['body']==='','student can intentionally clear saved notes');
exit($failures?1:0);
