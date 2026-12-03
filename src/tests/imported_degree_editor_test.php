<?php
require __DIR__.'/../backend/features/degree-programs/imported_editor.php';
require __DIR__.'/fixtures/imported_degree_catalog.php';
$failed=0;
function editCheck($ok,$name){global $failed;echo ($ok?'[PASS] ':'[FAIL] ').$name."\n";$failed+=!$ok;}
function editReject($fn,$type,$name){try{$fn();editCheck(false,$name);}catch(Throwable $error){editCheck($error instanceof $type,$name);}}
function editorFixture(): PDO {
    $pdo=importedCatalogFixture();
    $pdo->exec('PRAGMA foreign_keys=ON; ALTER TABLE degree_programs ADD COLUMN created_by INTEGER;
        CREATE TABLE courses(course_id INTEGER PRIMARY KEY AUTOINCREMENT,course_code TEXT UNIQUE,title TEXT,credits INTEGER,professor TEXT NOT NULL,meeting_time TEXT NOT NULL,location TEXT NOT NULL,description TEXT,created_by INTEGER);
        CREATE TABLE degree_program_courses(program_id INTEGER REFERENCES degree_programs(program_id),course_id INTEGER REFERENCES courses(course_id),PRIMARY KEY(program_id,course_id));
        CREATE TABLE degree_program_builder(program_id INTEGER PRIMARY KEY REFERENCES degree_programs(program_id),definition_json TEXT);
        CREATE TABLE degree_program_course_layout(program_id INTEGER,course_id INTEGER,year_number INTEGER,semester TEXT);
        CREATE TABLE course_requisite_rules(course_code TEXT,definition_json TEXT);');
    $pdo->exec("INSERT INTO courses VALUES(1,'ECO 181','Existing teammate title',4,'Professor','MWF','Hall','Advisor-edited description',1)");
    foreach(['MGF 401','MGF 402'] as $code){$q=$pdo->prepare("INSERT INTO accounting_catalog_import_2026_2027 SELECT * FROM accounting_catalog_import_2026_2027 WHERE course_code='ECO 182'");$q->execute();$pdo->prepare("UPDATE accounting_catalog_import_2026_2027 SET course_code=?,title=?,credits='3',program_category='Finance Elective Option',requirement_rule='Choose ONE of seven listed finance electives (3 credits)',sample_plan_year_term='4 Spring (one finance elective)' WHERE rowid=(SELECT MAX(rowid) FROM accounting_catalog_import_2026_2027)")->execute([$code,$code.' title']);}
    $pdo->exec("INSERT INTO accounting_catalog_import_2026_2027 SELECT * FROM accounting_catalog_import_2026_2027 WHERE course_code='ECO 182';UPDATE accounting_catalog_import_2026_2027 SET course_code='MGB 359',title='Leadership',credits='1',requirement_rule='Optional honors requirement',program_category='Optional Program Honors',sample_plan_year_term='Not specified' WHERE rowid=(SELECT MAX(rowid) FROM accounting_catalog_import_2026_2027)");
    return $pdo;
}
$pdo=editorFixture();$key=listImportedDegreePrograms($pdo)[0]['key'];
$before=$pdo->query('SELECT * FROM courses')->fetchAll(PDO::FETCH_ASSOC);
$pending=pendingImportedCourses($pdo);
editCheck(count($pending)===5 && !in_array('ECO 181',array_column($pending,'courseCode')),'imported courses appear on Courses without duplicating shared courses');
editCheck($before===$pdo->query('SELECT * FROM courses')->fetchAll(PDO::FETCH_ASSOC),'browsing courses performs no catalog writes');
$sourceBefore=$pdo->query('SELECT * FROM accounting_catalog_import_2026_2027')->fetchAll(PDO::FETCH_ASSOC);
$id=openImportedProgram($pdo,$key,2);$p=getDegreeProgram($pdo,$id);
editCheck($id!==10 && $p['name']==='Accounting' && $p['year']==='2026','creates standard degree program using existing tables and catalog start year');
editCheck($p['importSourceName']==='Accounting BS · 2026-2027','full import identity remains visible in editor');
editCheck(count($pdo->query('SELECT * FROM courses')->fetchAll())===6,'all concrete CSV courses become editable catalog courses');
editCheck(importedExistingCourse($pdo,'ECO 181')['title']==='Existing teammate title','materializing never overwrites teammate course edits');
editCheck($pdo->query('SELECT program_name FROM degree_programs WHERE program_id=10')->fetchColumn()==='Accounting','existing managed program remains unchanged');
$codes=array_column($p['courses'],'courseCode');editCheck(count($codes)===3 && !in_array('MGF 401',$codes) && !in_array('MGB 359',$codes),'elective options and honors courses are not individual required courses');
$rows=array_column($p['courses'],null,'courseCode');$placements=array_column($p['placements'],null,'itemId');
editCheck($placements['course-'.$rows['ECO 181']['id']]['semester']==='Fall' && $placements['course-'.$rows['ECO 182']['id']]['semester']==='Spring','single-term sample plans populate the same flowsheet semesters');
editCheck(!isset($placements['course-'.$rows['ENG 105']['id']]),'OR-semester course remains unplaced instead of making an arbitrary choice');
editCheck(count($p['requirements'])===1 && count($p['requirements'][0]['courseIds'])===2 && $p['requirements'][0]['creditMinimum']==3,'finance options form one three-credit choice requirement');
editCheck($sourceBefore===$pdo->query('SELECT * FROM accounting_catalog_import_2026_2027')->fetchAll(PDO::FETCH_ASSOC),'source table is unchanged by opening editor');
$input=['name'=>'Renamed imported program','degreeType'=>$p['degreeType'],'year'=>$p['year'],'courseIds'=>array_column($p['courses'],'id'),'requirements'=>$p['requirements'],'placements'=>$p['placements']];
$saved=saveDegreeProgram($pdo,$input,2,$id);
editCheck($saved['importSourceKey']===$key && openImportedProgram($pdo,$key,2)===$id,'normal editor saves and renames retain import identity and reuse same program');
editCheck(count($pdo->query('SELECT * FROM degree_programs')->fetchAll())===2,'reopening never duplicates a renamed imported program');
$edited=validateCourse(['courseCode'=>'ECO 182','title'=>'Edited in Courses','credits'=>'4','professor'=>'Advisor','meetingTime'=>'MWF','location'=>'Hall']);updateCourse($pdo,$rows['ECO 182']['id'],$edited);
editCheck(array_column(getDegreeProgram($pdo,$id)['courses'],null,'courseCode')['ECO 182']['title']==='Edited in Courses','course edits are reflected when the flowsheet is reloaded');
$other=editorFixture();$pending=pendingImportedCourses($other);$row=array_values(array_filter($pending,fn($r)=>$r['courseCode']==='ECO 182'))[0];
$course=saveImportedCourse($other,$row['importKey'],$row['sourceRowId'],['courseCode'=>'ECO 182','title'=>'Reviewed title','credits'=>'4'],2);
editCheck($course['title']==='Reviewed title' && importedExistingCourse($other,'ECO 182')['title']==='Reviewed title','Courses editor saves imported course to shared catalog');
editReject(fn()=>saveImportedCourse($other,$row['importKey'],$row['sourceRowId'],['courseCode'=>'ECO 182','title'=>'Overwrite attempt','credits'=>'4'],2),ImportedEditorConflict::class,'stale imported course form cannot overwrite an existing shared course');
editReject(fn()=>saveImportedCourse($other,$row['importKey'],str_repeat('0',64),['courseCode'=>'ECO 182','title'=>'Bad','credits'=>'4'],2),ImportedDegreeProgramNotFound::class,'unknown source row rejected');
$rollback=editorFixture();$original=$rollback->query('SELECT * FROM courses')->fetchAll(PDO::FETCH_ASSOC);
$rollback->exec("CREATE TRIGGER fail_builder BEFORE INSERT ON degree_program_builder BEGIN SELECT RAISE(ABORT,'forced failure'); END");
editReject(fn()=>openImportedProgram($rollback,$key,2),PDOException::class,'failed builder insert reports failure');
editCheck($original===$rollback->query('SELECT * FROM courses')->fetchAll(PDO::FETCH_ASSOC) && count($rollback->query('SELECT * FROM degree_programs')->fetchAll())===1,'failed import rolls back courses, program, links and placements');
exit($failed?1:0);
