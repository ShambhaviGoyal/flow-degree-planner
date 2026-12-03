<?php
declare(strict_types=1);
// CLI only; existing UB/partner table groups, never a new database or table.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../backend/features/courses/course_catalog.php';
$options=getopt('',['apply']);$apply=array_key_exists('apply',$options);
try {
 $pdo=connectCourseDatabase();$changes=[];$skipped=[];
 foreach(['','flow_bfs_','flow_sbu_','flow_bing_'] as $prefix){
  $table=$prefix.'advisor_profiles';
  $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);
  if(!(int)$q->fetchColumn()){if($prefix==='')throw new RuntimeException('The existing UB profile table is missing: '.$table);$skipped[]=$table;continue;}
  $q=$pdo->query('SHOW COLUMNS FROM `'.$table.'`');$existing=array_column($q->fetchAll(PDO::FETCH_ASSOC),'Field');
  foreach(['about_me'=>'TEXT NULL','interests_json'=>'JSON NULL','inspiration_message'=>'TEXT NULL','inspiration_published_at'=>'DATETIME NULL','profile_revision'=>'INT UNSIGNED NOT NULL DEFAULT 0'] as $column=>$definition)if(!in_array($column,$existing,true)){
   $changes[]=$table.'.'.$column;
   if($apply)$pdo->exec('ALTER TABLE `'.$table.'` ADD COLUMN `'.$column.'` '.$definition);
  }
 }
 echo json_encode(['success'=>true,'applied'=>$apply,'columns'=>$changes,'skippedMissingTables'=>$skipped,'note'=>'Only existing profile tables are extended. Existing rows and assignments are preserved.'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $error){fwrite(STDERR,'Profile migration failed: '.$error->getMessage().PHP_EOL);exit(1);}
