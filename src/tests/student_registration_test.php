<?php
require __DIR__.'/../backend/features/student-registration/account.php';
$failures = 0;
function checkRegistration(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ').$message."\n";
    if (!$condition) $failures++;
}
$input = ['firstName'=>'Alex','lastName'=>'Student','universityId'=>'12345678','email'=>'alex@buffalo.edu',
'classYear'=>'Junior','graduationSeason'=>'Spring','graduationYear'=>'2028',
'programs'=>[['type'=>'Major','name'=>'Business Administration'],['type'=>'Minor','name'=>'Entrepreneurship']],
'interests'=>['Market research','market research'],'careerInterests'=>['Consulting'],'summary'=>'Hello','comments'=>'Advisor meeting'];
foreach (['email'=>'other@buffalo.edu','classYear'=>'Unknown','graduationYear'=>'abc','programs'=>[],'firstName'=>['bad'],'comments'=>str_repeat('x',10001)] as $key=>$value) {
    try { validateStudentRegistration(array_replace($input,[$key=>$value]),'alex@buffalo.edu'); checkRegistration(false,"rejects invalid $key"); }
    catch (InvalidArgumentException $e) { checkRegistration(true,"rejects invalid $key"); }
}
checkRegistration(count(validateStudentRegistration($input,'alex@buffalo.edu')['interests']) === 1,'deduplicates interests');
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, password_hash TEXT, role TEXT);
CREATE TABLE students (student_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER UNIQUE, first_name TEXT, last_name TEXT, preferred_name TEXT, university_id TEXT UNIQUE, email TEXT UNIQUE, class_year TEXT, expected_graduation_term TEXT, profile_summary TEXT, career_goals TEXT, additional_comments TEXT, password_hash TEXT);
CREATE TABLE student_programs (program_id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER, program_type TEXT, program_name TEXT, department TEXT, catalog_year TEXT);
CREATE TABLE student_interests (student_id INTEGER, interest_name TEXT);
CREATE TABLE student_career_tags (student_id INTEGER, tag_name TEXT);
CREATE TABLE student_notes (student_id INTEGER, note_text TEXT);
INSERT INTO users VALUES (1,"alex@buffalo.edu","hash1","student"),(2,"other@buffalo.edu","hash2","student");');
$id = saveStudentRegistration($pdo,1,$input);
checkRegistration((int)$pdo->query('SELECT user_id FROM students')->fetchColumn()===1,'creates a profile linked to the account');
checkRegistration($pdo->query('SELECT expected_graduation_term FROM students')->fetchColumn()==='Spring 2028','stores graduation plans');
checkRegistration((int)$pdo->query('SELECT COUNT(*) FROM student_programs')->fetchColumn()===2,'saves major and minor');
$pdo->exec("INSERT INTO student_notes VALUES ($id, 'Keep this note')");
$input['firstName']='Updated'; $input['interests']=['Startups'];
saveStudentRegistration($pdo,1,$input);
checkRegistration((int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn()===1,'repeat save updates without duplicate profiles');
checkRegistration($pdo->query('SELECT interest_name FROM student_interests')->fetchColumn()==='Startups','replaces the student interests');
checkRegistration((int)$pdo->query('SELECT COUNT(*) FROM student_notes')->fetchColumn()===1,'preserves advisor notes');
$other = array_replace($input,['email'=>'other@buffalo.edu','universityId'=>'87654321']);
$otherId = saveStudentRegistration($pdo,2,$other);
$pdo->exec("CREATE TRIGGER fail_tag BEFORE INSERT ON student_career_tags BEGIN SELECT RAISE(ABORT,'forced failure'); END;");
try { saveStudentRegistration($pdo,1,array_replace($input,['firstName'=>'Rollback','interests'=>['Changed']])); checkRegistration(false,'database failure is reported'); }
catch (PDOException $e) { checkRegistration(true,'database failure is reported'); }
checkRegistration($pdo->query("SELECT first_name FROM students WHERE student_id=$id")->fetchColumn()==='Updated','rolls back personal information');
checkRegistration($pdo->query("SELECT interest_name FROM student_interests WHERE student_id=$id")->fetchColumn()==='Startups','rolls back child records');
checkRegistration($pdo->query("SELECT email FROM students WHERE student_id=$otherId")->fetchColumn()==='other@buffalo.edu','leaves other students untouched');
$pdo->exec('DROP TRIGGER fail_tag; CREATE UNIQUE INDEX users_email ON users(email)');
try { saveStudentRegistration($pdo,1,$input,false); checkRegistration(false,'public signup cannot adopt an existing profile'); }
catch (InvalidArgumentException $e) { checkRegistration(true,'public signup cannot adopt an existing profile'); }
$signup = array_replace($input, ['email'=>'new@buffalo.edu', 'universityId'=>'99999999', 'password'=>'SecurePass123!']);
foreach ([['email','person@example.com'], ['email',['bad']], ['password','short'], ['password',str_repeat('x',73)], ['password',"abc\0defghi"], ['password',['bad']]] as [$key,$value]) {
    try { createStudentAccount($pdo,array_replace($signup,[$key=>$value])); checkRegistration(false,"signup rejects invalid $key"); }
    catch (InvalidArgumentException $e) { checkRegistration(true,"signup rejects invalid $key"); }
}
checkRegistration(validateStudentAccount(array_replace($signup,['email'=>' NEW@BUFFALO.EDU ']))['email']==='new@buffalo.edu','normalizes account email');
checkRegistration(strlen(validateStudentAccount(array_replace($signup,['password'=>str_repeat('x',72)]))['password'])===72,'accepts the password maximum without truncation');
try { createStudentAccount($pdo,array_replace($signup,['email'=>'existing@buffalo.edu','universityId'=>'77777777','programs'=>[]])); checkRegistration(false,'rejects invalid profile before creating a user'); }
catch (InvalidArgumentException $e) { checkRegistration(true,'rejects invalid profile before creating a user'); }
$created = createStudentAccount($pdo,$signup);
$account = $pdo->query('SELECT * FROM users WHERE id=' . $created['userId'])->fetch(PDO::FETCH_ASSOC);
checkRegistration($account['role']==='student' && password_verify($signup['password'],$account['password_hash']),'new account supports login with a hashed password and student role');
checkRegistration((int)$pdo->query('SELECT user_id FROM students WHERE student_id=' . $created['studentId'])->fetchColumn()===$created['userId'],'new account and profile are linked');
try { createStudentAccount($pdo,$signup); checkRegistration(false,'rejects duplicate email'); }
catch (InvalidArgumentException $e) { checkRegistration(true,'rejects duplicate email'); }
$count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
try { createStudentAccount($pdo,array_replace($signup,['email'=>'duplicate-id@buffalo.edu'])); checkRegistration(false,'rejects duplicate UBID'); }
catch (PDOException $e) { checkRegistration(true,'rejects duplicate UBID'); }
checkRegistration((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===$count,'profile failure rolls back newly inserted account');
$pdo->exec("CREATE TRIGGER fail_signup_tag BEFORE INSERT ON student_career_tags BEGIN SELECT RAISE(ABORT,'forced failure'); END;");
try { createStudentAccount($pdo,array_replace($signup,['email'=>'rollback@buffalo.edu','universityId'=>'88888888'])); checkRegistration(false,'reports child record failure'); }
catch (PDOException $e) { checkRegistration(true,'reports child record failure'); }
checkRegistration((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===$count && (int)$pdo->query("SELECT COUNT(*) FROM students WHERE email='rollback@buffalo.edu'")->fetchColumn()===0,'child record failure rolls back both account and profile');
exit($failures ? 1 : 0);
