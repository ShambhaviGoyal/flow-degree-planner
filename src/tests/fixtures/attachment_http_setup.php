<?php
// CLI-only bootstrap for an EMPTY disposable flow262_test_* MySQL database.
if (PHP_SAPI !== 'cli' || getenv('FLOW_TEST_ALLOW_DISPOSABLE') !== '1') throw new RuntimeException('Explicit disposable test setup required.');
require_once __DIR__.'/../../backend/features/interest-groups/interest_groups.php';
$pdo=connectCourseDatabase();$database=$pdo->query('SELECT DATABASE()')->fetchColumn();
if (!preg_match('/^flow262_test_[A-Za-z0-9_]+$/D',$database) || $pdo->query('SHOW TABLES')->fetchColumn() !== false) throw new RuntimeException('Empty flow262_test_* database required.');
$pdo->exec('CREATE TABLE students (student_id INT PRIMARY KEY, user_id INT UNIQUE, first_name VARCHAR(100), last_name VARCHAR(100), preferred_name VARCHAR(100)) ENGINE=InnoDB;
CREATE TABLE student_interests (student_id INT, interest_name VARCHAR(100)) ENGINE=InnoDB;');
foreach (['012_create_interest_groups.sql','016_create_interest_group_posts.sql','018_add_interest_group_admin_roles.sql','030_create_interest_group_post_interactions.sql','047_comment_interactions.sql','043_interest_group_version.sql','045_interest_group_visibility.sql','046_interest_group_membership_requests.sql'] as $migration) $pdo->exec(file_get_contents(__DIR__.'/../../database/migrations/'.$migration));
$pdo->exec("INSERT INTO students VALUES (101,1,'Alice','Admin',NULL),(102,2,'Bob','Member',NULL),(103,3,'Casey','Outside',NULL)");
$group=createInterestGroup($pdo,101,'Legacy Robotics','Robotics','Public');joinInterestGroup($pdo,102,$group['group_id']);
$post=createInterestGroupPost($pdo,101,$group['group_id'],'Existing post before migration');
$before=$pdo->query('SELECT * FROM interest_group_memberships ORDER BY student_id')->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec(file_get_contents(__DIR__.'/../../database/migrations/051_interest_group_post_attachments.sql'));
if ($pdo->query('SELECT * FROM interest_group_memberships ORDER BY student_id')->fetchAll(PDO::FETCH_ASSOC)!==$before || count(listInterestGroupPosts($pdo,$group['group_id'],101))!==1) throw new RuntimeException('Migration damaged existing data');
if (getenv('FLOW_TEST_SKIP_CONTENT_MIGRATION') !== '1') $pdo->exec(file_get_contents(__DIR__.'/../../database/migrations/054_interest_group_attachment_contents.sql'));
$private=createInterestGroup($pdo,101,'Private Robotics','Robotics','Private');requestInterestGroupMembership($pdo,103,$private['group_id']);
echo json_encode(['public_group'=>$group['group_id'],'private_group'=>$private['group_id'],'legacy_post'=>$post['post_id'],'migration_preserved_rows'=>true]).PHP_EOL;
