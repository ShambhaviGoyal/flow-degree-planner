<?php

declare(strict_types=1);

require_once __DIR__ . '/../degree-programs/imported_catalog.php';
require_once __DIR__ . '/credit_progress.php';

/**
 * Staged CSV rows are already in MySQL, but are not necessarily courses in the
 * canonical catalog. Do not pretend unmatched rows have a real course_id.
 */
function flowsheetNormalizedProgramName(string $name): array
{
    $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
    $degree = null;
    if (preg_match('/^(.*?)(?:\s*[,\-()]\s*|\s+)(B\.?S\.?|B\.?A\.?|Bachelor of Science|Bachelor of Arts)\)?$/i', $name, $parts)) {
        $name = trim($parts[1], " \t\n\r\0\x0B,-()");
        $value = strtolower(preg_replace('/[^a-z]/i', '', $parts[2]));
        $degree = in_array($value, ['bs', 'bachelorofscience'], true) ? 'BS' : 'BA';
    }
    return [strtolower(preg_replace('/[^a-z0-9]/i', '', $name)), $degree];
}

function flowsheetCatalogStartYear(string $year): ?int
{
    return preg_match('/\b(?:19|20)\d{2}\b/', $year, $m) ? (int)$m[0] : null;
}

/** Return an import only for one unambiguous name + catalog-year + degree match. */
function flowsheetMatchingImportedProgram(PDO $pdo, array $major): ?array
{
    [$requestedName, $requestedDegree] = flowsheetNormalizedProgramName((string)($major['program_name'] ?? ''));
    $year = flowsheetCatalogStartYear((string)($major['catalog_year'] ?? ''));
    if ($requestedName === '' || $year === null) return null;
    $matches = [];
    foreach (listImportedDegreePrograms($pdo) as $candidate) {
        [$name, $degree] = flowsheetNormalizedProgramName((string)$candidate['name']);
        if ($name !== $requestedName || flowsheetCatalogStartYear((string)$candidate['catalogYear']) !== $year) continue;
        if ($degree !== null && $requestedDegree !== null && $degree !== $requestedDegree) continue;
        $matches[] = $candidate;
    }
    return count($matches) === 1 ? $matches[0] : null;
}

function flowsheetImportedCourseCode(string $code): string
{
    return strtoupper(preg_replace('/\s+/', '', $code));
}

/** Look up real catalog IDs; only these may be saved into student_degree_plan. */
function flowsheetCatalogByCode(PDO $pdo): array
{
    $rows = $pdo->query('SELECT * FROM courses')->fetchAll(PDO::FETCH_ASSOC);
    $byCode = [];
    foreach ($rows as $row) {
        $byCode[flowsheetImportedCourseCode((string)$row['course_code'])] = $row;
    }
    return $byCode;
}

/** Sample-plan term must be explicit; a catalog year is not a student's enrollment year. */
function flowsheetImportedTerm(string $value): ?array
{
    $value = trim($value);
    if (preg_match('/\b(?:Year|Y)\s*([1-4])\b.*?\b(Fall|Spring)\b/i', $value, $match)
        || preg_match('/\b(Fall|Spring)\b.*?\b(?:Year|Y)\s*([1-4])\b/i', $value, $reverse)) {
        if (isset($match[1])) return [(int)$match[1], ucfirst(strtolower($match[2]))];
        return [(int)$reverse[2], ucfirst(strtolower($reverse[1]))];
    }
    return null;
}

function flowsheetImportedCard(array $row, ?array $canonical, ?array $personal): array
{
    $code = preg_replace('/^([A-Za-z]{2,5})\s*(\d{3}[A-Za-z]?)$/', '$1 $2', strtoupper(trim((string)$row['course_code'])));
    $credits = is_numeric($row['credits']) ? (float)$row['credits'] : null;
    $card = [
        'id' => $canonical === null ? 'imported-' . flowsheetImportedCourseCode($code) : (int)$canonical['course_id'],
        'courseCode' => $canonical === null ? $code : (string)$canonical['course_code'],
        // The shared Course Catalog is authoritative for matched catalog courses.
        'title' => trim((string)($canonical['title'] ?? '')) ?: (string)$row['title'],
        'credits' => $canonical !== null && is_numeric($canonical['credits'] ?? null)
            ? (float)$canonical['credits'] : $credits,
        'description' => trim((string)($canonical['description'] ?? '')) ?: (string)($row['description'] ?? ''),
        'professor' => (string)($canonical['professor'] ?? ''),
        'meetingTime' => (string)($canonical['meeting_time'] ?? ''),
        'location' => (string)($canonical['location'] ?? ''),
        'prerequisites' => trim((string)($canonical['prerequisites'] ?? '')) ?: (string)($row['prerequisites_summary'] ?? ''),
        'offered' => (string)($row['typically_offered'] ?? ''),
        'status' => 'required',
        'scheduled' => false,
        'grade' => null,
        'comments' => null,
        'notPlannable' => $canonical === null,
        'dataSource' => $canonical === null ? 'uploaded' : 'shared-catalog',
    ];
    if ($personal !== null) {
        $card['status'] = $personal['status'];
        $card['scheduled'] = true;
        $card['grade'] = $personal['grade'];
        $card['comments'] = $personal['comments'];
        $card['termLabel'] = $personal['termLabel'];
        $card['academicYear'] = $personal['academicYear'];
    }
    return $card;
}

function flowsheetUploadedProgram(PDO $pdo, int $studentId, array $major, array $candidate): array
{
    $imported = getImportedDegreeProgram($pdo, $candidate['key']);
    $catalog = flowsheetCatalogByCode($pdo);
    $personalRows = flowsheetStudentPlans($pdo, $studentId);
    $personal = [];
    $scheduled = [];
    $earned = 0;
    foreach ($personalRows as $row) {
        $card = flowsheetCourse($row, flowsheetPersonalStatus($row), true);
        $card['termLabel'] = (string)$row['term_label'];
        $card['academicYear'] = (int)$row['academic_year'];
        $personal[$card['id']] = $card;
        $scheduled[] = $card;
        if ($card['status'] === 'completed') $earned += $card['credits'];
    }
    $terms = flowsheetEightTerms();
    $unplaced = [];
    $requirementGroups = [];
    $seenCodes = [];
    $mappedCredits = 0;
    foreach ($imported['courses'] as $raw) {
        $code = flowsheetImportedCourseCode((string)$raw['course_code']);
        // Imported upload tables may contain requirement rows, not catalog courses.
        if (!preg_match('/^[A-Z]{2,5}[0-9]{3}[A-Z]?$/D', $code)) {
            $requirementGroups[] = [
                'id' => 'uploaded-requirement-' . $raw['id'],
                'requirementName' => $raw['program_category'] ?: $raw['requirement_rule'] ?: 'Imported degree requirement',
                'description' => $raw['program_course_notes'] ?: $raw['description'],
                'credits' => null,
                'eligibleCourses' => [],
                'yearNumber' => null,
                'semester' => null,
                'status' => 'required',
            ];
            continue;
        }
        if (isset($seenCodes[$code])) continue;
        $seenCodes[$code] = true;
        $canonical = $catalog[$code] ?? null;
        $card = flowsheetImportedCard($raw, $canonical, $canonical ? ($personal[(int)$canonical['course_id']] ?? null) : null);
        $mappedCredits += (float)($card['credits'] ?? 0);
        $term = flowsheetImportedTerm((string)$raw['sample_plan_year_term']);
        if ($term !== null) $terms[flowsheetTermKey($term[0], $term[1])]['courses'][] = $card;
        else $unplaced[] = $card;
    }
    $requiredIds = [];
    foreach ($terms as $term) foreach ($term['courses'] as $course) $requiredIds[(string)$course['id']] = true;
    foreach ($unplaced as $course) $requiredIds[(string)$course['id']] = true;
    $extra = [];
    foreach ($scheduled as $course) {
        if (isset($requiredIds[(string)$course['id']])) continue;
        $key = (string)$course['termLabel'] . ' ' . (int)$course['academicYear'];
        $extra[$key][] = $course;
    }
    $ordered = array_values($terms);
    if ($unplaced) $ordered[] = ['key' => 'unplaced-requirements', 'label' => 'Other imported courses', 'courses' => $unplaced];
    foreach ($extra as $key => $cards) $ordered[] = ['key' => 'personal-' . md5($key), 'label' => 'Your plan · ' . $key, 'courses' => $cards];
    return [
        'success' => true, 'studentKey' => $studentId,
        'program' => ['id' => null, 'name' => $imported['name'], 'degreeType' => $major['program_name'],
            'catalogYear' => $imported['catalogYear'], 'totalCredits' => $mappedCredits,
            'creditsLabel' => 'Imported named-course credits', 'source' => 'uploaded'],
        'requirementCount' => count($seenCodes), 'requirementGroups' => $requirementGroups,
        'scheduledCourses' => $scheduled, 'terms' => $ordered,
        'academicProgress' => flowsheetImportedCreditProgress($imported['courses'], (float)$earned),
        'dataCompleteness' => 'uploaded-catalog-not-official',
        'note' => 'Uploaded catalog rows are read from MySQL. Courses absent from the shared courses table are read-only until an advisor matches/imports them. Your grades and semester changes are only stored in your own Degree Plan.',
    ];
}

/** Augment manual mapped courses using detailed uploaded catalog metadata. */
function flowsheetImportDescriptions(PDO $pdo, array $candidate): array
{
    $program = getImportedDegreeProgram($pdo, $candidate['key']);
    $byCode = [];
    foreach ($program['courses'] as $row) {
        $code = flowsheetImportedCourseCode((string)$row['course_code']);
        if ($code === '') continue;
        $byCode[$code] = $row;
    }
    return $byCode;
}

function flowsheetEnrichCourse(array $course, array $imported): array
{
    $code = flowsheetImportedCourseCode((string)($course['courseCode'] ?? ''));
    $row = $imported[$code] ?? null;
    if ($row === null) return $course;
    foreach (['description' => 'description', 'prerequisites' => 'prerequisites_summary', 'offered' => 'typically_offered'] as $field => $source) {
        if (trim((string)($course[$field] ?? '')) === '' && trim((string)($row[$source] ?? '')) !== '') {
            $course[$field] = (string)$row[$source];
        }
    }
    return $course;
}
