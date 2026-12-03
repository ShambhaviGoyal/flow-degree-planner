<?php
require_once __DIR__.'/../../features/student-profile/http.php';
$session=studentProfileSession(['GET']);
try {
    $pdo=connectCourseDatabase();$id=profileStudentId($pdo,(int)$session['user_id'],$session['email']??'');$x=$id===null?[]:profileExtension($pdo,$id);
    if(empty($x['photo_data'])||!in_array($x['photo_mime']??'', ['image/jpeg','image/png','image/webp'],true))studentProfileResponse(404,['error'=>'Profile photo not found.']);
    header('Content-Type: '.$x['photo_mime']);header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: default-src 'none'; sandbox");header('Cache-Control: private, no-store');echo $x['photo_data'];
}catch(Throwable $e){error_log('Student profile photo: '.$e->getMessage());studentProfileResponse(503,['error'=>'Unable to load your profile picture.']);}
