<?php
declare(strict_types=1);
/** End this school and its central partner login without touching UB's PHPSESSID. */
function serveSchoolLogout(): never
{
    header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);echo json_encode(['success'=>false,'message'=>'Method not allowed.']);exit;}
    $params=session_get_cookie_params();$_SESSION=[];session_destroy();
    setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$params['path'],'secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    schoolRuntimeRestoreSessionStorage(); // the central partner session is not in the school's folder
    session_id('');session_name('FLOWPARTNERSESSID');session_set_cookie_params(['path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);session_start();
    // Never destroy a UB/foreign session ID supplied under the partner cookie name.
    if(($_SESSION['flow_partner_session']??false)===true){$_SESSION=[];session_destroy();}else session_write_close();
    setcookie('FLOWPARTNERSESSID','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    echo json_encode(['success'=>true,'message'=>'You have successfully logged out.']);exit;
}
