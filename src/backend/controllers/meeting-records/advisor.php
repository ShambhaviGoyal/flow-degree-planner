<?php
// Separate advisor entry point: summary writes are not exposed on the student endpoint.
define('ADVISOR_MEETING_RECORDS',true);
require_once __DIR__.'/../../features/meeting-records/advisor_records.php';
require __DIR__.'/records.php';
