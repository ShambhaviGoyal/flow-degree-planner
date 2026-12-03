<?php
function profileExperienceFixture(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,email TEXT,role TEXT);
    INSERT INTO users VALUES(1,'one@buffalo.edu','student'),(2,'two@buffalo.edu','student'),(10,'advisor@buffalo.edu','advisor'),(11,'other@buffalo.edu','advisor');
    CREATE TABLE students(student_id INTEGER PRIMARY KEY,user_id INTEGER,email TEXT,first_name TEXT,last_name TEXT,preferred_name TEXT);
    INSERT INTO students VALUES(101,1,'one@buffalo.edu','Alex','Student',NULL),(102,2,'two@buffalo.edu','Other','Student',NULL);
    CREATE TABLE student_profile_extensions(student_id INTEGER PRIMARY KEY REFERENCES students(student_id),revision INTEGER NOT NULL DEFAULT 0,resume_filename TEXT,resume_data BLOB,resume_uploaded_at TEXT,internships_json TEXT);
    CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits REAL);
    INSERT INTO courses VALUES(1,'MAT 161','Calculus I',4),(2,'ECO 181','Macroeconomics',4),(3,'HIS 100','History',3);
    CREATE TABLE student_degree_plan(student_id INTEGER,course_id INTEGER,term TEXT,year INTEGER,status TEXT,grade TEXT);
    INSERT INTO student_degree_plan VALUES(101,1,'Fall',2026,'in-progress',NULL),(101,2,'Spring',2027,'planned',NULL),(102,3,'Fall',2026,'in-progress',NULL);
    CREATE TABLE interest_groups(group_id INTEGER PRIMARY KEY,group_name TEXT,interest_name TEXT,visibility TEXT);
    INSERT INTO interest_groups VALUES(1,'Joined private group','Research','Private'),(2,'Other student group','Travel','Public');
    CREATE TABLE interest_group_memberships(group_id INTEGER,student_id INTEGER,role TEXT);
    INSERT INTO interest_group_memberships VALUES(1,101,'Member'),(1,102,'Admin'),(2,102,'Member');
    CREATE TABLE advisor_profiles(user_id INTEGER PRIMARY KEY,first_name TEXT,last_name TEXT,department TEXT,office_number TEXT,about_me TEXT,interests_json TEXT,inspiration_message TEXT,inspiration_published_at TEXT,profile_revision INTEGER NOT NULL DEFAULT 0);
    INSERT INTO advisor_profiles VALUES(10,'Emily','Advisor','Advising','204','About Emily','[\"Research\"]','Own encouragement','2026-11-01 10:00:00',0),(11,'Other','Advisor','Other','300','Other profile','[]','Other encouragement','2026-11-01 10:00:00',0);
    CREATE TABLE student_advisor_relationships(student_id INTEGER PRIMARY KEY,advisor_user_id INTEGER);
    INSERT INTO student_advisor_relationships VALUES(101,10),(102,11);");
}
function profileTestPdf(): string
{
    return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 0 /Kids [] >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
}
