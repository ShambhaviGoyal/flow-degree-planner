<?php
declare(strict_types=1);
require_once __DIR__.'/../../backend/features/school-runtime/database.php';
$file=tempnam(sys_get_temp_dir(),'flow-scope-');
try{
 $raw=new PDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $raw->exec("CREATE TABLE flow_partner_schools(school_key TEXT PRIMARY KEY,table_prefix TEXT,active INT);INSERT INTO flow_partner_schools VALUES('buffalo-state','flow_bfs_',1),('binghamton','flow_bing_',1);
 CREATE TABLE courses(course_id INTEGER PRIMARY KEY,title TEXT);INSERT INTO courses VALUES(1,'UB course must remain unchanged');
 CREATE TABLE flow_bfs_courses(course_id INTEGER PRIMARY KEY,title TEXT);INSERT INTO flow_bfs_courses VALUES(1,'Buffalo State course');
 CREATE TABLE flow_bing_courses(course_id INTEGER PRIMARY KEY,title TEXT);INSERT INTO flow_bing_courses VALUES(1,'Binghamton course');");
 $a=new SchoolScopedPDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION],'buffalo-state');
 $b=new SchoolScopedPDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION],'binghamton');
 $count=0;$ok=function($v,$why)use(&$count){if(!$v)throw new RuntimeException($why);$count++;};
 $ok($a->query('SELECT title FROM courses WHERE course_id=1')->fetchColumn()==='Buffalo State course','Same ID resolves to school table');
 $ok($b->query('SELECT title FROM courses WHERE course_id=1')->fetchColumn()==='Binghamton course','Other school resolves independently');
 $a->prepare('UPDATE courses SET title=? WHERE course_id=?')->execute(['Edited',1]);
 $ok($raw->query('SELECT title FROM courses')->fetchColumn()==='UB course must remain unchanged','UB row untouched');
 $ok($b->query('SELECT title FROM courses')->fetchColumn()==='Binghamton course','Other school untouched');
 $ok(schoolRuntimeSql("SELECT 'courses' AS title FROM courses -- students\n",'buffalo-state')==="SELECT 'courses' AS title FROM flow_bfs_courses -- students\n",'Values and comments never rewritten');
 foreach(['SELECT * FROM accounting_catalog_import_2026_2027','SELECT * FROM flow_bing_courses','SELECT * FROM otherdb.courses'] as $sql){try{$a->query($sql);throw new LogicException('Leak allowed');}catch(DomainException $e){$ok(true,'Foreign table rejected');}}
 $ok((bool)$a->query("SELECT name FROM sqlite_master WHERE type='table' AND name='courses'")->fetch(),'Canonical metadata query works');
 $names=$a->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
 $ok($names===['flow_bfs_courses'],'Discovery returns this school only');
 $ok((bool)$a->query('PRAGMA table_info(courses)')->fetch(),'Schema introspection uses own table');
 $ok(schoolRuntimeSql('SELECT * FROM `courses` WHERE title=:students','buffalo-state')==='SELECT * FROM `flow_bfs_courses` WHERE title=:students','Named values unchanged');
 echo "$count shared-database isolation checks passed\n";
}finally{unlink($file);}
