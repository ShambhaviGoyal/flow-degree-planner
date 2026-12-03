<?php
function advisingMessagesFixture(PDO $pdo): void
{
    $pdo->exec("PRAGMA foreign_keys=ON;
        CREATE TABLE users(id INTEGER PRIMARY KEY,email TEXT,role TEXT);
        INSERT INTO users VALUES(1,'a@example.test','student'),(2,'b@example.test','student'),(3,'c@example.test','student'),(10,'advisor@example.test','advisor'),(11,'other@example.test','advisor'),(20,'admin@example.test','admin');
        CREATE TABLE students(student_id INTEGER PRIMARY KEY,user_id INTEGER,first_name TEXT,last_name TEXT,preferred_name TEXT);
        INSERT INTO students VALUES(101,1,'Alex','Student',NULL),(102,2,'Bea','Student','Bee'),(103,3,'Casey','Student',NULL);
        CREATE TABLE advisor_profiles(user_id INTEGER PRIMARY KEY,first_name TEXT,last_name TEXT);
        INSERT INTO advisor_profiles VALUES(10,'Emily','Advisor'),(11,'Other','Advisor');
        CREATE TABLE student_advisor_relationships(student_id INTEGER PRIMARY KEY,advisor_user_id INTEGER);
        INSERT INTO student_advisor_relationships VALUES(101,10),(102,10);
        CREATE TABLE advising_messages(message_id INTEGER PRIMARY KEY AUTOINCREMENT,student_id INTEGER,advisor_user_id INTEGER,sender_user_id INTEGER,body TEXT,created_at TEXT,edited_at TEXT);
        CREATE TABLE advising_message_versions(message_id INTEGER REFERENCES advising_messages(message_id),version_number INTEGER,body TEXT,created_at TEXT,PRIMARY KEY(message_id,version_number));
        CREATE TABLE advising_message_requests(sender_user_id INTEGER,request_key TEXT,operation TEXT,student_id INTEGER,advisor_user_id INTEGER,message_id INTEGER REFERENCES advising_messages(message_id),body TEXT,PRIMARY KEY(sender_user_id,request_key));");
}
