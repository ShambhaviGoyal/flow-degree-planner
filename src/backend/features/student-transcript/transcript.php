<?php

require_once __DIR__ . '/../degree-plan/degree_plan.php';
require_once __DIR__ . '/../school-runtime/scope.php';

function loadStudentTranscript(PDO $pdo, int $userId): ?array
{
    $query = $pdo->prepare('SELECT student_id, first_name, last_name, university_id FROM students WHERE user_id = ?');
    $query->execute([$userId]);
    $student = $query->fetch(PDO::FETCH_ASSOC);
    if (!$student) return null;

    $terms = [];
    foreach (listDegreePlan($pdo, (int)$student['student_id']) as $entry) {
        $finalized = $entry['gradeLocked'] && $entry['status'] === 'completed';
        if (!$finalized && $entry['status'] !== 'in-progress') continue;

        $term = $entry['term'];
        $year = $entry['year'];
        $key = "$year-$term";
        $terms[$key] ??= ['term' => $term, 'year' => $year, 'courses' => []];
        $terms[$key]['courses'][] = [
            'id' => $entry['id'],
            'courseCode' => $entry['courseCode'],
            'title' => $entry['title'],
            'credits' => $entry['credits'],
            'status' => $finalized ? 'completed' : 'in-progress',
            'grade' => $finalized ? $entry['grade'] : null,
        ];
    }

    $school = defined('FLOW_RUNTIME_SCHOOL')
        ? FLOW_SCHOOL_DIRECTORY[FLOW_RUNTIME_SCHOOL]['name']
        : 'University at Buffalo';
    return [
        'studentName' => trim($student['first_name'] . ' ' . $student['last_name']),
        'studentUniversityId' => $student['university_id'],
        'schoolName' => $school,
        'terms' => array_values($terms),
    ];
}
