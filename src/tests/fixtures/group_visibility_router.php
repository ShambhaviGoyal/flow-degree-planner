<?php
if (parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/__test/session') {
 session_start();session_regenerate_id(true);
 $_SESSION=['user_id'=>(int)($_GET['user'] ?? 1),'role'=>($_GET['role'] ?? 'student')];
 header('Content-Type: application/json');echo json_encode(['success'=>true]);return;
}
if (parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/__test/token') { session_start(); header('Content-Type: application/json'); echo json_encode(['csrfToken'=>$_SESSION['interest_groups_csrf'] ?? '']); return; }
return false;
