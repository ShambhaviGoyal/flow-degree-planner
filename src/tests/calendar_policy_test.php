<?php
require_once __DIR__.'/../backend/features/validation/policy.php';
$calendar=json_decode(file_get_contents(__DIR__.'/../backend/config/academic-calendar.json'),true,32,JSON_THROW_ON_ERROR);
$cases=json_decode(file_get_contents(__DIR__.'/fixtures/calendar_policy_cases.json'),true,32,JSON_THROW_ON_ERROR);
$results=[];
foreach ($cases as $case) {
    $config=$calendar;
    foreach ($case['overrides'] ?? [] as $row) $config['schools'][$case['school']]['terms'][]=$row;
    $result=flowCalculateCurrentTerm($config,$case['school'],new DateTimeImmutable($case['now']));
    foreach ($case['expected'] as $key=>$value) if ($result[$key]!==$value) throw new RuntimeException($case['label'].' wrong '.$key);
    $results[]=$result;
}
// Boundary validation still rejects past planning, while preserving server-owned history.
foreach (['2027-05-01T04:00:00Z','2030-11-23T17:00:00Z','2040-11-23T17:00:00Z','2100-11-23T17:00:00Z'] as $stamp) {
    $now=new DateTimeImmutable($stamp);$term=flowCurrentTerm('ub',$now);
    flowTerm($term['term'],$term['year'],'planned',null,'ub',$now);
    flowTerm('Fall',2015,'completed',['term'=>'Fall','year'=>2015,'status'=>'completed'],'ub',$now);
    flowTerm('Spring',2016,'completed',null,'ub',$now);
    try { flowTerm('Spring',2015,'completed',null,'ub',$now); throw new RuntimeException('New legacy history accepted'); } catch (InvalidArgumentException) {}
    try { flowTerm('Fall',$term['year']-1,'planned',null,'ub',$now); throw new RuntimeException('Past planning accepted'); } catch (InvalidArgumentException) {}
    try { flowTerm('Fall',2014,'completed',['term'=>'Fall','year'=>2015,'status'=>'completed'],'ub',$now); throw new RuntimeException('Changed invalid legacy date accepted'); } catch (InvalidArgumentException) {}
}
if (getenv('FLOW_CALENDAR_JSON')==='1') echo json_encode($results,JSON_THROW_ON_ERROR);
else echo 'All '.count($results)." calendar boundary cases and future/legacy validation checks passed.\n";
