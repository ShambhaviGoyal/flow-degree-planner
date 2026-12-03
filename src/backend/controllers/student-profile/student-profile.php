<?php
require_once __DIR__.'/../../features/student-profile/http.php';
$session=studentProfileSession(['GET','POST']);
try {
    $pdo=connectCourseDatabase();$id=profileStudentId($pdo,(int)$session['user_id'],$session['email']??'');
    if($id===null)studentProfileResponse(404,['error'=>'No student profile is linked to this login account.']);
    if(($_SERVER['REQUEST_METHOD']??'')==='POST') {
        $action=$_POST['action']??'';
        if($action==='add_interest') {
            $interest=profileText($_POST['interest_name']??'',100,'Interest',true);
            $pdo->beginTransaction();
            try {
                $q=$pdo->prepare('SELECT student_id FROM students WHERE student_id=?'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));$q->execute([$id]);
                foreach(profileList($pdo,'student_interests','interest_name',$id) as $value)if(mb_strtolower($value)===mb_strtolower($interest))throw new InvalidArgumentException('That interest is already on your profile.');
                $pdo->prepare('INSERT INTO student_interests(student_id,interest_name) VALUES(?,?)')->execute([$id,$interest]);
                $x=profileExtension($pdo,$id);if($x['available']){if(isset($x['student_id']))$pdo->prepare('UPDATE student_profile_extensions SET revision=revision+1 WHERE student_id=?')->execute([$id]);else $pdo->prepare('INSERT INTO student_profile_extensions(student_id,revision) VALUES(?,1)')->execute([$id]);}
                $pdo->commit();
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        } elseif($action==='update_profile') {
            $raw=$_POST['profile']??'';if(!is_string($raw)||strlen($raw)>524288)throw new InvalidArgumentException('Profile information is too large or invalid.');
            $input=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($input))throw new InvalidArgumentException('Submit valid profile information.');
            $data=validateProfileUpdate($input,readStudentProfile($pdo,$id));$photo=null;$remove=($_POST['removePhoto']??'0')==='1';
            if(isset($_FILES['photo'])&&($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){$f=$_FILES['photo'];if(($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||filesize($f['tmp_name'])>STUDENT_PHOTO_LIMIT)throw new InvalidArgumentException('Choose a JPG, PNG or WebP image up to 2 MB.');$photo=validateProfilePhoto(file_get_contents($f['tmp_name']));}
            if($photo&&$remove)throw new InvalidArgumentException('Choose a photo or remove it, not both.');
            $result=saveStudentProfile($pdo,$id,$data,$photo,$remove);studentProfileResponse(200,$result+['csrfToken'=>$session['profile_csrf']]);
        } else throw new InvalidArgumentException('Choose a valid profile action.');
    }
    studentProfileResponse(200,readStudentProfile($pdo,$id)+['csrfToken'=>$session['profile_csrf']]);
}catch(StudentProfileConflict $e){studentProfileResponse(409,['error'=>$e->getMessage()]);}
catch(InvalidArgumentException|JsonException $e){studentProfileResponse(422,['error'=>$e instanceof JsonException?'Submit valid profile information.':$e->getMessage()]);}
catch(Throwable $e){error_log('Student profile: '.$e->getMessage());studentProfileResponse(503,['error'=>'Unable to load or save your profile right now. Your changes have not been saved.']);}
