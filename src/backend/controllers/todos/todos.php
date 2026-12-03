<?php
// To-do planner endpoint. Students: GET list; POST create / update / done / delete.
// Advisors: GET their students and assigned tasks; POST assign / remove.
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
require_once __DIR__.'/../../features/appointments/scheduling.php';
require_once __DIR__.'/../../features/todos/todos.php';
function todoResponse(int $status,array $body): never {http_response_code($status);echo json_encode($body,JSON_THROW_ON_ERROR);exit;}
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');todoResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
$user=filter_var($_SESSION['user_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$role=$_SESSION['role']??'';
if($user===false)todoResponse(401,['success'=>false,'message'=>'Please log in to see your planner.']);
if(!in_array($role,['student','advisor'],true))todoResponse(403,['success'=>false,'message'=>'The planner is available to students and advisors.']);
$_SESSION['todos_csrf']??=bin2hex(random_bytes(32));$csrf=$_SESSION['todos_csrf'];
if($method==='POST'&&!hash_equals($csrf,$_SERVER['HTTP_X_CSRF_TOKEN']??''))todoResponse(403,['success'=>false,'message'=>'Reload the page and try again.']);
session_write_close();
$id=fn()=>filter_var($_POST['todoId']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
try{
 $pdo=appointmentDatabase();
 if($method==='POST'){
  $action=$_POST['action']??'';
  if($role==='student'){
   if($action==='create'){$new=createTodo($pdo,$user,$_POST);todoResponse(201,['success'=>true,'todoId'=>$new,'message'=>'Task added.']);}
   if(!in_array($action,['update','done','reopen','delete'],true))todoResponse(422,['success'=>false,'message'=>'Choose a valid action.']);
   $todo=$id();if($todo===false)todoResponse(422,['success'=>false,'message'=>'Choose a valid task.']);
   if($action==='update'){updateTodo($pdo,$user,$todo,$_POST);todoResponse(200,['success'=>true,'message'=>'Task updated.']);}
   if($action==='delete'){deleteTodo($pdo,$user,$todo);todoResponse(200,['success'=>true,'message'=>'Task deleted.']);}
   setTodoDone($pdo,$user,$todo,$action==='done');todoResponse(200,['success'=>true,'message'=>$action==='done'?'Task marked done.':'Task reopened.']);
  }
  if($action==='assign'){
   $student=filter_var($_POST['studentId']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if($student===false)todoResponse(422,['success'=>false,'message'=>'Choose a student.']);
   $new=assignTodo($pdo,$user,$student,$_POST);todoResponse(201,['success'=>true,'todoId'=>$new,'message'=>'Task assigned.']);
  }
  if($action==='remove'){
   $todo=$id();if($todo===false)todoResponse(422,['success'=>false,'message'=>'Choose a valid task.']);
   removeAssignedTodo($pdo,$user,$todo);todoResponse(200,['success'=>true,'message'=>'Task removed.']);
  }
  todoResponse(422,['success'=>false,'message'=>'Choose a valid action.']);
 }
 todoResponse(200,['success'=>true,'csrfToken'=>$csrf]+($role==='student'?listStudentTodos($pdo,$user):listAdvisorAssigned($pdo,$user)));
}catch(TodoRefused $e){todoResponse($e->getMessage()==='Task not found.'?404:403,['success'=>false,'message'=>$e->getMessage()]);}
catch(InvalidArgumentException $e){todoResponse(422,['success'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Todos: '.$e->getMessage());todoResponse(503,['success'=>false,'message'=>'The planner is unavailable right now. Please try again later.']);}
