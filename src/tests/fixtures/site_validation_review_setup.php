<?php
// Disposable local MySQL only. Never deploy this fixture.
if (PHP_SAPI!=='cli' || getenv('FLOW_VALIDATION_REVIEW')!=='1') throw new RuntimeException('Local review opt-in required.');
require_once __DIR__.'/../../backend/features/courses/course_catalog.php';
$p=connectCourseDatabase();
if ($p->query('SELECT DATABASE()')->fetchColumn()!=='flow_validation_review_test' || $p->query('SHOW TABLES')->fetchColumn()!==false) throw new RuntimeException('Empty disposable review database required.');
$p->exec(file_get_contents(__DIR__.'/../../database/schema/flow.sql'));
foreach (['026_student_profile_extensions.sql','029_notifications.sql','048_todos.sql','050_advisor_final_grades.sql','052_student_profile_experience.sql'] as $file) $p->exec(file_get_contents(__DIR__.'/../../database/migrations/'.$file));
$q=$p->prepare('INSERT INTO users(id,email,password_hash,role) VALUES(?,?,?,?)');
foreach ([[1,'review-one@buffalo.edu','student'],[2,'review-two@buffalo.edu','student'],[10,'review-advisor@buffalo.edu','advisor']] as [$id,$email,$role]) $q->execute([$id,$email,password_hash('LocalReviewFixture123!',PASSWORD_DEFAULT),$role]);
$p->exec("INSERT INTO students(student_id,user_id,first_name,last_name,university_id,email,class_year,expected_graduation_term,profile_summary) VALUES
(101,1,'Review','One','review101','review-one@buffalo.edu','Senior','Fall 2015','Original review summary'),
(102,2,'Review','Two','review102','review-two@buffalo.edu','Senior','Spring 2028','Other fixture');
INSERT INTO student_profile_extensions(student_id,started_at,graduation_date,education_json,revision) VALUES(101,'2015-01-01','2015-12-20','[]',0),(102,'2020-01-01','2028-05-20','[]',0);
INSERT INTO student_programs(student_id,program_type,program_name,department,catalog_year) VALUES(101,'Major','Legacy review program','Review','2015');
INSERT INTO courses(course_id,course_code,title,credits,professor,meeting_time,location) VALUES(1,'CSE 115','Review course',4,'','','');
INSERT INTO student_degree_plan(student_id,course_id,term,year,status,grade,comments) VALUES(101,1,'Fall',2015,'completed','A','Legacy fixture');
INSERT INTO todos(todo_id,student_user_id,title,notes,due_date,created_at) VALUES(1,1,'Legacy review task','','2015-12-31',UTC_TIMESTAMP());");
echo "Disposable MySQL review fixture ready.\n";
