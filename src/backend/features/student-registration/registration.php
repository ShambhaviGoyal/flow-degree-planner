<?php
require_once __DIR__.'/../validation/policy.php';

function validateStudentRegistration(array $input, string $accountEmail, ?array $saved = null): array
{
    $data = [];
    $limits = ['firstName'=>100, 'lastName'=>100, 'preferredName'=>100,
        'universityId'=>50, 'email'=>254, 'classYear'=>20, 'graduationSeason'=>10,
        'graduationYear'=>4, 'summary'=>10000, 'careerGoals'=>10000, 'comments'=>10000];
    foreach ($limits as $key => $limit) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || mb_strlen($value) > $limit) {
            throw new InvalidArgumentException("Invalid value for $key.");
        }
        $data[$key] = trim($value);
    }
    foreach (['firstName','lastName','universityId','email'] as $key) {
        if ($data[$key] === '') throw new InvalidArgumentException('Name, UBID, and email are required.');
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)
        || !preg_match('/@buffalo\.edu$/i', $data['email'])) {
        throw new InvalidArgumentException('Enter a valid @buffalo.edu email address.');
    }
    if (strcasecmp($data['email'], $accountEmail) !== 0) {
        throw new InvalidArgumentException('Use the email address associated with your login account.');
    }
    $data['email'] = $accountEmail;
    if (!in_array($data['classYear'], ['Freshman','Sophomore','Junior','Senior','Graduate'], true)
        || !in_array($data['graduationSeason'], ['Spring','Summer','Fall','Winter'], true)
        || !preg_match('/^[0-9]{4}$/', $data['graduationYear'])) {
        throw new InvalidArgumentException('Select a class year and enter a valid graduation term and four-digit year.');
    }
    flowTerm($data['graduationSeason'], $data['graduationYear'], 'planned', $saved);
    $programs = $input['programs'] ?? null;
    if (!is_array($programs) || !array_is_list($programs) || count($programs) < 1 || count($programs) > 20) {
        throw new InvalidArgumentException('Enter between 1 and 20 programs.');
    }
    $data['programs'] = [];
    $legacyPrograms=$saved['programs'] ?? [];
    foreach ($programs as $program) {
        if (!is_array($program) || !in_array($program['type'] ?? null, ['Major','Minor','Certificate'], true)) {
            throw new InvalidArgumentException('Select a valid program type.');
        }
        $clean = ['type'=>$program['type']];
        if (isset($program['id']) && (is_int($program['id']) || is_string($program['id']))) $clean['id']=$program['id'];
        foreach (['name'=>150,'department'=>150,'catalogYear'=>20] as $key=>$limit) {
            $value = $program[$key] ?? '';
            if (!is_string($value) || mb_strlen($value) > $limit) throw new InvalidArgumentException('Program information is too long or invalid.');
            $clean[$key] = trim($value);
        }
        if ($clean['name'] === '') throw new InvalidArgumentException('Each program needs a name.');
        $legacyCatalog=null;
        foreach ($legacyPrograms as $i=>$old) {
            $sameId=isset($program['id'],$old['id']) && (string)$program['id']===(string)$old['id'];
            $sameDetails=$old['type']===$clean['type'] && $old['name']===$clean['name'] && $old['department']===$clean['department'];
            if (($sameId || (!isset($program['id']) && $sameDetails)) && $old['catalogYear']===$clean['catalogYear']) {
                $legacyCatalog=$old['catalogYear']; unset($legacyPrograms[$i]); break;
            }
        }
        flowCatalogYear($clean['catalogYear'],$legacyCatalog);
        $data['programs'][] = $clean;
    }
    foreach (['interests','careerInterests'] as $key) {
        $values = $input[$key] ?? [];
        if (!is_array($values) || !array_is_list($values) || count($values) > 50) throw new InvalidArgumentException('Enter no more than 50 interests per category.');
        $data[$key] = [];
        $seen = [];
        foreach ($values as $value) {
            if (!is_string($value) || trim($value) === '' || mb_strlen($value) > 100) throw new InvalidArgumentException('Interests must contain between 1 and 100 characters.');
            $value = trim($value);
            $normalized = strtolower($value);
            if (!isset($seen[$normalized])) $data[$key][] = $value;
            $seen[$normalized] = true;
        }
    }
    return $data;
}

/** Persist all profile sections atomically; identity comes from the login account. */
function saveStudentRegistration(PDO $pdo, int $userId, array $data, bool $allowExistingProfile = true): int
{
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        // Serialize saves for this account and support students whose profile is not created yet.
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $query = $pdo->prepare('SELECT id, email, password_hash, role FROM users WHERE id = ?' . $lock);
        $query->execute([$userId]);
        $user = $query->fetch(PDO::FETCH_ASSOC);
        if (!$user || $user['role'] !== 'student') throw new InvalidArgumentException('Please log in with a student account.');
        $query = $pdo->prepare('SELECT student_id, user_id, expected_graduation_term FROM students WHERE user_id = ? OR email = ?' . $lock);
        $query->execute([$userId, $user['email']]);
        $matches = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($matches && !$allowExistingProfile) {
            throw new InvalidArgumentException('A student profile already uses this email. Please log in or recover your password.');
        }
        if (count($matches) > 1 || (count($matches) === 1 && $matches[0]['user_id'] !== null && (int)$matches[0]['user_id'] !== $userId)) {
            throw new InvalidArgumentException('This profile is linked to another account.');
        }
        $savedTerm = $matches ? explode(' ',trim($matches[0]['expected_graduation_term'] ?? '')) : [];
        $saved=null;
        if ($matches) {
            $q=$pdo->prepare("SELECT program_id AS id,program_type AS type,program_name AS name,COALESCE(department,'') AS department,COALESCE(catalog_year,'') AS catalogYear FROM student_programs WHERE student_id=?");
            $q->execute([$matches[0]['student_id']]);
            $saved=['term'=>$savedTerm[0] ?? '', 'year'=>$savedTerm[1] ?? '', 'programs'=>$q->fetchAll(PDO::FETCH_ASSOC)];
        }
        $data = validateStudentRegistration($data, $user['email'], $saved);
        $values = [$userId, $data['firstName'], $data['lastName'], $data['preferredName'] ?: null,
            $data['universityId'], $user['email'], $data['classYear'],
            $data['graduationSeason'].' '.$data['graduationYear'], $data['summary'], $data['careerGoals'], $data['comments']];
        if ($matches) {
            $studentId = (int)$matches[0]['student_id'];
            $query = $pdo->prepare('UPDATE students SET user_id=?, first_name=?, last_name=?, preferred_name=?, university_id=?, email=?, class_year=?, expected_graduation_term=?, profile_summary=?, career_goals=?, additional_comments=? WHERE student_id=?');
            $query->execute([...$values, $studentId]);
        } else {
            $query = $pdo->prepare('INSERT INTO students (user_id, first_name, last_name, preferred_name, university_id, email, class_year, expected_graduation_term, profile_summary, career_goals, additional_comments, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $query->execute([...$values, $user['password_hash']]);
            $studentId = (int)$pdo->lastInsertId();
        }
        foreach (['student_programs','student_interests','student_career_tags'] as $table) {
            $pdo->prepare("DELETE FROM $table WHERE student_id = ?")->execute([$studentId]);
        }
        $query = $pdo->prepare('INSERT INTO student_programs (student_id, program_type, program_name, department, catalog_year) VALUES (?, ?, ?, ?, ?)');
        foreach ($data['programs'] as $program) $query->execute([$studentId,$program['type'],$program['name'],$program['department'] ?: null,$program['catalogYear'] ?: null]);
        foreach (['interests'=>['student_interests','interest_name'], 'careerInterests'=>['student_career_tags','tag_name']] as $key=>[$table,$column]) {
            $query = $pdo->prepare("INSERT INTO $table (student_id, $column) VALUES (?, ?)");
            foreach ($data[$key] as $value) $query->execute([$studentId,$value]);
        }
        if ($ownsTransaction) $pdo->commit();
        return $studentId;
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
