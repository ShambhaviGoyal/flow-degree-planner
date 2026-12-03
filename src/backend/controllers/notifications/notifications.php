<?php
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
require_once __DIR__.'/../../features/appointments/scheduling.php';
require_once __DIR__.'/../../features/notifications/notifications.php';
require_once __DIR__.'/../../features/todos/todos.php';
function notificationResponse(int $status,array $body): never {http_response_code($status);echo json_encode($body,JSON_THROW_ON_ERROR);exit;}
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');notificationResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
$user=filter_var($_SESSION['user_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$role=$_SESSION['role']??'';
if($user===false)notificationResponse(401,['success'=>false,'message'=>'Please log in to see your notifications.']);
if(!in_array($role,['student','advisor','admin'],true))notificationResponse(403,['success'=>false,'message'=>'Notifications are not available for this account.']);
$_SESSION['notifications_csrf']??=bin2hex(random_bytes(32));$csrf=$_SESSION['notifications_csrf'];
if($method==='POST'&&!hash_equals($csrf,$_SERVER['HTTP_X_CSRF_TOKEN']??''))notificationResponse(403,['success'=>false,'message'=>'Reload the page and try again.']);
session_write_close();
try{
 $pdo=appointmentDatabase();
 if($method==='POST'){
  $action=$_POST['action']??'';
  if($action==='mark-all-read'){markAllNotificationsRead($pdo,$user);notificationResponse(200,['success'=>true,'unreadCount'=>unreadNotificationCount($pdo,$user)]);}
  if(!in_array($action,['mark-read','dismiss'],true))notificationResponse(422,['success'=>false,'message'=>'Choose a valid action.']);
  $id=filter_var($_POST['notificationId']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($id===false)notificationResponse(422,['success'=>false,'message'=>'Choose a valid notification.']);
  $done=$action==='dismiss'?dismissNotification($pdo,$user,$id):markNotificationRead($pdo,$user,$id);
  if(!$done)notificationResponse(404,['success'=>false,'message'=>'Notification not found.']);
  notificationResponse(200,['success'=>true,'unreadCount'=>unreadNotificationCount($pdo,$user)]);
 }
 notifyQuietly(fn()=>generateUpcomingMeetingNotifications($pdo,$user,$role==='student'?'student':'advisor'));
 if($role==='student')notifyQuietly(fn()=>generateTodoDueNotifications($pdo,$user));
 if(isset($_GET['count']))notificationResponse(200,['success'=>true,'csrfToken'=>$csrf,'unreadCount'=>unreadNotificationCount($pdo,$user)]);
 notificationResponse(200,['success'=>true,'csrfToken'=>$csrf]+listNotifications($pdo,$user));
}catch(Throwable $e){error_log('Notifications: '.$e->getMessage());notificationResponse(503,['success'=>false,'message'=>'Notifications are unavailable right now. Please try again later.']);}
