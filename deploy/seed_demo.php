<?php
// Demo data for the public Flow demo: one Accounting BS program, a student halfway
// through it, and an advisor. Terms are computed from today's date so the student
// is always in their third year. Run once against an empty, migrated database.
//
//   php deploy/seed_demo.php <host> <port> <database> <user> [password] [YYYY-MM-DD]
//
// The optional date pretends "today" is that date when choosing the student's term
// (used to test the Winter, Spring and Summer branches). Running it again is a no-op.

declare(strict_types=1);

$root = dirname(__DIR__) . '/src/backend/features';
require_once $root . '/validation/policy.php';
require_once $root . '/degree-programs/degree_programs.php';
require_once $root . '/degree-programs/program_builder.php';
require_once $root . '/degree-programs/publishing.php';
require_once $root . '/student-registration/account.php';
require_once $root . '/student-flowsheet/student_flowsheet.php';

const DEMO_PASSWORD = 'FlowDemo2026!';
const DEMO_STUDENT_EMAIL = 'alex.morgan@flowdemo.app';
const DEMO_ADVISOR_EMAIL = 'taylor.brooks@flowdemo.app';

[$host, $port, $database, $user] = array_slice($argv, 1, 4) + ['127.0.0.1', '3306', 'flow', 'root'];
$password = $argv[5] ?? '';
$pretendDate = isset($argv[6]) ? new DateTimeImmutable($argv[6], new DateTimeZone('America/New_York')) : null;
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4", $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
if ((int)$pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() > 0) {
    echo "Demo data already present; nothing to do.\n";
    exit(0);
}

// ---------------------------------------------------------------- catalog
$sections = [
    ['Staff', 'MWF 9:00–9:50 AM', 'Business Hall 112'],
    ['Staff', 'TTh 11:00 AM–12:20 PM', 'Business Hall 220'],
    ['Staff', 'MWF 1:00–1:50 PM', 'Lecture Center 104'],
    ['Staff', 'TTh 2:00–3:20 PM', 'Science Center 112'],
    ['Staff', 'MW 3:30–4:50 PM', 'Main Library 260'],
];
$catalog = [
    // code, title, credits, description
    ['ACC 201', 'Introduction to Financial Accounting', 3, 'How businesses record transactions and prepare the balance sheet, income statement and cash flow statement.'],
    ['ACC 202', 'Introduction to Managerial Accounting', 3, 'Cost behavior, budgeting and using accounting information for internal decisions.'],
    ['ACC 301', 'Intermediate Financial Accounting I', 3, 'Revenue recognition, receivables, inventory and long-lived assets under GAAP.'],
    ['ACC 302', 'Intermediate Financial Accounting II', 3, 'Liabilities, leases, income taxes, equity and earnings per share.'],
    ['ACC 304', 'Cost Accounting', 3, 'Job-order and process costing, activity-based costing and variance analysis.'],
    ['ACC 311', 'Accounting Information Systems', 3, 'Business processes, internal controls and the systems that capture accounting data.'],
    ['ACC 320', 'Federal Income Taxation', 3, 'Individual income tax: gross income, deductions, credits and tax planning.'],
    ['ACC 401', 'Advanced Accounting', 3, 'Business combinations, consolidated statements and partnership accounting.'],
    ['ACC 403', 'Auditing', 3, 'Audit standards, risk assessment, evidence and the auditor\'s report.'],
    ['ACC 408', 'Accounting Data Analytics', 3, 'Using data tools to analyze accounting records and support audit and tax work.'],
    ['ENG 105', 'Writing and Rhetoric', 4, 'Academic writing, research and argument.'],
    ['ECO 181', 'Introduction to Macroeconomics', 3, 'National income, inflation, unemployment and monetary and fiscal policy.'],
    ['ECO 182', 'Introduction to Microeconomics', 3, 'Supply and demand, market structures and consumer and firm decisions.'],
    ['MTH 121', 'Survey of Calculus and Its Applications I', 4, 'Limits, derivatives and integrals with business applications.'],
    ['PSY 101', 'Introduction to Psychology', 3, 'Foundations of human behavior, cognition and development.'],
    ['MGQ 201', 'Introduction to Statistics for Analytics', 3, 'Descriptive statistics, probability, sampling and regression for business data.'],
    ['MGQ 301', 'Operations Analysis', 3, 'Forecasting, inventory, quality and process improvement.'],
    ['MGS 351', 'Introduction to Management Information Systems', 3, 'How organizations use information systems and databases.'],
    ['MGF 301', 'Corporate Finance', 3, 'Time value of money, valuation, capital budgeting and the cost of capital.'],
    ['MGM 301', 'Introduction to Marketing', 3, 'Customers, segmentation, pricing, promotion and distribution.'],
    ['MGO 302', 'Organizational Behavior', 3, 'Motivation, teams, leadership and decision making at work.'],
    ['MGO 403', 'Strategic Management', 3, 'Capstone course on competitive strategy and firm performance.'],
    ['MGB 301', 'Legal Environment of Business', 3, 'Contracts, torts, agency and business organizations.'],
    ['MGG 303', 'Communication Literacy for Business', 3, 'Professional writing and presentations for business audiences.'],
    ['MGT 101', 'Introduction to Management', 1, 'Orientation to the business school, majors and careers.'],
    // finance electives
    ['MGF 302', 'Investments', 3, 'Stocks, bonds, portfolio theory and asset pricing.'],
    ['MGF 405', 'Financial Modeling', 3, 'Building spreadsheet models for valuation and forecasting.'],
    ['MGF 409', 'Real Estate Finance', 3, 'Mortgages, property valuation and real estate investment.'],
    // science
    ['GEO 101', 'Earth Systems Science', 3, 'How the atmosphere, oceans and land interact.'],
    ['BIO 129', 'The Human Body and Health', 3, 'Human biology and how lifestyle affects health.'],
    ['CHE 101', 'General Chemistry', 4, 'Atoms, bonding, reactions and stoichiometry, with lab.'],
    ['PHY 101', 'College Physics', 4, 'Mechanics, energy and waves, with lab.'],
    // pathways and general electives
    ['HIS 106', 'World Civilizations', 3, 'Major world societies from 1500 to the present.'],
    ['GEO 103', 'Global Economic Geography', 3, 'Where economic activity happens and why.'],
    ['SPA 101', 'Elementary Spanish I', 4, 'Beginning Spanish conversation, reading and culture.'],
    ['ANT 101', 'Introduction to Cultural Anthropology', 3, 'Culture, kinship, religion and globalization.'],
    ['PHI 101', 'Introduction to Philosophy', 3, 'Knowledge, ethics, mind and free will.'],
    ['SOC 101', 'Introduction to Sociology', 3, 'Groups, institutions and social change.'],
    ['COM 101', 'Human Communication', 3, 'Interpersonal, group and public communication.'],
    ['PSC 101', 'Introduction to American Politics', 3, 'Institutions, elections and public policy in the U.S.'],
    ['MUS 115', 'Understanding Music', 3, 'Listening to and understanding Western and world music.'],
    ['CSE 111', 'Great Ideas in Computer Science', 3, 'How computers, the internet and AI work, for non-majors.'],
    ['MGE 302', 'Entrepreneurship', 3, 'Starting and growing a new venture.'],
    ['STA 119', 'Statistical Methods', 3, 'Introductory statistics and data analysis.'],
];
$courseIds = [];
$insertCourse = $pdo->prepare('INSERT INTO courses (course_id,course_code,title,credits,professor,meeting_time,location,description) VALUES (?,?,?,?,?,?,?,?)');
foreach ($catalog as $i => [$code, $title, $credits, $description]) {
    [$professor, $time, $location] = $sections[$i % count($sections)];
    $insertCourse->execute([$i + 1, $code, $title, $credits, $professor, $time, $location, $description]);
    $courseIds[$code] = $i + 1;
}
$id = fn(string $code): int => $courseIds[$code];
$ids = fn(array $codes): array => array_map($id, $codes);

$prerequisites = [
    'ACC 202' => ['ACC 201'], 'ACC 301' => ['ACC 202'], 'ACC 302' => ['ACC 301'], 'ACC 304' => ['ACC 202'],
    'ACC 311' => ['ACC 201'], 'ACC 320' => ['ACC 201'], 'ACC 401' => ['ACC 302'], 'ACC 403' => ['ACC 302'],
    'ACC 408' => ['ACC 311'], 'MGQ 301' => ['MGQ 201'], 'MGF 301' => ['ACC 201', 'MGQ 201'],
    'MGF 302' => ['MGF 301'], 'MGF 405' => ['MGF 301'], 'MGF 409' => ['MGF 301'], 'MGO 403' => ['MGF 301', 'MGM 301'],
];
$insertRule = $pdo->prepare('INSERT INTO course_requisite_rules (course_id,definition_json) VALUES (?,?)');
foreach ($prerequisites as $course => $required) {
    $groups = array_map(fn($code) => ['anyOf' => [['courseId' => $id($code)]], 'timing' => 'before'], $required);
    $insertRule->execute([$id($course), json_encode(['allOf' => $groups, 'minimumCredits' => 0, 'status' => 'advisor_reviewed'], JSON_THROW_ON_ERROR)]);
}

// ---------------------------------------------------------------- program
// Four-year layout. Requirement cards sit in the semester where they are usually taken.
$layout = [
    [1, 'Fall',   ['MGT 101', 'ENG 105', 'ECO 181', 'MTH 121', 'PSY 101'], ['requirement-pathway-global-1']],
    [1, 'Spring', ['ECO 182', 'MGQ 201', 'ACC 201', 'MGS 351'], ['requirement-science', 'requirement-pathway-global-2']],
    [2, 'Fall',   ['ACC 202', 'MGM 301', 'MGO 302', 'MGG 303'], ['requirement-pathway-thematic-1']],
    [2, 'Spring', ['ACC 301', 'ACC 311', 'MGF 301', 'MGB 301'], ['requirement-pathway-global-3']],
    [3, 'Fall',   ['ACC 302', 'ACC 304', 'MGQ 301'], ['requirement-pathway-thematic-2', 'requirement-elective-1']],
    [3, 'Spring', ['ACC 320', 'ACC 408'], ['requirement-finance', 'requirement-pathway-thematic-3', 'requirement-elective-2']],
    [4, 'Fall',   ['ACC 401', 'ACC 403'], ['requirement-elective-3', 'requirement-elective-4', 'requirement-elective-5']],
    [4, 'Spring', ['MGO 403'], ['requirement-elective-6', 'requirement-elective-7', 'requirement-elective-8']],
];
$global = ['HIS 106', 'GEO 103', 'SPA 101', 'ANT 101'];
$thematic = ['PHI 101', 'SOC 101', 'COM 101', 'PSC 101', 'MUS 115'];
$electives = ['MGF 302', 'MGF 405', 'MGF 409', 'CSE 111', 'MGE 302', 'STA 119', 'PHI 101', 'SOC 101', 'COM 101',
    'PSC 101', 'MUS 115', 'HIS 106', 'GEO 103', 'SPA 101', 'ANT 101', 'GEO 101', 'BIO 129'];
$requirements = [
    ['requirement-science', 'Science with Lab', 'Choose one approved natural science course.', ['GEO 101', 'BIO 129', 'CHE 101', 'PHY 101']],
    ['requirement-finance', 'Finance Elective', 'Choose one upper-level finance course. Corporate Finance is a prerequisite.', ['MGF 302', 'MGF 405', 'MGF 409']],
];
foreach ([1, 2, 3] as $n) {
    $requirements[] = ["requirement-pathway-global-$n", "Global Pathway — List $n", 'Choose one course. Complete all three Global Pathway lists with different courses.', $global];
    $requirements[] = ["requirement-pathway-thematic-$n", "Thematic Pathway — List $n", 'Choose one course. Complete all three Thematic Pathway lists with different courses.', $thematic];
}
foreach (range(1, 8) as $n) {
    $requirements[] = ["requirement-elective-$n", 'Elective', 'Choose any course outside the major requirements (at least 2 credits).', $electives];
}
$program = [
    'name' => 'Accounting', 'degreeType' => 'Bachelor of Science', 'courseIds' => [],
    'requirements' => array_map(fn($r) => ['id' => $r[0], 'name' => $r[1], 'description' => $r[2],
        'courseIds' => $ids($r[3]), 'excludedCourseIds' => []], $requirements),
    'placements' => [],
];
foreach ($layout as [$yearNumber, $semester, $courses, $cards]) {
    foreach ($courses as $code) {
        $program['courseIds'][] = $id($code);
        $program['placements'][] = ['itemId' => 'course-' . $id($code), 'yearNumber' => $yearNumber, 'semester' => $semester];
    }
    foreach ($cards as $card) $program['placements'][] = ['itemId' => $card, 'yearNumber' => $yearNumber, 'semester' => $semester];
}

// The student is in year 3: Fall of year 3 if it is currently Fall, otherwise Spring of year 3.
$now = flowCurrentTerm(null, $pretendDate);
$current = in_array($now['term'], ['Fall'], true) ? ['Fall', $now['year']]
    : ($now['term'] === 'Summer' ? ['Fall', $now['year']] : ['Spring', $now['year']]);
$admissionYear = $current[0] === 'Fall' ? $current[1] - 2 : $current[1] - 3;
$currentIndex = $current[0] === 'Fall' ? 4 : 5; // semester index 0..7
$program['year'] = (string)$admissionYear;

$hash = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);
$pdo->prepare('INSERT INTO users (email,password_hash,role) VALUES (?,?,?)')->execute([DEMO_ADVISOR_EMAIL, $hash, 'advisor']);
$advisorUserId = (int)$pdo->lastInsertId();
$saved = saveDegreeProgram($pdo, $program, $advisorUserId);
publishDraftProgram($pdo, $saved['id']);
$programId = $saved['id'];
$insertLayout = $pdo->prepare('INSERT INTO degree_program_course_layout (program_id,course_id,year_number,semester) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE year_number=VALUES(year_number),semester=VALUES(semester)');
foreach ($layout as [$yearNumber, $semester, $courses]) {
    foreach ($courses as $code) $insertLayout->execute([$programId, $id($code), $yearNumber, $semester]);
}

// ---------------------------------------------------------------- people
$student = createStudentAccount($pdo, [
    'email' => DEMO_STUDENT_EMAIL, 'password' => DEMO_PASSWORD,
    'firstName' => 'Alex', 'lastName' => 'Morgan', 'preferredName' => 'Alex', 'universityId' => '50123456',
    'classYear' => 'Junior', 'graduationSeason' => 'Spring', 'graduationYear' => (string)($admissionYear + 4),
    'summary' => 'Accounting major interested in audit and data analytics.',
    'careerGoals' => 'Earn a CPA license and work in audit at a public accounting firm.',
    'programs' => [['type' => 'Major', 'name' => 'Accounting', 'department' => 'School of Management', 'catalogYear' => (string)$admissionYear]],
    'interests' => [], 'careerInterests' => [],
]);
$studentId = $student['studentId'];
$studentUserId = $student['userId'];
$pdo->prepare('INSERT INTO student_flowsheet_preferences (student_id,admission_term,admission_year) VALUES (?,?,?)')
    ->execute([$studentId, 'Fall', $admissionYear]);

// Two more students so the advisor's list is not empty.
$classmates = [];
foreach ([['Jordan', 'Lee', 'Sophomore', 2], ['Priya', 'Shah', 'Senior', 1]] as $n => [$first, $last, $class, $yearsLeft]) {
    $email = strtolower("$first.$last@flowdemo.app");
    $classmates[] = createStudentAccount($pdo, [
        'email' => $email, 'password' => DEMO_PASSWORD, 'firstName' => $first, 'lastName' => $last,
        'universityId' => (string)(50123457 + $n), 'classYear' => $class, 'graduationSeason' => 'Spring',
        'graduationYear' => (string)($current[1] + $yearsLeft),
        'programs' => [['type' => 'Major', 'name' => 'Accounting', 'department' => 'School of Management', 'catalogYear' => (string)$admissionYear]],
        'interests' => [], 'careerInterests' => [],
    ]);
}

$pdo->prepare('INSERT INTO approved_advisors (first_name,last_name,email,department,active,registered) VALUES (?,?,?,?,1,1)')
    ->execute(['Taylor', 'Brooks', DEMO_ADVISOR_EMAIL, 'Undergraduate Advising']);
$pdo->prepare('INSERT INTO advisor_profiles (user_id,first_name,last_name,department,office_number,about_me) VALUES (?,?,?,?,?,?)')
    ->execute([$advisorUserId, 'Taylor', 'Brooks', 'Undergraduate Advising', 'Business Hall 160',
        'I help accounting and finance students plan their courses, internships and the path to the CPA exam.']);
foreach (array_merge([$student], $classmates) as $s) {
    $pdo->prepare("INSERT INTO student_advisor_requests (student_id,advisor_user_id,status,decided_at) VALUES (?,?,'Accepted',CURRENT_TIMESTAMP)")
        ->execute([$s['studentId'], $advisorUserId]);
    $pdo->prepare('INSERT INTO student_advisor_relationships (student_id,advisor_user_id) VALUES (?,?)')
        ->execute([$s['studentId'], $advisorUserId]);
}

// ---------------------------------------------------------------- student progress
$semesterOf = function (int $index) use ($admissionYear): array {
    return $index % 2 === 0 ? ['Fall', $admissionYear + intdiv($index, 2)] : ['Spring', $admissionYear + intdiv($index + 1, 2)];
};
$grades = ['A', 'A-', 'B+', 'A', 'B', 'A-', 'B+', 'A', 'A-', 'B+', 'A', 'B+', 'A-'];
$choices = [
    'requirement-pathway-global-1' => 'HIS 106', 'requirement-science' => 'GEO 101',
    'requirement-pathway-global-2' => 'GEO 103', 'requirement-pathway-thematic-1' => 'PHI 101',
    'requirement-pathway-global-3' => 'ANT 101', 'requirement-pathway-thematic-2' => 'COM 101',
    'requirement-elective-1' => 'CSE 111',
];
$plan = $pdo->prepare('INSERT INTO student_degree_plan (student_id,course_id,term,year,status,grade,comments) VALUES (?,?,?,?,?,?,?)
    ON DUPLICATE KEY UPDATE term=VALUES(term),year=VALUES(year),status=VALUES(status),grade=VALUES(grade)');
$choose = $pdo->prepare('INSERT INTO student_requirement_choices (student_id,program_id,requirement_key,course_id) VALUES (?,?,?,?)');
$g = 0;
$taken = function (bool $requirementCards) use ($layout, $currentIndex, $semesterOf, $choices, $plan, $choose, $id, $grades, &$g, $studentId, $programId): void {
    foreach ($layout as $index => [, , $courses, $cards]) {
        if ($index > $currentIndex) break;
        [$term, $year] = $semesterOf($index);
        $status = $index < $currentIndex ? 'completed' : 'in-progress';
        $codes = [];
        if ($requirementCards) {
            foreach ($cards as $card) {
                if (!isset($choices[$card])) continue;
                $choose->execute([$studentId, $programId, $card, $id($choices[$card])]);
                $codes[] = $choices[$card];
            }
        } else {
            $codes = $courses;
        }
        foreach ($codes as $code) {
            $grade = $status === 'completed' ? $grades[$g++ % count($grades)] : null;
            $plan->execute([$studentId, $id($code), $term, $year, $status, $grade, '']);
        }
    }
};
// Major courses first. Opening the flowsheet then creates the student's program snapshot
// (as it does on a first visit) and plans the remaining major courses; requirement
// choices can only be stored once that snapshot exists.
$taken(false);
getStudentFlowsheet($pdo, $studentId);
$taken(true);

// ---------------------------------------------------------------- advising
// Open 30-minute blocks on the next ten weekdays. Block n starts at 7:00 AM + n × 30 min,
// so blocks 6–9 are 10:00 AM–12:00 PM and 14–17 are 2:00–4:00 PM (Eastern).
$tz = new DateTimeZone('America/New_York');
$weekdays = [];
for ($day = new DateTimeImmutable('tomorrow', $tz); count($weekdays) < 10; $day = $day->modify('+1 day')) {
    if ((int)$day->format('N') <= 5) $weekdays[] = $day;
}
$open = $pdo->prepare('INSERT INTO advisor_availability (advisor_id,available_date,block_index) VALUES (?,?,?)');
foreach ($weekdays as $date) {
    foreach ([6, 7, 8, 9, 14, 15, 16, 17] as $block) $open->execute([$advisorUserId, $date->format('Y-m-d'), $block]);
}
$pdo->prepare('INSERT INTO advisor_schedules (advisor_id,version) VALUES (?,1)')->execute([$advisorUserId]);
$lastMeeting = new DateTimeImmutable('-14 days', $tz);
while ((int)$lastMeeting->format('N') > 5) $lastMeeting = $lastMeeting->modify('-1 day');
$meeting = $pdo->prepare('INSERT INTO appointment_requests (advisor_id,student_user_id,meeting_date,start_block,end_block,meeting_mode,building,room,notes,status) VALUES (?,?,?,?,?,?,?,?,?,?)');
$meeting->execute([$advisorUserId, $studentUserId, $lastMeeting->format('Y-m-d'), 8, 9, 'online', null, null,
    'Check progress toward the CPA 150-hour requirement.', 'accepted']);
$meeting->execute([$advisorUserId, $studentUserId, $weekdays[2]->format('Y-m-d'), 6, 7, 'in-person',
    'Business Hall', '160', 'Plan next semester and talk about summer audit internships.', 'accepted']);
$meeting->execute([$advisorUserId, $classmates[0]['userId'], $weekdays[4]->format('Y-m-d'), 14, 15, 'online',
    null, null, 'Questions about adding a finance minor.', 'pending']);
// The advisor dashboard's "upcoming" card still reads the older appointments table (UTC times).
$upcoming = new DateTimeImmutable($weekdays[2]->format('Y-m-d') . ' 10:00', $tz);
$utc = new DateTimeZone('UTC');
$pdo->prepare("INSERT INTO appointments (student_id,advisor_user_id,starts_at,ends_at,status,location,meeting_mode) VALUES (?,?,?,?,'Scheduled',?,'In person')")
    ->execute([$studentId, $advisorUserId, $upcoming->setTimezone($utc)->format('Y-m-d H:i:s'),
        $upcoming->modify('+30 minutes')->setTimezone($utc)->format('Y-m-d H:i:s'), 'Business Hall, Room 160']);

// ---------------------------------------------------------------- to-dos and notifications
$todayDate = new DateTimeImmutable('today', $tz);
$todo = $pdo->prepare('INSERT INTO todos (student_user_id,title,notes,due_date,source,assigned_by_user_id,created_at) VALUES (?,?,?,?,?,?,NOW())');
$todo->execute([$studentUserId, 'Upload resume to Handshake', 'Before the accounting career fair.', $todayDate->modify('+5 days')->format('Y-m-d'), 'advisor', $advisorUserId]);
$todo->execute([$studentUserId, 'Choose a finance elective', 'Compare Investments and Financial Modeling.', $todayDate->modify('+12 days')->format('Y-m-d'), 'self', null]);
$todo->execute([$studentUserId, 'Register for next semester', 'Check your registration time in the student portal.', $todayDate->modify('+20 days')->format('Y-m-d'), 'self', null]);
$note = $pdo->prepare('INSERT INTO notifications (user_id,type,title,body,link,created_at) VALUES (?,?,?,?,?,NOW())');
$note->execute([$studentUserId, 'meeting-accepted', 'Meeting confirmed',
    'Your meeting with Taylor Brooks on ' . $weekdays[2]->format('l, F j') . ' at 10:00 AM is confirmed.', '#/student-appointments?view=meetings']);
$note->execute([$studentUserId, 'todo-assigned', 'Taylor Brooks assigned you a task', 'Upload resume to Handshake', '#/planner']);
$note->execute([$advisorUserId, 'meeting-requested', 'New meeting request', 'Jordan Lee asked to meet on ' . $weekdays[4]->format('l, F j') . '.', '#/advisor-profile']);

printf("Seeded program %d (%s %d), student %s, advisor %s. Current term %s %d.\n",
    $programId, 'Accounting', $admissionYear, DEMO_STUDENT_EMAIL, DEMO_ADVISOR_EMAIL, $current[0], $current[1]);
