<?php
// CLI-only, isolated empty database. Never deploy this fixture or its session router.
if(PHP_SAPI!=='cli'||getenv('FLOW_TEST_ALLOW_DISPOSABLE')!=='1')throw new RuntimeException('Disposable opt-in required.');
require_once __DIR__.'/../../backend/features/interest-groups/interest_group_meetups.php';
$p=connectCourseDatabase();$db=$p->query('SELECT DATABASE()')->fetchColumn();
if(!preg_match('/^flow282_test_[A-Za-z0-9_]+$/D',$db)||$p->query('SHOW TABLES')->fetchColumn()!==false)throw new RuntimeException('Empty flow282_test_* database required.');
$p->exec("CREATE TABLE users(id INT PRIMARY KEY) ENGINE=InnoDB;INSERT INTO users VALUES(1),(2),(3);
 CREATE TABLE students(student_id INT PRIMARY KEY,user_id INT UNIQUE,first_name VARCHAR(100),last_name VARCHAR(100),preferred_name VARCHAR(100)) ENGINE=InnoDB;
 CREATE TABLE student_interests(student_id INT,interest_name VARCHAR(100)) ENGINE=InnoDB;
 INSERT INTO students VALUES(101,1,'Alice','Admin',NULL),(102,2,'Bob','Member',NULL),(103,3,'Casey','Applicant',NULL)");
foreach(['012_create_interest_groups.sql','016_create_interest_group_posts.sql','018_add_interest_group_admin_roles.sql','019_create_interest_group_meetups.sql','029_notifications.sql','030_create_interest_group_post_interactions.sql','042_meetup_management.sql','043_interest_group_version.sql','045_interest_group_visibility.sql','046_interest_group_membership_requests.sql','047_comment_interactions.sql','055_interest_group_meetup_announcements.sql','056_meetup_attendance.sql']as$f)$p->exec(file_get_contents(__DIR__.'/../../database/migrations/'.$f));
$public=createInterestGroup($p,101,'Robotics Club','Robotics','Public');joinInterestGroup($p,102,$public['group_id']);
$private=createInterestGroup($p,101,'Photography Club','Photography','Private');requestInterestGroupMembership($p,103,$private['group_id']);
createInterestGroupMeetupSlot($p,101,$public['group_id'],'2099-01-15T15:00:00Z','2099-01-15T16:00:00Z');
createInterestGroupMeetupSlot($p,101,$private['group_id'],'2099-01-15T15:00:00Z','2099-01-15T16:00:00Z');
echo "Disposable publication HTTP fixture ready.\n";
