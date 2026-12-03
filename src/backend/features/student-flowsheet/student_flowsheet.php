<?php

declare(strict_types=1);

require_once __DIR__ . '/../degree-programs/degree_programs.php';
require_once __DIR__ . '/imported_student_flowsheet.php';
require_once __DIR__ . '/credit_progress.php';
require_once __DIR__ . '/v5_student_plan.php';
require_once __DIR__ . '/../degree-programs/admission_versions.php';

/**
 * Read the authenticated student's single active major.
 * If none or several majors are active, require an explicit selection rather
 * than silently choosing the first row (which can be wrong for double majors).
 * Never accept a student ID from an HTTP query parameter.
 */
function flowsheetActiveMajor(PDO $pdo, int $studentId): ?array
{
    $query = $pdo->prepare(
        "SELECT program_name, catalog_year
         FROM student_programs
         WHERE student_id = ? AND program_type = 'Major' AND status = 'Active'
         ORDER BY program_id ASC LIMIT 2"
    );
    $query->execute([$studentId]);
    $majors = $query->fetchAll(PDO::FETCH_ASSOC);
    return count($majors) === 1 ? $majors[0] : null;
}

/** Convert only an unambiguous, written-out degree suffix into BS/BA. */
function flowsheetMajorNameAndDegree(string $rawName): array
{
    $name = trim(preg_replace('/\s+/', ' ', $rawName) ?? $rawName);
    $degree = null;

    // "Business Administration BS" and "Business Administration B.S."
    // can map to the *named* program with a matching degree type.
    // Do NOT treat "BA", "Business", or "cs" as Business Administration.
    if (preg_match('/^(.*?)\s+(B\.?S\.?|B\.?A\.?|B\.?E\.?)$/i', $name, $match)) {
        $name = trim($match[1]);
        $degree = strtoupper(preg_replace('/[^a-z]/i', '', $match[2]));
    }
    return [$name, $degree];
}

/** Normalize supported values used by the existing degree_programs table. */
function flowsheetDegreeCode(string $value): ?string
{
    $normalized = strtolower(preg_replace('/[^a-z]/i', '', $value));
    if (in_array($normalized, ['bs', 'bachelorofscience'], true)) return 'BS';
    if (in_array($normalized, ['ba', 'bachelorofarts'], true)) return 'BA';
    if (in_array($normalized, ['be', 'bachelorofengineering'], true)) return 'BE';
    return null;
}

/**
 * Match only an unambiguous registered major, catalog year and degree type.
 * Without a catalog year, match only if ONE degree-program row exists.
 * A missing or ambiguous match returns null; never fall back to program 9.
 */
function flowsheetDegreeProgramId(PDO $pdo, array $major): ?int
{
    [$name, $requestedDegree] = flowsheetMajorNameAndDegree(
        (string) ($major['program_name'] ?? '')
    );
    if ($name === '') return null;

    $catalog = trim((string) ($major['catalog_year'] ?? ''));
    $year = preg_match('/\b(?:19|20)[0-9]{2}\b/', $catalog, $matches)
        ? (int) $matches[0] : null;

    $publishedOnly = degreeProgramLifecycleEnabled($pdo) ? " AND status = 'published'" : '';
    if ($year !== null) {
        $query = $pdo->prepare(
            'SELECT program_id, degree_type FROM degree_programs
             WHERE LOWER(TRIM(program_name)) = LOWER(?) AND catalog_year = ?' . $publishedOnly
        );
        $query->execute([$name, $year]);
    } else {
        $query = $pdo->prepare(
            'SELECT program_id, degree_type FROM degree_programs
             WHERE LOWER(TRIM(program_name)) = LOWER(?)' . $publishedOnly
        );
        $query->execute([$name]);
    }

    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    if ($requestedDegree !== null) {
        $rows = array_values(array_filter($rows, static function (array $row) use ($requestedDegree): bool {
            return flowsheetDegreeCode((string) ($row['degree_type'] ?? '')) === $requestedDegree;
        }));
    }

    if (count($rows) === 1) return (int)$rows[0]['program_id'];
    if ($rows !== [] || $year === null) return null;
    // Renaming an imported program must not detach students from its saved layout.
    // Only an unambiguous source identity can supplement the normal manual lookup.
    try {
        $linked=$pdo->query('SELECT p.program_id,p.degree_type,p.catalog_year,b.definition_json FROM degree_programs p JOIN degree_program_builder b ON b.program_id=p.program_id' . ($publishedOnly ? " WHERE p.status = 'published'" : ''))->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $error) {
        if (programBuilderMissingTable($error)) return null;
        throw $error;
    }
    [$requestedName]=flowsheetNormalizedProgramName($name);$matches=[];
    foreach ($linked as $linkedProgram) {
        if ((int)$linkedProgram['catalog_year']!==$year) continue;
        $builder=json_decode($linkedProgram['definition_json'],true);
        if (!is_string($builder['importSourceKey'] ?? null)) continue;
        try { [$sourceName,$sourceYear]=importedProgramIdentity($builder['importSourceKey']); }
        catch (InvalidArgumentException $error) { continue; }
        [$normalized,$sourceDegree]=flowsheetNormalizedProgramName($sourceName);
        if ($normalized!==$requestedName || flowsheetCatalogStartYear($sourceYear)!==$year) continue;
        $storedDegree=flowsheetDegreeCode((string)$linkedProgram['degree_type']);
        if (($requestedDegree!==null && $storedDegree!==$requestedDegree) || ($sourceDegree!==null && $storedDegree!==$sourceDegree)) continue;
        $matches[]=(int)$linkedProgram['program_id'];
    }
    return count($matches)===1?$matches[0]:null;
}

/** Key used by both catalog layout and student schedule. */
function flowsheetTermKey(int $yearNumber, string $semester): string
{
    return 'year-' . $yearNumber . '-' . strtolower($semester);
}

function flowsheetEightTerms(): array
{
    $terms = [];
    for ($year = 1; $year <= 4; $year++) {
        foreach (['Fall', 'Spring'] as $semester) {
            $key = flowsheetTermKey($year, $semester);
            $terms[$key] = [
                'key' => $key,
                'label' => 'Year ' . $year . ' · ' . $semester,
                'yearNumber' => $year,
                'semester' => $semester,
                'courses' => [],
            ];
        }
    }
    return $terms;
}

function flowsheetCourse(array $row, string $status, bool $scheduled = false): array
{
    return [
        'id' => (int) $row['course_id'],
        'courseCode' => (string) $row['course_code'],
        'title' => (string) $row['title'],
        'credits' => ($row['finalized_credits'] ?? $row['credits']) + 0,
        'gradeLocked' => isset($row['finalized_credits']),
        'description' => (string) ($row['description'] ?? ''),
        'prerequisites' => (string) ($row['prerequisites'] ?? ''),
        'professor' => (string) ($row['professor'] ?? ''),
        'meetingTime' => (string) ($row['meeting_time'] ?? ''),
        'location' => (string) ($row['location'] ?? ''),
        'scheduled' => $scheduled,
        // "planned" is NOT a claim of enrolled, completed, or in-progress status.
        'status' => $status,
        'grade' => $row['grade'] ?? null,
        'comments' => $row['comments'] ?? null,
    ];
}

/**
 * Degree rows and layout are program-specific, so Finance / Economics get
 * their own courses when their separate degree_program_courses are populated.
 */
function flowsheetRequiredCourses(PDO $pdo, int $programId): array
{
    $query = $pdo->prepare(
        'SELECT c.*,
                l.year_number, l.semester
         FROM degree_program_courses AS dpc
         JOIN courses AS c ON c.course_id = dpc.course_id
         LEFT JOIN degree_program_course_layout AS l
           ON l.program_id = dpc.program_id AND l.course_id = dpc.course_id
         WHERE dpc.program_id = ?
         ORDER BY COALESCE(l.year_number, 9),
                  CASE l.semester WHEN \'Fall\' THEN 1 WHEN \'Spring\' THEN 2 ELSE 3 END,
                  c.course_code'
    );
    $query->execute([$programId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Returns the published curriculum for an entry term. Admission term is not
 * the same as the Fall/Spring semester in each individual placement.
 * Legacy programs without lifecycle schema retain their original layout.
 */
function flowsheetPublishedTemplate(PDO $pdo, int $programId, string $admissionTerm): array
{
    if (!in_array($admissionTerm, ['Fall', 'Spring'], true)) {
        throw new InvalidArgumentException('Invalid admission term.');
    }
    $program = getDegreeProgram($pdo, $programId);
    if (degreeProgramLifecycleEnabled($pdo) && ($program['status'] ?? '') !== 'published') {
        throw new DegreeProgramNotFoundException('No published degree program found.');
    }
    if (!degreeProgramLifecycleEnabled($pdo)) {
        return ['courses' => flowsheetRequiredCourses($pdo, $programId),
            'requirements' => programRequirementGroups($pdo, $program)];
    }
    $versions = getAdmissionVersions($pdo, $programId);
    if (!isset($versions[$admissionTerm])) {
        throw new RuntimeException('Published program has no ' . $admissionTerm . ' admission definition.');
    }
    $definition = validateAdmissionDefinition($versions[$admissionTerm]);
    $ids = $definition['courseIds'];
    $placements = [];
    foreach ($definition['placements'] as $item) {
        $placements[$item['itemId']] = $item;
    }
    $rows = [];
    if ($ids !== []) {
        $params = implode(',', array_fill(0, count($ids), '?'));
        $query = $pdo->prepare('SELECT * FROM courses WHERE course_id IN (' . $params . ') ORDER BY course_code');
        $query->execute($ids);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $position = $placements['course-' . $row['course_id']] ?? null;
            $row['year_number'] = $position['yearNumber'] ?? null;
            $row['semester'] = $position['semester'] ?? null;
            $rows[] = $row;
        }
    }
    $program['requirements'] = $definition['requirements'];
    $program['placements'] = $definition['placements'];
    return ['courses' => $rows, 'requirements' => programRequirementGroups($pdo, $program),
        'admissionTerm' => $admissionTerm];
}

/** Fetch an existing snapshot without creating one for an unconfirmed cohort. */
function flowsheetExistingSnapshot(PDO $pdo, int $studentId, int $programId): ?array
{
    return snapshotRead($pdo, $studentId, $programId);
}

/**
 * Student Degree Plan is the source of truth for personal status, grade and notes.
 * Keep legacy student_course_schedule entries only when the same course is not
 * already present in Degree Plan; legacy records have no grade or completion.
 * Do not infer an entry year from catalog year.
 */
function flowsheetStudentPlans(PDO $pdo, int $studentId): array
{
    $plan = $pdo->prepare(
        'SELECT c.*,
                p.term AS term_label, p.year AS academic_year,
                p.status, p.grade, p.comments, f.credits AS finalized_credits
         FROM student_degree_plan AS p
         JOIN courses AS c ON c.course_id = p.course_id
         LEFT JOIN advisor_final_grades AS f ON f.student_id = p.student_id AND f.course_id = p.course_id
         WHERE p.student_id = ?
         ORDER BY p.year, p.term, c.course_code'
    );
    $plan->execute([$studentId]);
    $rowsById = [];
    foreach ($plan->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rowsById[(int)$row['course_id']] = $row;
    }

    $legacy = $pdo->prepare(
        'SELECT c.*,
                s.term_label, s.academic_year
         FROM student_course_schedule AS s
         JOIN courses AS c ON c.course_id = s.course_id
         WHERE s.student_id = ?
         ORDER BY s.academic_year, s.term_label, c.course_code'
    );
    $legacy->execute([$studentId]);
    foreach ($legacy->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $courseId = (int) $row['course_id'];
        if (isset($rowsById[$courseId])) continue;
        $row['status'] = 'planned';
        $row['grade'] = null;
        $row['comments'] = null;
        $rowsById[$courseId] = $row;
    }
    return array_values($rowsById);
}

/** Retain explicitly reported failing/withdrawn/incomplete grades without awarding credit. */
function flowsheetPersonalStatus(array $row): string
{
    $status = (string)($row['status'] ?? 'planned');
    $grade = strtoupper(trim((string)($row['grade'] ?? '')));
    if ($status === 'completed' && in_array($grade, ['F', 'U', 'W', 'I'], true)) {
        return 'failed';
    }
    return in_array($status, ['planned', 'in-progress', 'completed'], true)
        ? $status : 'planned';
}

/**
 * Four-year cells are positions from the student's *degree program* curriculum,
 * not calendar years guessed from their catalog year. Any personally planned
 * course outside the mapped requirements appears separately under its own
 * literal term/year rather than being placed in a fictitious cohort year.
 */
function getStudentFlowsheet(PDO $pdo, int $studentId): array
{
    $empty = [
        'success' => true,
        'program' => null,
        'requirementCount' => 0,
        'scheduledCourses' => [],
        'terms' => [],
        'note' => 'No matching degree program for the current student and catalog year.',
    ];

    $major = flowsheetActiveMajor($pdo, $studentId);
    if ($major === null) {
        $empty['note'] = 'No uniquely selected active major was found for this student. Check registration or select a major.';
        return $empty;
    }

    $programId = flowsheetDegreeProgramId($pdo, $major);
    // Saved manual programs take precedence. Staged uploaded CSV programs are
    // read from their MySQL import tables only when no manual program matches.
    $importedCandidate = flowsheetMatchingImportedProgram($pdo, $major);
    if ($programId === null) {
        if ($importedCandidate !== null) {
            return flowsheetUploadedProgram($pdo, $studentId, $major, $importedCandidate);
        }
        $empty['note'] = 'Registered major, degree type or catalog year does not uniquely match a manual or uploaded degree program.';
        return $empty;
    }

    $program = getDegreeProgram($pdo, $programId);
    $prefs = $pdo->prepare('SELECT admission_term,admission_year FROM student_flowsheet_preferences WHERE student_id=?');
    $prefs->execute([$studentId]);
    $cohort = $prefs->fetch(PDO::FETCH_ASSOC);
    $term = in_array($cohort['admission_term'] ?? null, ['Fall','Spring'], true)
        ? $cohort['admission_term'] : 'Fall';
    // An already frozen snapshot must not be rewritten when an advisor changes
    // a published curriculum or the student updates planning preferences.
    $snapshot = flowsheetExistingSnapshot($pdo, $studentId, $programId);
    if ($snapshot === null) {
        $live = flowsheetPublishedTemplate($pdo, $programId, $term);
        // Don't freeze an unconfirmed Fall preview: a new student might enter Spring.
        $snapshot = $cohort ? v5Snapshot($pdo, $studentId, $programId, $live) : $live;
    }
    $frozenRequirements = $snapshot['requirements'];
    $requiredRows = $snapshot['courses'];
    if ($cohort) v5EnsurePlan($pdo, $studentId, $programId, $snapshot, (int)$cohort['admission_year'], (string)$cohort['admission_term']);
    $plannedRows = flowsheetStudentPlans($pdo, $studentId);
    $plannedById = [];
    $scheduledCourses = [];
    $earnedCredits = 0;
    foreach ($plannedRows as $row) {
        $course = flowsheetCourse($row, flowsheetPersonalStatus($row), true);
        $course['termLabel'] = (string)$row['term_label'];
        $course['academicYear'] = (int)$row['academic_year'];
        $plannedById[$course['id']] = $course;
        $scheduledCourses[] = $course;
        if ($course['status'] === 'completed') $earnedCredits += $course['credits'];
    }

    $terms = flowsheetEightTerms();
    $requiredIds = [];
    $unplacedRequirements = [];
    $mappedCredits = 0;
    foreach ($requiredRows as $row) {
        $courseId = (int)$row['course_id'];
        $requiredIds[$courseId] = true;
        $mappedCredits += (int)$row['credits'];
        // One card per program requirement, decorated with the student's data.
        $course = $plannedById[$courseId] ?? flowsheetCourse($row, 'required', false);
        $year = $row['year_number'] === null ? null : (int)$row['year_number'];
        $semester = $row['semester'];
        if ($year !== null && $year >= 1 && $year <= 4
            && in_array($semester, ['Fall', 'Spring'], true)) {
            $terms[flowsheetTermKey($year, $semester)]['courses'][] = $course;
        } else {
            $unplacedRequirements[] = $course;
        }
    }

    $personalExtras = [];
    foreach ($scheduledCourses as $course) {
        if (isset($requiredIds[$course['id']])) continue;
        $term = $course['termLabel'];
        $year = $course['academicYear'];
        $key = 'personal-' . md5($term . '|' . $year);
        if (!isset($personalExtras[$key])) {
            $personalExtras[$key] = [
                'key' => $key,
                'label' => 'Your plan · ' . $term . ' ' . $year,
                'courses' => [],
            ];
        }
        $personalExtras[$key]['courses'][] = $course;
    }

    $orderedTerms = array_values($terms);
    if ($unplacedRequirements !== []) {
        $orderedTerms[] = [
            'key' => 'unplaced-requirements',
            'label' => 'Other mapped requirements',
            'courses' => $unplacedRequirements,
        ];
    }
    foreach ($personalExtras as $group) $orderedTerms[] = $group;

    // Uploaded catalog details are supplemental metadata, never a different
    // student's schedule and never a replacement for advisor-saved placements.
    if ($importedCandidate !== null) {
        $descriptions = flowsheetImportDescriptions($pdo, $importedCandidate);
        foreach ($orderedTerms as &$term) {
            foreach ($term['courses'] as &$course) $course = flowsheetEnrichCourse($course, $descriptions);
            unset($course);
        }
        unset($term);
        foreach ($scheduledCourses as &$course) $course = flowsheetEnrichCourse($course, $descriptions);
        unset($course);
    }

    $rulesResult = v5CourseRules($pdo);
    return [
        'success' => true,
        'studentKey' => $studentId,
        'program' => [
            'id' => $program['id'],
            'name' => $program['name'],
            'degreeType' => $program['degreeType'],
            'catalogYear' => $program['year'],
            // Mapped requirements only, not a full graduation minimum.
            'totalCredits' => $mappedCredits,
            'creditsLabel' => 'Mapped course credits',
            'source' => 'manual',
        ],
        'requirementCount' => count($requiredIds),
        'requirementGroups' => $frozenRequirements,
        'selectedRequirements' => v5Choices($pdo, $studentId, $programId),
        'requisiteRules' => $rulesResult['rules'],
        'requisiteRulesAvailable' => $rulesResult['available'],
        'scheduledCourses' => $scheduledCourses,
        'terms' => $orderedTerms,
        'academicProgress' => flowsheetCreditProgress($requiredRows, $frozenRequirements, (float)$earnedCredits),
        'dataCompleteness' => 'partial-flow-plan',
        'admissionVersion' => $snapshot['admissionTerm'] ?? ($cohort ? $term : null),
        'note' => 'Program layout comes from Flow degree mappings. Personal grades come from the Degree Plan. Advisor-finalized grades are identified separately.',
    ];
}
