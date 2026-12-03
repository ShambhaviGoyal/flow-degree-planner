<?php
declare(strict_types=1);
require_once __DIR__.'/../../features/partner-auth/http.php';
require_once __DIR__.'/../../features/partner-auth/recovery.php';
startPartnerHttpSession();
$method=$_SERVER['REQUEST_METHOD']??'';
if($method==='GET')partnerResponse(200,['success'=>true,'csrfToken'=>$_SESSION['partner_csrf']]);
if($method!=='POST'){header('Allow: GET, POST');partnerResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
partnerRequireCsrf();$input=partnerJsonInput();
try {
    $pdo=connectCourseDatabase();
    if(!partnerAttemptAllowed($pdo,'recovery-ip',$_SERVER['REMOTE_ADDR']??'',10))partnerResponse(429,['success'=>false,'message'=>'Too many attempts. Please try again later.']);
    if(($input['action']??'')==='start'){
        $email=is_string($input['email']??null)?$input['email']:'';
        if(!partnerAttemptAllowed($pdo,'recovery-email',strtolower(trim($email)),3))partnerResponse(429,['success'=>false,'message'=>'Too many attempts. Please try again later.']);
        $config=require __DIR__.'/../../config/database_information.php';$sender=$config['mail_from']??'';
        if(!filter_var($sender,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Sender unavailable.');
        $send=static fn(string $to,string $code):bool=>mail($to,'Your Flow password reset code',"Your code is $code. It expires in 10 minutes.",['From'=>$sender,'Content-Type'=>'text/plain; charset=UTF-8']);
        $_SESSION['partner_recovery_id']=startPartnerRecovery($pdo,is_string($input['school']??null)?$input['school']:'',$email,$send,time());
        partnerResponse(202,['success'=>true,'message'=>'If an approved account exists, a code has been sent to its backup email.']);
    }
    if(($input['action']??'')!=='reset')throw new InvalidArgumentException('Choose a valid recovery action.');
    foreach(['code','password'] as $key)if(!is_string($input[$key]??null))throw new InvalidArgumentException('Enter the code and new password.');
    if(!finishPartnerRecovery($pdo,$_SESSION['partner_recovery_id']??'',$input['code'],$input['password'],time()))partnerResponse(422,['success'=>false,'message'=>'The code is invalid, expired, or has too many attempts.']);
    $_SESSION=['flow_partner_session'=>true,'partner_csrf'=>bin2hex(random_bytes(32))];session_regenerate_id(true);
    partnerResponse(200,['success'=>true,'message'=>'Password updated. Sign in with your new password.']);
}catch(InvalidArgumentException $e){partnerResponse(422,['success'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Partner recovery failed: '.get_class($e));partnerResponse(503,['success'=>false,'message'=>'School password recovery is unavailable. Please try again later.']);}
