<?php
/** Disposable fixture schema, no live accounts or university database. */
function advisingMessagesMysqlFixture(PDO $pdo, string $prefix = ''): void
{
    if (!in_array($prefix, ['', 'flow_bfs_', 'flow_sbu_', 'flow_bing_'], true)) throw new RuntimeException('Unknown test prefix.');
    $pdo->exec("CREATE TABLE {$prefix}users(id INT PRIMARY KEY,email VARCHAR(255),role VARCHAR(20)) ENGINE=InnoDB;
        INSERT INTO {$prefix}users VALUES(1,'a@example.test','student'),(2,'b@example.test','student'),(3,'c@example.test','student'),(10,'advisor@example.test','advisor'),(11,'other@example.test','advisor'),(20,'admin@example.test','admin');
        CREATE TABLE {$prefix}students(student_id INT PRIMARY KEY,user_id INT,first_name VARCHAR(100),last_name VARCHAR(100),preferred_name VARCHAR(100)) ENGINE=InnoDB;
        INSERT INTO {$prefix}students VALUES(101,1,'Alex','Student',NULL),(102,2,'Bea','Student','Bee'),(103,3,'Casey','Student',NULL);
        CREATE TABLE {$prefix}advisor_profiles(user_id INT PRIMARY KEY,first_name VARCHAR(100),last_name VARCHAR(100)) ENGINE=InnoDB;
        INSERT INTO {$prefix}advisor_profiles VALUES(10,'Emily','Advisor'),(11,'Other','Advisor');
        CREATE TABLE {$prefix}student_advisor_relationships(student_id INT PRIMARY KEY,advisor_user_id INT) ENGINE=InnoDB;
        INSERT INTO {$prefix}student_advisor_relationships VALUES(101,10),(102,10);");
}
