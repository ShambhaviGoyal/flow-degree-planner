<?php
function meetingFixture(?string $path=null): PDO {
    $pdo=new PDO($path?'sqlite:'.$path:'sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,email TEXT,role TEXT);
CREATE TABLE students(student_id INTEGER PRIMARY KEY,user_id INTEGER,first_name TEXT,last_name TEXT,preferred_name TEXT);
CREATE TABLE advisor_availability(advisor_id INTEGER,available_date TEXT,block_index INTEGER);
CREATE TABLE appointment_requests(request_id INTEGER PRIMARY KEY,advisor_id INTEGER,student_user_id INTEGER,meeting_date TEXT,start_block INTEGER,end_block INTEGER,meeting_mode TEXT,building TEXT,room TEXT,notes TEXT,status TEXT);
CREATE TABLE meeting_private_notes(meeting_source TEXT,meeting_id INTEGER,owner_user_id INTEGER,body TEXT,revision INTEGER,updated_at TEXT,PRIMARY KEY(meeting_source,meeting_id,owner_user_id));
CREATE TABLE meeting_summaries(meeting_source TEXT,meeting_id INTEGER,draft_body TEXT,draft_actions TEXT,published_body TEXT,published_actions TEXT,published_at TEXT,revision INTEGER,updated_at TEXT,PRIMARY KEY(meeting_source,meeting_id));
INSERT INTO users VALUES (1,'teststudent@buffalo.edu','student'),(2,'testadvisor@buffalo.edu','advisor'),(3,'otherstudent@buffalo.edu','student'),(4,'otheradvisor@buffalo.edu','advisor'),(5,'admin@buffalo.edu','admin');
INSERT INTO students VALUES (10,1,'Alex','Student',NULL),(11,3,'Other','Student',NULL);");
    $tomorrow=(new DateTimeImmutable('tomorrow',new DateTimeZone('America/New_York')))->format('Y-m-d');
    $yesterday=(new DateTimeImmutable('yesterday',new DateTimeZone('America/New_York')))->format('Y-m-d');
    $q=$pdo->prepare('INSERT INTO appointment_requests VALUES(?,?,?,?,?,?,?,?,?,?,?)');
    $q->execute([101,2,1,$tomorrow,4,5,'online',null,null,'Review graduation requirements','accepted']);
    $q->execute([102,2,1,$tomorrow,6,7,'in-person','Alfiero Center','204','Discuss next semester courses','accepted']);
    $q->execute([103,2,1,$yesterday,4,5,'online',null,null,'Reflect on your degree plan','accepted']);
    $q->execute([104,4,3,$tomorrow,4,5,'online',null,null,'Unrelated meeting','accepted']);
    $q->execute([105,2,1,$tomorrow,8,9,'online',null,null,'Pending request','pending']);
    $q->execute([106,2,1,$tomorrow,10,11,'online',null,null,'Denied request','denied']);
    return $pdo;
}
