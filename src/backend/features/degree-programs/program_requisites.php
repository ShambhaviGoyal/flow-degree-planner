<?php
/** No description parsing: only explicitly curated, catalog-sourced rules are evaluated. */
function loadCourseRequisiteRules(PDO $pdo): array {
    try {
        $rows = $pdo->query('SELECT * FROM course_requisite_rules')->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $error) {
        if (programBuilderMissingTable($error)) return ['available'=>false,'rules'=>[]];
        throw $error;
    }
    $rules = [];
    $usesIds = $rows && array_key_exists('course_id',$rows[0]);
    $codes = $usesIds ? $pdo->query('SELECT course_id,course_code FROM courses')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
    foreach ($rows as $row) {
        $code = $usesIds ? ($codes[$row['course_id']] ?? null) : $row['course_code'];
        if ($code === null) continue;
        $rule = json_decode($row['definition_json'],true,32,JSON_THROW_ON_ERROR);
        if (array_key_exists('sourceUrl',$rule)) $rule['sourceUrl'] = requisiteSourceUrl($rule['sourceUrl']);
        foreach ($rule['allOf'] as &$group) {
            $group['anyOf'] = array_map(function($reference) use ($codes) {
                if (!is_array($reference)) return $reference; // Portable legacy catalog seed.
                if (isset($reference['courseId'])) return $codes[$reference['courseId']] ?? ('Missing course ID '.$reference['courseId']);
                return $reference['courseCode']; // Not imported into courses yet.
            },$group['anyOf']);
        }
        unset($group);
        $legacyFloors = [
            'MGA 301'=>['MGA 201'=>'B','MGA 202'=>'B'], 'MGA 311'=>['MGA 201'=>'B','MGA 202'=>'B'],
            'MGA 302'=>['MGA 301'=>'C','MGA 311'=>'C'], 'MGA 312'=>['MGA 301'=>'C','MGA 311'=>'C'],
            'MGA 402'=>['MGA 301'=>'C','MGA 302'=>'C','MGA 311'=>'C','MGA 312'=>'C'],
            'MGA 403'=>['MGA 301'=>'C','MGA 302'=>'C','MGA 311'=>'C','MGA 312'=>'C'],
            'MGA 404'=>['MGA 301'=>'C','MGA 302'=>'C','MGA 311'=>'C','MGA 312'=>'C'],
        ];
        if (($rule['status']??'')!=='advisor_reviewed') {
            foreach ($rule['allOf'] as &$group) {
                if (count($group['anyOf'])===1 && !array_key_exists('minimumGrade',$group)) {
                    $floor=$legacyFloors[$code][$group['anyOf'][0]]??null;
                    if ($floor!==null) $group['minimumGrade']=$floor;
                }
            }
            unset($group);
        }
        $rules[$code] = $rule;
    }
    return ['available'=>true,'rules'=>$rules];
}

function requisiteTerm(array $placement): int {
    return ((int)$placement['yearNumber']-1)*2 + ($placement['semester']==='Spring' ? 1 : 0);
}
/** Minimum forecast for a requirement; never an earned-credit record. */
function requirementPlannedMinimum(array $requirement, array $courses): float {
    if (isset($requirement['creditMinimum'])) return max(0,(float)$requirement['creditMinimum']);
    $choices=[];
    foreach (array_diff($requirement['courseIds'],$requirement['excludedCourseIds']) as $id) {
        $credit=(float)($courses[$id]['credits'] ?? 0);
        if ($credit>0) $choices[]=$credit;
    }
    return $choices ? min($choices) : 0;
}
/** Catalog source links are shown as clickable links, so only https addresses are passed on. */
if (!function_exists('requisiteSourceUrl')) {
    function requisiteSourceUrl($value): string {
        $value = is_string($value) ? trim($value) : '';
        return filter_var($value, FILTER_VALIDATE_URL) && strtolower(parse_url($value, PHP_URL_SCHEME) ?? '') === 'https' ? $value : '';
    }
}
function evaluateProgramRequisites(array $program, array $catalog, array $rules): array {
    $courses = [];
    foreach (array_merge($catalog,$program['courses']) as $course) $courses[(int)$course['id']] = $course;
    $scheduled = []; $credits = [];
    foreach ($program['placements'] as $p) {
        if (!str_starts_with($p['itemId'],'course-')) {
            foreach ($program['requirements'] as $requirement) {
                if ($requirement['id']===$p['itemId']) $credits[]=['term'=>requisiteTerm($p),'credits'=>requirementPlannedMinimum($requirement,$courses)];
            }
            continue;
        }
        $c = $courses[(int)substr($p['itemId'],7)] ?? null;
        if (!$c) continue;
        $term = requisiteTerm($p);
        $scheduled[$c['courseCode']] = $term;
        $credits[] = ['term'=>$term,'credits'=>(float)$c['credits']];
    }
    $check = function(array $course,int $term) use ($rules,$scheduled,$credits): array {
        $rule = $rules[$course['courseCode']] ?? null;
        if ($rule===null) return ['messages'=>['Prerequisites have not been reviewed for this course.'],'reviewNotes'=>'','sourceUrl'=>''];
        $messages = [];
        if (in_array($rule['status'] ?? '', ['unverified','placeholder'],true)) $messages[] = $rule['reviewNotes'];
        $timings = ['before'=>'in an earlier semester','same'=>'in the same semester','before_or_same'=>'in the same or an earlier semester'];
        foreach ($rule['allOf'] as $group) {
            $satisfied = false;
            foreach ($group['anyOf'] as $code) {
                if (!array_key_exists($code,$scheduled)) continue;
                $placed = $scheduled[$code];
                if (match($group['timing']) {'before'=>$placed<$term,'same'=>$placed===$term,'before_or_same'=>$placed<=$term,default=>false}) $satisfied=true;
            }
            if (!$satisfied) $messages[] = 'Requires '.implode(' or ',$group['anyOf']).' '.$timings[$group['timing']].'.';
        }
        if (!empty($rule['minimumGrade'])) $messages[] = 'Course requires at least '.$rule['minimumGrade'].'; verify the final grade for degree credit.';
        foreach ($rule['allOf'] as $group) if (!empty($group['minimumGrade'])) $messages[] = implode(' or ',$group['anyOf']).' requires at least '.$group['minimumGrade'].'; verify recorded grades.';
        $prior = array_sum(array_map(fn($c)=>$c['term']<$term ? $c['credits'] : 0,$credits));
        if ($prior<($rule['minimumCredits'] ?? 0)) $messages[] = 'Requires '.$rule['minimumCredits'].' prior credits; this plan has '.$prior.' minimum earlier planned credits, including requirement minimums. Transfer credit needs advisor review.';
        return ['messages'=>$messages,'reviewNotes'=>$rule['reviewNotes'] ?? '', 'sourceUrl'=>requisiteSourceUrl($rule['sourceUrl'] ?? '')];
    };
    $requirements = array_column($program['requirements'],'name','id');
    $result = [];
    foreach ($program['placements'] as $p) {
        $term = requisiteTerm($p);
        if (str_starts_with($p['itemId'],'course-')) {
            $course = $courses[(int)substr($p['itemId'],7)] ?? null;
            if (!$course) continue;
            $entry = $check($course,$term);
            if ($entry['messages'] || $entry['reviewNotes']) $result[] = ['itemId'=>$p['itemId'],'courseCode'=>$course['courseCode']]+$entry;
        } elseif (isset($requirements[$p['itemId']])) {
            $messages = []; // Options are alternatives, not selected courses to validate.
            $result[] = ['itemId'=>$p['itemId'],'courseCode'=>$requirements[$p['itemId']], 'messages'=>$messages,
                'reviewNotes'=>'Requirement minimum credits count toward planned credit thresholds, but an unfilled requirement does not satisfy a specific course prerequisite. Review the selected course and its grade/major restrictions before enrollment.','sourceUrl'=>''];
        }
    }
    return $result;
}
function programRequisiteReport(PDO $pdo,array $program): array {
    $data = loadCourseRequisiteRules($pdo);
    if (!$data['available']) return ['available'=>false,'warnings'=>[]];
    $catalog = array_map('formatProgramCourse',$pdo->query('SELECT * FROM courses')->fetchAll(PDO::FETCH_ASSOC));
    return ['available'=>true,'warnings'=>evaluateProgramRequisites($program,$catalog,$data['rules'])];
}
