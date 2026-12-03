<?php
require_once __DIR__.'/../degree-programs/degree_programs.php';

function curriculumAccessStatus(array $session): ?int {
    if (!isset($session['user_id'])) return 401;
    return in_array($session['role'] ?? '', ['student','advisor','admin'], true) ? null : 403;
}

function curriculumPrograms(PDO $pdo): array {
    return array_values(array_filter(listDegreePrograms($pdo), fn($p)=>$p['status']==='published'));
}

/** Read-only graph of a published program, its elective choices and full prerequisite closure. */
function curriculumGraph(PDO $pdo, int $programId): array {
    $program = getDegreeProgram($pdo, $programId);
    if ($program['status'] !== 'published') throw new DegreeProgramNotFoundException('Published degree program not found.');
    $loaded = loadCourseRequisiteRules($pdo);
    if (!$loaded['available']) throw new RuntimeException('Prerequisite data is unavailable.');
    $catalog = [];
    $byId = [];
    foreach ($pdo->query('SELECT * FROM courses ORDER BY course_code')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $course = formatProgramCourse($row);
        $catalog[$course['courseCode']] = $course;
        $byId[$course['id']] = $course['courseCode'];
    }
    $membership = [];
    foreach ($program['courses'] as $course) $membership[$course['courseCode']] = 'required';
    foreach ($program['requirements'] as $requirement) {
        foreach (array_diff($requirement['courseIds'], $requirement['excludedCourseIds']) as $id) {
            if (isset($byId[$id]) && !isset($membership[$byId[$id]])) $membership[$byId[$id]] = 'option';
        }
    }
    $queue = array_keys($membership);
    $nodes = [];
    $edges = [];
    // Iterative traversal visits every course once, including cycles and shared prerequisites.
    for ($i = 0; $i < count($queue); $i++) {
        $code = $queue[$i];
        if (isset($nodes[$code])) continue;
        $rule = $loaded['rules'][$code] ?? null;
        $nodes[$code] = [
            'code'=>$code, 'course'=>$catalog[$code] ?? null,
            'membership'=>$membership[$code] ?? 'prerequisite',
            'rule'=>$rule, 'ruleKnown'=>$rule !== null,
        ];
        foreach (($rule['allOf'] ?? []) as $groupIndex=>$group) {
            foreach ($group['anyOf'] as $prerequisite) {
                $edges[] = ['from'=>$prerequisite,'to'=>$code,'group'=>$groupIndex,
                    'alternative'=>count($group['anyOf']) > 1,
                    'timing'=>$group['timing'] ?? 'before','minimumGrade'=>$group['minimumGrade'] ?? ''];
                if (!isset($nodes[$prerequisite])) $queue[] = $prerequisite;
            }
        }
    }
    return ['program'=>array_intersect_key($program,array_flip(['id','name','degreeType','year'])),
        'nodes'=>array_values($nodes),'edges'=>$edges];
}
