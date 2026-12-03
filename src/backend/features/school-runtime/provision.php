<?php
declare(strict_types=1);
require_once __DIR__ . '/scope.php';

/** Materialize an approved central identity, never overwrite a student's existing profile or plan. */
function provisionSchoolRuntimeAccount(PDO $pdo, array $account, string $school): array
{
    if (!schoolRuntimeAccountAllowed($account, $school)) throw new DomainException('This account cannot access this school.');
    $profile = json_decode($account['profile_json'] ?? '{}', true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($profile)) throw new InvalidArgumentException('Invalid profile.');
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT user_id FROM school_account_links WHERE registration_id = ?');
        $q->execute([$account['registration_id']]);
        $userId = $q->fetchColumn();
        if ($userId !== false) {
            $q = $pdo->prepare('SELECT id, email, role FROM users WHERE id = ?');
            $q->execute([$userId]);
            $user = $q->fetch(PDO::FETCH_ASSOC);
            if (!$user || $user['email'] !== $account['school_email'] || $user['role'] !== $account['role']) {
                throw new DomainException('The saved school identity does not match.');
            }
            // Passwords are verified centrally; refresh only the hash for existing canonical services.
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$account['password_hash'], $userId]);
            if ($account['role'] === 'student') $pdo->prepare('UPDATE students SET password_hash=? WHERE user_id=?')->execute([$account['password_hash'],$userId]);
        } else {
            $q = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $q->execute([$account['school_email']]);
            if ($q->fetchColumn() !== false) throw new DomainException('An unlinked school account already uses this email.');
            $pdo->prepare('INSERT INTO users (email, password_hash, role) VALUES (?, ?, ?)')
                ->execute([$account['school_email'], $account['password_hash'], $account['role']]);
            $userId = (int)$pdo->lastInsertId();
            if ($account['role'] === 'student') {
                $pdo->prepare('INSERT INTO students (user_id,first_name,last_name,preferred_name,university_id,email,password_hash,class_year,expected_graduation_term,profile_summary,career_goals,additional_comments) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$userId,$profile['firstName'] ?? '',$profile['lastName'] ?? '',$profile['preferredName'] ?? null,$profile['universityId'] ?? null,$account['school_email'],$account['password_hash'],$profile['classYear'] ?? 'Freshman',trim(($profile['graduationSeason'] ?? '').' '.($profile['graduationYear'] ?? '')),$profile['summary'] ?? '',$profile['careerGoals'] ?? '',$profile['comments'] ?? '']);
                $studentId = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO student_profile_extensions (student_id,backup_email) VALUES (?,?)')->execute([$studentId,$account['backup_email'] ?? null]);
                foreach (['interests'=>['student_interests','interest_name'],'careerInterests'=>['student_career_tags','tag_name']] as $field=>[$table,$column]) {
                    foreach ($profile[$field] ?? [] as $value) {
                        $pdo->prepare("INSERT INTO $table (student_id,$column) VALUES (?,?)")->execute([$studentId,$value]);
                    }
                }

            } else {
                $pdo->prepare('INSERT INTO advisor_profiles (user_id,first_name,last_name,department,office_number,availability) VALUES (?,?,?,?,?,?)')
                    ->execute([$userId,$profile['firstName'] ?? '',$profile['lastName'] ?? '',$profile['department'] ?? '',$profile['officeNumber'] ?? '',$profile['availability'] ?? '']);
            }
            $pdo->prepare('INSERT INTO school_account_links (registration_id,user_id) VALUES (?,?)')->execute([$account['registration_id'],$userId]);
        }
        if ($account['role'] === 'student') schoolRuntimeAssignInitialProgram($pdo,(int)$userId);
        $pdo->commit();
        return ['user_id'=>(int)$userId,'role'=>$account['role'],'email'=>$account['school_email'],'school'=>$school];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

/** Attach a configured initial degree only while the student's program list is empty. */
function schoolRuntimeAssignInitialProgram(PDO $pdo,int $userId): void
{
    $q=$pdo->prepare('SELECT student_id FROM students WHERE user_id=?');$q->execute([$userId]);$studentId=$q->fetchColumn();
    if($studentId===false)throw new RuntimeException('Student profile is missing.');
    $q=$pdo->prepare('SELECT COUNT(*) FROM student_programs WHERE student_id=?');$q->execute([$studentId]);
    if((int)$q->fetchColumn()!==0)return;
    $default=$pdo->query("SELECT setting_value FROM school_runtime_settings WHERE setting_key='default_program_id'")->fetchColumn();
    if($default===false)return;
    $q=$pdo->prepare("SELECT program_name,catalog_year FROM degree_programs WHERE program_id=? AND status='published'");$q->execute([$default]);$degree=$q->fetch(PDO::FETCH_ASSOC);
    if(!$degree)throw new RuntimeException('The school default program is not published.');
    $pdo->prepare("INSERT INTO student_programs (student_id,program_type,program_name,catalog_year,status) VALUES (?,'Major',?,?,'Active')")
        ->execute([$studentId,$degree['program_name'],(string)$degree['catalog_year']]);
}
