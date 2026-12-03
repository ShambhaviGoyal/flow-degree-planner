<?php
require_once __DIR__.'/../validation/policy.php';
const STUDENT_PHOTO_LIMIT=2097152;
class StudentProfileConflict extends RuntimeException {}
function profileStudentId(PDO $pdo,int $userId,string $email): ?int {
    $q=$pdo->prepare('SELECT student_id FROM students WHERE user_id=? OR (user_id IS NULL AND email=?) ORDER BY CASE WHEN user_id=? THEN 0 ELSE 1 END');
    $q->execute([$userId,$email,$userId]);$rows=$q->fetchAll(PDO::FETCH_COLUMN);
    return count($rows)===1?(int)$rows[0]:null;
}
function profileExtension(PDO $pdo,int $id): array {
    try {$q=$pdo->prepare('SELECT student_id,backup_email,started_at,graduation_date,career_details,education_json,photo_mime,photo_data,revision FROM student_profile_extensions WHERE student_id=?');$q->execute([$id]);return ['available'=>true]+($q->fetch(PDO::FETCH_ASSOC)?:[]);}
    catch(PDOException $e){if (($e->errorInfo[1]??null)===1146 || str_contains($e->getMessage(),'no such table')) return ['available'=>false];throw $e;}
}
function profilePrograms(PDO $pdo,int $id): array {
    $q=$pdo->prepare('SELECT * FROM student_programs WHERE student_id=? ORDER BY program_id');$q->execute([$id]);
    return array_map(fn($r)=>['id'=>(int)$r['program_id'],'type'=>$r['program_type'],'name'=>$r['program_name'],'department'=>$r['department']??'','catalogYear'=>(string)($r['catalog_year']??''),'status'=>$r['status']??'Active'],$q->fetchAll(PDO::FETCH_ASSOC));
}
function profileList(PDO $pdo,string $table,string $column,int $id): array {
    // Table/column pairs are constants supplied by this module, never request data.
    if (!in_array($table.'.'.$column,['student_interests.interest_name','student_career_tags.tag_name'],true)) throw new LogicException('Invalid profile list.');
    $q=$pdo->prepare("SELECT $column FROM $table WHERE student_id=? ORDER BY $column");$q->execute([$id]);return $q->fetchAll(PDO::FETCH_COLUMN);
}
function readStudentProfile(PDO $pdo,int $id): array {
    $q=$pdo->prepare('SELECT * FROM students WHERE student_id=?');$q->execute([$id]);$s=$q->fetch(PDO::FETCH_ASSOC);if(!$s)throw new InvalidArgumentException('Student profile not found.');
    $x=profileExtension($pdo,$id);$programs=profilePrograms($pdo,$id);$interests=profileList($pdo,'student_interests','interest_name',$id);$tags=profileList($pdo,'student_career_tags','tag_name',$id);
    $name=trim(($s['preferred_name']?:$s['first_name']).' '.$s['last_name']);$major='Undeclared';foreach($programs as $p)if($p['type']==='Major' && $p['status']==='Active'){$major=$p['name'];break;}
    $term=explode(' ',trim($s['expected_graduation_term']??''));
    return ['studentName'=>$name,'initials'=>mb_strtoupper(mb_substr($s['first_name'],0,1).mb_substr($s['last_name'],0,1)),'major'=>$major,'classYear'=>$s['class_year']??'','summary'=>$s['profile_summary']??'','careerGoal'=>$s['career_goals']??'','backupEmail'=>$x['backup_email']??'','careerDetails'=>$x['career_details']??$s['career_details']??'','comments'=>$s['additional_comments']??'','stats'=>[count($programs).' programs',count($interests).' interests',count($tags).' tags'],'interests'=>$interests,'careerTags'=>$tags,
    'firstName'=>$s['first_name'],'lastName'=>$s['last_name'],'preferredName'=>$s['preferred_name']??'','email'=>$s['email'],'ubit'=>explode('@',$s['email'],2)[0],'universityId'=>$s['university_id']??'','graduationSeason'=>$term[0]??'','graduationYear'=>$term[1]??'','graduationDate'=>$x['graduation_date']??'','startedAt'=>$x['started_at']??'','programs'=>$programs,'previousEducation'=>json_decode($x['education_json']??'[]',true)?:[],'revision'=>(int)($x['revision']??0),'extensionsAvailable'=>$x['available'],'photoUrl'=>!empty($x['photo_data'])?'../backend/controllers/student-profile/photo.php?v='.(int)$x['revision']:null];
}
function profileText($value,int $max,string $label,bool $required=false): string {
    return flowText($value,$max,$label,$required);
}
function profileDate($value,string $label): string {
    $value=profileText($value,10,$label);if($value==='')return '';
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);if(!$d || $d->format('Y-m-d')!==$value || (int)$d->format('Y')>2199)throw new InvalidArgumentException("Enter a valid $label.");return $value;
}
function validateProfileUpdate(array $input, ?array $saved = null): array {
    $d=[];foreach(['firstName'=>100,'lastName'=>100,'preferredName'=>100,'summary'=>10000,'careerGoal'=>10000,'careerDetails'=>10000,'comments'=>10000] as $k=>$max)$d[$k]=profileText($input[$k]??'',$max,$k,in_array($k,['firstName','lastName'],true));
    $d['backupEmail']=profileText($input['backupEmail']??'',254,'Backup email');
    if($d['backupEmail']!==''&&!filter_var($d['backupEmail'],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Enter a valid backup email address.');
    $d['identity']=[];foreach(['email','ubit','universityId'] as $key)if(array_key_exists($key,$input))$d['identity'][$key]=profileText($input[$key],254,$key);
    $d['classYear']=$input['classYear']??'';if(!in_array($d['classYear'],['Freshman','Sophomore','Junior','Senior','Graduate'],true))throw new InvalidArgumentException('Select a class year.');
    $d['graduationSeason']=$input['graduationSeason']??'';$d['graduationYear']=$input['graduationYear']??'';
    if(!in_array($d['graduationSeason'],['Spring','Summer','Fall','Winter'],true) || !is_string($d['graduationYear']) || !preg_match('/^[0-9]{4}$/D',$d['graduationYear']))throw new InvalidArgumentException('Select a graduation term and valid year.');
    foreach(['startedAt','graduationDate'] as $k)$d[$k]=profileDate($input[$k]??'',$k);
    foreach (['startedAt','graduationDate'] as $key) if ($d[$key] !== '') flowDate($d[$key], $key, $saved[$key] ?? null);
    flowTerm($d['graduationSeason'], $d['graduationYear'], 'planned', $saved ? ['term'=>$saved['graduationSeason'],'year'=>$saved['graduationYear']] : null);
    if($d['startedAt']!=='' && $d['graduationDate']!=='' && $d['startedAt']>$d['graduationDate'])throw new InvalidArgumentException('Graduation date cannot be before the date you started at UB.');
    if($d['graduationDate']!=='' && substr($d['graduationDate'],0,4)!==$d['graduationYear'])throw new InvalidArgumentException('Graduation date must match your graduation year.');
    $d['revision']=$input['revision']??null;if(!is_int($d['revision']) || $d['revision']<0)throw new InvalidArgumentException('Reload your profile before saving.');
    foreach(['interests','careerTags'] as $k){$values=$input[$k]??null;if(!is_array($values)||!array_is_list($values)||count($values)>50)throw new InvalidArgumentException('Use no more than 50 interests or career tags.');$d[$k]=[];$seen=[];foreach($values as $v){$v=profileText($v,100,$k,true);$key=mb_strtolower($v);if(!isset($seen[$key]))$d[$k][]=$v;$seen[$key]=true;}}
    $rows=$input['previousEducation']??[];if(!is_array($rows)||!array_is_list($rows)||count($rows)>20)throw new InvalidArgumentException('Use no more than 20 previous education entries.');$d['previousEducation']=[];
    foreach($rows as $r){if(!is_array($r)||!in_array($r['type']??'', ['High school','AP','Dual enrollment','Transfer'],true))throw new InvalidArgumentException('Choose a previous education type.');$row=['type'=>$r['type']];foreach(['institution'=>150,'course'=>150,'result'=>100,'notes'=>2000] as $k=>$max)$row[$k]=profileText($r[$k]??'',$max,$k,$k==='institution');$credits=$r['credits']??'';if(!is_string($credits)||($credits!==''&&(!is_numeric($credits)||(float)$credits<0||(float)$credits>200)))throw new InvalidArgumentException('Previous education credits must be between 0 and 200.');$row['credits']=$credits;$d['previousEducation'][]=$row;}
    $rows=$input['programs']??null;if(!is_array($rows)||!array_is_list($rows)||count($rows)>20)throw new InvalidArgumentException('Use no more than 20 academic programs.');$d['programs']=[];$ids=[];
    foreach($rows as $r){if(!is_array($r)||!in_array($r['type']??'', ['Major','Minor','Certificate'],true)||!in_array($r['status']??'', ['Active','Inactive'],true))throw new InvalidArgumentException('Select a valid program type and status.');$id=$r['id']??null;if($id!==null&&(!is_int($id)||$id<1||isset($ids[$id])))throw new InvalidArgumentException('Invalid program record.');if($id!==null)$ids[$id]=true;$row=['id'=>$id,'type'=>$r['type'],'status'=>$r['status']];foreach(['name'=>150,'department'=>150,'catalogYear'=>20] as $k=>$max)$row[$k]=profileText($r[$k]??'',$max,$k,$k==='name');
        if(isset($r['degreeProgramId']))throw new InvalidArgumentException('Only your advisor can change academic programs.');
        flowCatalogYear($row['catalogYear'],($saved && $id!==null) ? (array_column($saved['programs'],null,'id')[$id]['catalogYear'] ?? null) : null);$d['programs'][]=$row;
    }
    return $d;
}
function validateProfilePhoto(string $bytes): array {
    if($bytes===''||strlen($bytes)>STUDENT_PHOTO_LIMIT)throw new InvalidArgumentException('Choose a JPG, PNG or WebP image up to 2 MB.');
    $info=@getimagesizefromstring($bytes);$mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if(!$info||!in_array($mime,['image/jpeg','image/png','image/webp'],true)||($info['mime']??'')!==$mime||$info[0]<1||$info[1]<1||$info[0]>4096||$info[1]>4096)throw new InvalidArgumentException('Use a valid JPG, PNG or WebP image, no larger than 4096 × 4096 pixels.');
    return ['mime'=>$mime,'bytes'=>$bytes];
}
function saveStudentProfile(PDO $pdo,int $id,array $data,?array $photo=null,bool $removePhoto=false): array {
    $pdo->beginTransaction();
    try {
        $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $q=$pdo->prepare('SELECT student_id,email,university_id FROM students WHERE student_id=?'.$lock);$q->execute([$id]);if(!($identity=$q->fetch(PDO::FETCH_ASSOC)))throw new InvalidArgumentException('Student profile not found.');
        $expected=['email'=>$identity['email'],'ubit'=>explode('@',$identity['email'],2)[0],'universityId'=>$identity['university_id']??''];
        foreach($data['identity']??[] as $key=>$value)if($value!==$expected[$key])throw new InvalidArgumentException('Your UBIT, UBID and university email cannot be changed here.');
        $x=profileExtension($pdo,$id);if(!$x['available'])throw new RuntimeException('Deploy migration 026 before editing extended profiles.');
        if((int)($x['revision']??0)!==$data['revision'])throw new StudentProfileConflict('Your profile changed in another tab. Reload before saving again.');
        $baseline=readStudentProfile($pdo,$id);
        foreach (['startedAt','graduationDate'] as $key) if ($data[$key] !== '') flowDate($data[$key], $key, $baseline[$key]);
        flowTerm($data['graduationSeason'], $data['graduationYear'], 'planned', ['term'=>$baseline['graduationSeason'],'year'=>$baseline['graduationYear']]);
        $owned=array_column(profilePrograms($pdo,$id),null,'id');
        if(count($owned)!==count($data['programs']))throw new InvalidArgumentException('Only your advisor can change academic programs.');
        foreach($data['programs'] as $r){$old=$owned[$r['id']]??null;if(!$old)throw new InvalidArgumentException('Only your advisor can change academic programs.');foreach(['type','name','department','catalogYear','status'] as $key)if(trim($old[$key])!==$r[$key])throw new InvalidArgumentException('Only your advisor can change academic programs.');}
        $q=$pdo->prepare('UPDATE students SET first_name=?,last_name=?,preferred_name=?,class_year=?,expected_graduation_term=?,profile_summary=?,career_goals=?,additional_comments=? WHERE student_id=?');$q->execute([$data['firstName'],$data['lastName'],$data['preferredName']?:null,$data['classYear'],$data['graduationSeason'].' '.$data['graduationYear'],$data['summary'],$data['careerGoal'],$data['comments'],$id]);
        foreach([['interests','student_interests','interest_name'],['careerTags','student_career_tags','tag_name']] as [$key,$table,$col]){$pdo->prepare("DELETE FROM $table WHERE student_id=?")->execute([$id]);$q=$pdo->prepare("INSERT INTO $table(student_id,$col) VALUES(?,?)");foreach($data[$key] as $v)$q->execute([$id,$v]);}
        $mime=$removePhoto?null:($photo['mime']??$x['photo_mime']??null);$bytes=$removePhoto?null:($photo['bytes']??$x['photo_data']??null);
        $values=[$data['backupEmail'],$data['startedAt']?:null,$data['graduationDate']?:null,$data['careerDetails'],json_encode($data['previousEducation'],JSON_THROW_ON_ERROR),$mime,$bytes,$data['revision']+1];
        if(isset($x['student_id']))$pdo->prepare('UPDATE student_profile_extensions SET backup_email=?,started_at=?,graduation_date=?,career_details=?,education_json=?,photo_mime=?,photo_data=?,revision=? WHERE student_id=?')->execute([...$values,$id]);else $pdo->prepare('INSERT INTO student_profile_extensions(backup_email,started_at,graduation_date,career_details,education_json,photo_mime,photo_data,revision,student_id) VALUES(?,?,?,?,?,?,?,?,?)')->execute([...$values,$id]);
        $result=readStudentProfile($pdo,$id);$pdo->commit();return $result;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
