<?php
/** In-memory local sample; never connects to or changes live student data. */
function flowsheetCreditFixture(): PDO {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits REAL,professor TEXT,meeting_time TEXT,location TEXT,description TEXT,prerequisites TEXT);
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY,program_name TEXT,degree_type TEXT,catalog_year INTEGER);
CREATE TABLE degree_program_courses(program_id INTEGER,course_id INTEGER);
CREATE TABLE degree_program_course_layout(program_id INTEGER,course_id INTEGER,year_number INTEGER,semester TEXT);
CREATE TABLE degree_program_builder(program_id INTEGER PRIMARY KEY,definition_json TEXT);
CREATE TABLE student_programs(program_id INTEGER,student_id INTEGER,program_name TEXT,catalog_year TEXT,program_type TEXT,status TEXT);
CREATE TABLE student_flowsheet_preferences(student_id INTEGER,admission_term TEXT,admission_year INTEGER);
CREATE TABLE student_flowsheet_snapshots(student_id INTEGER,program_id INTEGER,snapshot_json TEXT,plan_initialized_at TEXT,PRIMARY KEY(student_id,program_id));
CREATE TABLE student_requirement_choices(student_id INTEGER,program_id INTEGER,requirement_key TEXT,course_id INTEGER);
CREATE TABLE student_degree_plan(student_id INTEGER,course_id INTEGER,term TEXT,year INTEGER,status TEXT,grade TEXT,comments TEXT);
CREATE TABLE student_course_schedule(student_id INTEGER,course_id INTEGER,term_label TEXT,academic_year INTEGER);
CREATE TABLE advisor_final_grades(student_id INTEGER,course_id INTEGER,credits REAL);
INSERT INTO degree_programs VALUES(1,"Credit Progress Sample","Bachelor of Science",2026);
INSERT INTO student_programs VALUES(1,1,"Credit Progress Sample","2026","Major","Active");');
    require_once __DIR__.'/relational_snapshot_schema.php';
    installRelationalSnapshotSchema($pdo);
    $placements=[];
    for($i=1;$i<=32;$i++) {
        $pdo->prepare('INSERT INTO courses VALUES(?,?,?,?,?,?,?,?,?)')->execute([$i,'CSE '.(100+$i),'Sample course '.$i,3,'','','','Local sample course','']);
        if($i<=30) {
            $year=min(4,(int)floor(($i-1)/8)+1); $term=$i%2?'Fall':'Spring';
            $pdo->prepare('INSERT INTO degree_program_courses VALUES(1,?)')->execute([$i]);
            $pdo->prepare('INSERT INTO degree_program_course_layout VALUES(1,?,?,?)')->execute([$i,$year,$term]);
            $placements[]=['itemId'=>'course-'.$i,'yearNumber'=>$year,'semester'=>$term];
        }
        if($i<=21) {
            $pdo->prepare('INSERT INTO student_degree_plan VALUES(1,?,?,?,?,?,?)')->execute([$i,'Fall',2026,'completed','A','']);
            $pdo->prepare('INSERT INTO advisor_final_grades VALUES(1,?,3)')->execute([$i]);
        }
    }
    $requirements=[];
    foreach([31,32] as $i) $requirements[]=['id'=>'requirement-'.$i,'name'=>'Elective credits '.($i-30),'description'=>'Complete at least 15 credits','courseIds'=>[$i],'excludedCourseIds'=>[],'creditMinimum'=>15,'creditMaximum'=>15];
    $pdo->prepare('INSERT INTO degree_program_builder VALUES(1,?)')->execute([json_encode(['requirements'=>$requirements,'placements'=>$placements])]);
    return $pdo;
}
