<?php
declare(strict_types=1);
require_once __DIR__.'/scope.php';
require_once __DIR__.'/../degree-programs/degree_programs.php';
require_once __DIR__.'/../courses/course_requirements.php';

/** Import a reviewed source bundle into the SAME tables used by the UB editor. */
function importSchoolCurriculumBundle(PDO $pdo,string $school,array $bundle,?int $advisorId,bool $commit=true): array
{
    schoolRuntimeVerifyDatabase($pdo,$school);
    if(($bundle['school']??null)!==$school)throw new InvalidArgumentException('The curriculum belongs to a different school.');
    $year=$bundle['catalogYear']??null;
    if(!is_int($year)||$year<1900||$year>2199)throw new InvalidArgumentException('Specify the curriculum catalog year.');
    $source=$bundle['sourceUrl']??'';$host=is_string($source)?strtolower((string)parse_url($source,PHP_URL_HOST)):'';
    $domain=FLOW_SCHOOL_DIRECTORY[$school]['domain'];
    if(!is_string($source)||mb_strlen($source,'UTF-8')>1000||!filter_var($source,FILTER_VALIDATE_URL)||parse_url($source,PHP_URL_SCHEME)!=='https'||parse_url($source,PHP_URL_USER)!==null||($host!==$domain&&!str_ends_with($host,'.'.$domain)))throw new InvalidArgumentException('Use an official HTTPS school source.');
    $edition=$bundle['sourceEdition']??'';
    if(!is_string($edition)||$edition===''||mb_strlen($edition)>100)throw new InvalidArgumentException('State the actual source edition; do not relabel an archived catalog.');
    $rows=$bundle['courses']??null;
    if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>200)throw new InvalidArgumentException('Supply 1 to 200 complete course records.');
    foreach (['requirements','placements'] as $field) {
        if (!is_array($bundle[$field]??[]) || !array_is_list($bundle[$field]??[]) || count($bundle[$field]??[])>200) throw new InvalidArgumentException('Use at most 200 '.$field.'.');
    }
    $validated=[];
    foreach($rows as $row){
        if(!is_array($row))throw new InvalidArgumentException('Invalid course record.');
        // Canonical forms edit fixed-credit courses. A sourced variable-credit
        // catalog entry may legitimately start at zero; retain that lower bound
        // and the full range in its description/source bundle, never invent 3.
        $validationRow=$row;
        $zeroRange=($row['credits']??null)==='0' && is_numeric($row['creditMinimum']??null)
            && (float)$row['creditMinimum']===0.0 && is_numeric($row['creditMaximum']??null)
            && (float)$row['creditMaximum']>0 && (float)$row['creditMaximum']<=12;
        if($zeroRange)$validationRow['credits']='1';
        $c=validateCourse($validationRow);
        if($zeroRange)$c['credits']=0;
        if($c['title']===$c['courseCode'])throw new InvalidArgumentException('Supply the actual title for '.$c['courseCode'].'.');
        if(isset($validated[$c['courseCode']]))throw new InvalidArgumentException('Duplicate course code.');
        if(isset($row['required'])&&!is_bool($row['required']))throw new InvalidArgumentException('required must be true or false.');
        $rule=isset($row['rule'])?validateCourseRule($row['rule'],$c['courseCode']):null;
        if($rule!==null && ($bundle['verified']??false)!==true)$rule['status']='unverified';
        $validated[$c['courseCode']]=['course'=>$c,'required'=>$row['required']??false,'rule'=>$rule];
    }
    // CLI release imports have no login identity; store NULL ownership rather than
    // creating a fictitious advisor. Interactive imports still require a real advisor.
    if ($advisorId !== null) {
        $q=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='advisor'");$q->execute([$advisorId]);
        if(!$q->fetchColumn())throw new DomainException('An advisor from this school is required.');
    }
    $metadata=validateDegreeProgram(['name'=>$bundle['programName']??'','degreeType'=>$bundle['degreeType']??'','year'=>(string)$year,'courseIds'=>[]]);
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT program_id FROM degree_programs WHERE LOWER(program_name)=LOWER(?) AND degree_type=? AND catalog_year=?');
        $q->execute([$metadata['name'],$metadata['degreeType'],$year]);
        if($q->fetchColumn())throw new DuplicateDegreeProgramException('This program already exists. Edit its existing draft instead of overwriting it.');
        $ids=[];$required=[];$newRules=[];
        foreach($validated as $code=>$row){
            $q=$pdo->prepare('SELECT * FROM courses WHERE course_code=?');$q->execute([$code]);$existing=$q->fetch(PDO::FETCH_ASSOC);
            if($existing){
                // Existing catalog edits win; importing another degree must not change them.
                $id=(int)$existing['course_id'];
            }else{
                $c=$row['course'];$pdo->prepare('INSERT INTO courses (course_code,title,credits,professor,meeting_time,location,description,created_by) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$code,$c['title'],$c['credits'],$c['professor'],$c['meetingTime'],$c['location'],$c['description'],$advisorId]);
                $id=(int)$pdo->lastInsertId();if($row['rule']!==null)$newRules[$id]=$row['rule'];
            }
            $ids[$code]=$id;if($row['required'])$required[]=$id;
        }
        $requirements=[];$keys=[];
        foreach($bundle['requirements']??[] as $r){
            if(!is_array($r)||!is_string($r['key']??null)||!preg_match('/\A[a-zA-Z0-9-]{1,60}\z/D',$r['key'])||isset($keys[$r['key']]))throw new InvalidArgumentException('Give every requirement a unique key.');
            $key='requirement-'.$r['key'];$keys[$r['key']]=$key;
            $map=static function($codes)use($ids):array{if(!is_array($codes)||!array_is_list($codes))throw new InvalidArgumentException('Use a list of course codes.');return array_map(static function($code)use($ids):int{if(!is_string($code)||!isset($ids[$code]))throw new InvalidArgumentException('A requirement references an unknown course.');return $ids[$code];},$codes);};
            $requirements[]=['id'=>$key,'name'=>$r['name']??'','description'=>$r['description']??'','courseIds'=>$map($r['includedCourseCodes']??[]),'excludedCourseIds'=>$map($r['excludedCourseCodes']??[]),'creditMinimum'=>$r['creditMinimum']??null,'creditMaximum'=>$r['creditMaximum']??null];
        }
        $placements=[];
        foreach($bundle['placements']??[] as $p){
            if(!is_array($p))throw new InvalidArgumentException('Invalid semester placement.');
            $item=isset($p['courseCode'])?(isset($ids[$p['courseCode']])?'course-'.$ids[$p['courseCode']]:null):($keys[$p['requirementKey']??'']??null);
            if(!$item)throw new InvalidArgumentException('Placement references an unknown course or requirement.');
            if(!in_array($p['source']??'', ['official','suggested'],true))throw new InvalidArgumentException('Label semester placements as official or suggested.');
            $placements[]=['itemId'=>$item,'yearNumber'=>$p['yearNumber']??null,'semester'=>$p['semester']??null];
        }
        $definition=validateProgramBuilder(['requirements'=>$requirements,'placements'=>$placements],$required);
        $pdo->prepare('INSERT INTO degree_programs (program_name,degree_type,catalog_year,created_by) VALUES (?,?,?,?)')->execute([$metadata['name'],$metadata['degreeType'],$year,$advisorId]);
        $programId=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO degree_program_courses (program_id,course_id) VALUES (?,?)');foreach($required as $id)$q->execute([$programId,$id]);
        saveProgramBuilder($pdo,$programId,$definition+['importSourceKey'=>'school:'.$school.':'.$year,'importSourceName'=>$edition]);
        $json=json_encode(['courseIds'=>$required]+$definition,JSON_THROW_ON_ERROR);
        $q=$pdo->prepare('INSERT INTO degree_program_admission_versions (program_id,admission_term,definition_json) VALUES (?,?,?)');
        foreach(['Fall','Spring'] as $term)$q->execute([$programId,$term,$json]);
        foreach($newRules as $id=>$rule)saveCourseRule($pdo,$id,$rule);
        $pdo->prepare('INSERT INTO school_curriculum_sources (program_id,source_url,source_edition,review_status,bundle_json) VALUES (?,?,?,?,?)')
            ->execute([$programId,$source,$edition,($bundle['verified']??false)===true?'reviewed':'unverified',json_encode($bundle,JSON_THROW_ON_ERROR)]);
        if($commit)$pdo->commit();else $pdo->rollBack();
        return ['programId'=>$programId,'courses'=>count($ids),'requiredCourses'=>count($required),'requirements'=>count($requirements),'placements'=>count($placements),'status'=>$commit?'draft':'validated','unresolvedCourses'=>count($bundle['unresolvedCourses']??[])];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
