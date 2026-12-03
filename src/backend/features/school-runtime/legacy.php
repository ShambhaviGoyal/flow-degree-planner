<?php
declare(strict_types=1);
require_once __DIR__.'/provision.php';

/** Read old partner records only through fixed, school-filtered queries. Never delete them. */
function schoolLegacyInventory(PDO $central, string $school): array
{
    schoolRuntimeTablePrefix($school);
    $tables=['partner_accounts','partner_courses','partner_degree_programs','partner_degree_course_layout',
        'partner_student_plans','partner_audit_progress','partner_course_entries','partner_course_details',
        'partner_advising_slots','partner_curriculum_review'];
    $records=[];
    foreach($tables as $table){
        $q=$central->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);
        if(!$q->fetchColumn()){$records[$table]=[];continue;}
        $q=$central->prepare('SELECT * FROM `'.$table.'` WHERE school_key=?');$q->execute([$school]);
        $records[$table]=$q->fetchAll(PDO::FETCH_ASSOC);
    }
    return $records;
}

/** Preserve explicit personal plans/favorites and catalog edits. Repeat runs never replace new edits. */
function reconcileSchoolLegacy(PDO $target,string $school,array $records): array
{
    schoolRuntimeVerifyDatabase($target,$school);
    $done=$target->query("SELECT setting_value FROM school_runtime_settings WHERE setting_key='legacy_reconciled_v1'")->fetchColumn();
    if($done!==false)return ['status'=>'already-reconciled','legacyWorkspacePreserved'=>true];
    foreach($records as $rows)foreach($rows as $row)if(($row['school_key']??null)!==$school)throw new DomainException('Foreign school record in migration.');
    $users=[];
    foreach($records['partner_accounts']??[] as $a){
        if(schoolRuntimeAccountAllowed($a,$school))$users[$a['registration_id']]=provisionSchoolRuntimeAccount($target,$a,$school);
    }
    $target->beginTransaction();
    try {
        $courseIds=array_column($target->query('SELECT course_id,course_code FROM courses')->fetchAll(PDO::FETCH_ASSOC),'course_id','course_code');
        $oldCourses=[];foreach($records['partner_courses']??[] as $c)$oldCourses[$c['catalog_year'].':'.$c['course_code']]=$c;
        $catalogEdits=0;$plans=0;$favorites=0;$preservedEdits=[];
        $baseline=[];
        foreach($target->query('SELECT bundle_json FROM school_curriculum_sources')->fetchAll(PDO::FETCH_COLUMN) as $json){
            foreach(json_decode($json,true,64,JSON_THROW_ON_ERROR)['courses']??[] as $c)$baseline[$c['courseCode']]=$c;
        }
        foreach($records['partner_course_details']??[] as $row){
            $c=$oldCourses[$row['catalog_year'].':'.$row['course_code']]??null;if(!$c)throw new RuntimeException('Legacy course details lack their catalog row.');
            $details=json_decode($row['details'],true,32,JSON_THROW_ON_ERROR);
            $code=$c['course_code'];$id=$courseIds[$code]??null;
            if(!$id){
                $target->prepare('INSERT INTO courses(course_code,title,credits,description,professor,meeting_time,location) VALUES(?,?,?,?,?,?,?)')->execute([$code,$c['title'],$c['credits'],$details['description']??null,$details['professor']??null,$details['meetingTime']??null,$details['location']??null]);
                $id=(int)$target->lastInsertId();$courseIds[$code]=$id;
            }else{
                $q=$target->prepare('SELECT title,credits,description,professor,meeting_time,location FROM courses WHERE course_id=?');$q->execute([$id]);$saved=$q->fetch(PDO::FETCH_ASSOC);$seed=$baseline[$code]??null;
                if(!$seed || $saved['title']!==$seed['title'] || (float)$saved['credits']!==(float)$seed['credits'] || ($saved['description']??'')!==($seed['description']??'') || !empty($saved['professor']) || !empty($saved['meeting_time']) || !empty($saved['location'])){
                    $preservedEdits[]=$code;continue;
                }
                // Only pristine seed rows may receive an old-workspace edit.
                $target->prepare('UPDATE courses SET title=?,credits=?,description=?,professor=?,meeting_time=?,location=? WHERE course_id=?')->execute([$c['title'],$c['credits'],$details['description']??null,$details['professor']??null,$details['meetingTime']??null,$details['location']??null,$id]);
            }
            $catalogEdits++;
        }
        foreach($records['partner_course_entries']??[] as $row){
            $identity=$users[$row['account_id']]??null;if(!$identity||$identity['role']!=='student')continue;
            $id=$courseIds[$row['course_code']]??null;
            if(!$id){
                $c=$oldCourses[$row['catalog_year'].':'.$row['course_code']]??null;
                if(!$c)throw new RuntimeException('Saved plan references a missing legacy catalog course.');
                $target->prepare('INSERT INTO courses(course_code,title,credits) VALUES(?,?,?)')->execute([$c['course_code'],$c['title'],$c['credits']]);$id=(int)$target->lastInsertId();$courseIds[$row['course_code']]=$id;
            }
            $q=$target->prepare('SELECT student_id FROM students WHERE user_id=?');$q->execute([$identity['user_id']]);$student=(int)$q->fetchColumn();
            if(!empty($row['favorite'])){$target->prepare('INSERT IGNORE INTO student_course_favorites(student_id,course_id) VALUES(?,?)')->execute([$student,$id]);$favorites++;}
            if($row['plan']!==null){
                $p=json_decode($row['plan'],true,32,JSON_THROW_ON_ERROR);
                if(!in_array($p['term']??null,['Fall','Spring','Summer','Winter'],true)||!is_int($p['year']??null)||$p['year']<1900||$p['year']>2200||!in_array($p['status']??null,['planned','in-progress','completed'],true))throw new RuntimeException('Legacy plan needs correction before migration.');
                $target->prepare('INSERT IGNORE INTO student_degree_plan(student_id,course_id,term,year,status,grade,comments) VALUES(?,?,?,?,?,?,?)')->execute([$student,$id,$p['term'],$p['year'],$p['status'],$p['grade']??null,$p['comments']??'']);$plans++;
            }
        }
        $target->prepare("INSERT INTO school_runtime_settings(setting_key,setting_value) VALUES('legacy_reconciled_v1',?)")->execute([gmdate('c')]);
        $target->commit();
        return ['status'=>'reconciled','accounts'=>count($users),'catalogEdits'=>$catalogEdits,'personalPlans'=>$plans,'favorites'=>$favorites,'preservedNewCatalogEdits'=>$preservedEdits,'legacyWorkspacePreserved'=>true,
            'relativeSemesterPlans'=>count($records['partner_student_plans']??[]),'oldMeetingHistory'=>count($records['partner_advising_slots']??[])];
    }catch(Throwable $e){if($target->inTransaction())$target->rollBack();throw $e;}
}
