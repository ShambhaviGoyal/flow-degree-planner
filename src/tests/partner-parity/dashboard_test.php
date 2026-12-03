<?php
declare(strict_types=1);
require_once __DIR__.'/../../backend/features/school-runtime/dashboard.php';
$p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$p->exec("CREATE TABLE users(id INT,email TEXT,role TEXT);INSERT INTO users VALUES(1,'advisor@buffalostate.edu','advisor'),(2,'other@buffalostate.edu','advisor');
CREATE TABLE advisor_profiles(user_id INT,first_name TEXT,last_name TEXT,department TEXT,office_number TEXT);INSERT INTO advisor_profiles VALUES(1,'Taylor','Morgan','Math','204');
CREATE TABLE students(student_id INT,user_id INT,first_name TEXT,last_name TEXT,preferred_name TEXT);INSERT INTO students VALUES(10,100,'Alex','Student','Alex');
CREATE TABLE appointment_requests(request_id INT,advisor_id INT,student_user_id INT,meeting_date TEXT,start_block INT,end_block INT,meeting_mode TEXT,building TEXT,room TEXT,notes TEXT,status TEXT);
INSERT INTO appointment_requests VALUES(1,1,100,'2026-11-13',4,5,'online',NULL,NULL,'Discuss courses','accepted'),(2,1,100,'2026-11-13',6,7,'online',NULL,NULL,'Pending','pending'),(3,2,100,'2026-11-13',4,5,'online',NULL,NULL,'Other advisor','accepted'),(4,1,100,'2026-11-10',4,5,'online',NULL,NULL,'Past','accepted');");
$r=readSchoolAdvisorDashboard($p,1,new DateTimeImmutable('2026-11-11T12:00:00Z'));
if(count($r['upcomingAppointments'])!==1||$r['upcomingAppointments'][0]['id']!==1||$r['upcomingAppointments'][0]['student']['displayName']!=='Alex')throw new RuntimeException('Dashboard must show only this advisor’s future accepted requests.');
echo "School dashboard uses saved accepted meetings and excludes pending, past and other-advisor meetings.\n";
