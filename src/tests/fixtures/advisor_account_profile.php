<?php
function advisorAccountFixture(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,email TEXT,role TEXT);
    INSERT INTO users VALUES(1,'one@buffalo.edu','student'),(2,'two@buffalo.edu','student'),(10,'advisor@buffalo.edu','advisor'),(11,'other@buffalo.edu','advisor');
    CREATE TABLE students(student_id INTEGER PRIMARY KEY,first_name TEXT,last_name TEXT,preferred_name TEXT,email TEXT);
    INSERT INTO students VALUES(101,'Alex','Student',NULL,'one@buffalo.edu'),(102,'Other','Student',NULL,'two@buffalo.edu');
    CREATE TABLE student_profile_extensions(student_id INTEGER PRIMARY KEY,resume_filename TEXT,resume_data BLOB,resume_uploaded_at TEXT,internships_json TEXT);
    CREATE TABLE advisor_profiles(user_id INTEGER PRIMARY KEY,first_name TEXT,last_name TEXT,department TEXT,office_number TEXT,about_me TEXT,interests_json TEXT,inspiration_message TEXT,inspiration_published_at TEXT,profile_revision INTEGER NOT NULL DEFAULT 0);
    INSERT INTO advisor_profiles VALUES(10,'Emily','Advisor','Advising','204','About Emily','[\"Research\"]','Own encouragement','2026-11-01 10:00:00',0),(11,'Other','Advisor','Other','300','Other profile','[]','Other encouragement','2026-11-01 10:00:00',0);
    CREATE TABLE student_advisor_relationships(student_id INTEGER PRIMARY KEY,advisor_user_id INTEGER);
    INSERT INTO student_advisor_relationships VALUES(101,10),(102,11);");
}
