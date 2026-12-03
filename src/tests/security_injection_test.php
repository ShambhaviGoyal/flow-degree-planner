<?php
// XSS and SQL injection checks: attack text must be stored and returned as plain data.
require __DIR__ . '/../backend/features/courses/course_catalog.php';
require __DIR__ . '/../backend/features/degree-programs/program_requisites.php';
$failures = 0;
function checkSecurity(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE courses (course_id INTEGER PRIMARY KEY AUTOINCREMENT, course_code TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL, credits INTEGER NOT NULL, professor TEXT NOT NULL, meeting_time TEXT NOT NULL,
    location TEXT NOT NULL, description TEXT, created_by INTEGER)');
$base = ['courseCode'=>'MGA 201', 'title'=>'Accounting', 'credits'=>'3',
    'professor'=>'Jane Smith', 'meetingTime'=>'MWF 9:00 AM', 'location'=>'Jacobs 101'];
addCourse($pdo, validateCourse($base), 7);

// Bug: SQL injection through any text field changes or deletes data
$attacks = ["'; DROP TABLE courses; --", "' OR '1'='1", "x'); DELETE FROM courses; --", '" OR ""="'];
foreach ($attacks as $i => $attack) {
    $input = array_replace($base, ['courseCode'=>'MGB 30'.$i, 'title'=>$attack, 'professor'=>$attack,
        'location'=>$attack, 'description'=>$attack]);
    $saved = addCourse($pdo, validateCourse($input), 7);
    checkSecurity($saved['title'] === $attack, "stores SQL attack text as plain title: $attack");
}
checkSecurity((int)$pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() === 1 + count($attacks), 'no course was dropped or deleted by the attack text');
$edit = "'; UPDATE courses SET credits=9 WHERE 1=1; --";
$updated = updateCourse($pdo, 1, validateCourse(array_replace($base, ['title'=>$edit])));
checkSecurity($updated['title'] === $edit, 'an attack in an edited title is saved as plain text');
checkSecurity((int)$pdo->query('SELECT COUNT(*) FROM courses WHERE credits = 3')->fetchColumn() === 1 + count($attacks), 'an attack in an edited title does not change any other course');

// Bug: script text is altered or lost instead of being kept as inert text for the page to escape
$script = '<script>alert(1)</script><img src=x onerror=alert(1)>';
$saved = addCourse($pdo, validateCourse(array_replace($base, ['courseCode'=>'MGX 999', 'title'=>$script])), 7);
checkSecurity($saved['title'] === $script, 'script text is stored unchanged as plain text');
checkSecurity(json_decode(json_encode($saved), true)['title'] === $script, 'script text is returned to the page as a JSON string, not markup');

// Bug: a catalog source link that is not https reaches a clickable link
checkSecurity(requisiteSourceUrl('https://catalog.buffalo.edu/mga') === 'https://catalog.buffalo.edu/mga', 'keeps an https source link');
foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,<script>alert(1)</script>', 'http://example.com', '//example.com', 'not a url', '', null, ['x']] as $bad) {
    checkSecurity(requisiteSourceUrl($bad) === '', 'drops source link ' . json_encode($bad));
}

// Bug: a stored rule with a script link reaches the browser through the rules endpoints
$pdo->exec('CREATE TABLE course_requisite_rules (course_code TEXT PRIMARY KEY, definition_json TEXT NOT NULL)');
$insert = $pdo->prepare('INSERT INTO course_requisite_rules (course_code, definition_json) VALUES (?, ?)');
foreach (['MGA 301'=>'javascript:alert(document.cookie)', 'MGA 302'=>'http://catalog.example.edu/a', 'MGA 303'=>'https://catalog.buffalo.edu/a', 'MGA 304'=>''] as $code => $url) {
    $insert->execute([$code, json_encode(['allOf'=>[], 'sourceUrl'=>$url, 'status'=>'required'])]);
}
$insert->execute(['MGA 305', json_encode(['allOf'=>[], 'status'=>'none'])]);
$loaded = loadCourseRequisiteRules($pdo)['rules'];
checkSecurity($loaded['MGA 301']['sourceUrl'] === '', 'loaded rules drop a javascript: source link');
checkSecurity($loaded['MGA 302']['sourceUrl'] === '', 'loaded rules drop an http: source link');
checkSecurity($loaded['MGA 303']['sourceUrl'] === 'https://catalog.buffalo.edu/a', 'loaded rules keep an https source link');
checkSecurity($loaded['MGA 304']['sourceUrl'] === '' && !array_key_exists('sourceUrl', $loaded['MGA 305']), 'rules without a source link keep their shape');

// Bug: someone later builds SQL from request input or renders it as HTML
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../backend', FilesystemIterator::SKIP_DOTS));
$checked = 0;
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') continue;
    $checked++;
    $code = file_get_contents($file->getPathname());
    $name = substr($file->getPathname(), strlen(realpath(__DIR__ . '/../backend')) + 1);
    $inSql = '/\b(SELECT\b[^;\n]*\bFROM|INSERT\s+INTO|UPDATE\s+\w+\s+SET|DELETE\s+FROM)\b[^;\n]*\$_(GET|POST|REQUEST|COOKIE)\b/i';
    checkSecurity(!preg_match($inSql, $code), "$name: request input is never written into SQL text");
    checkSecurity(!preg_match('/\becho\s+\$_(GET|POST|REQUEST|COOKIE)\b/', $code), "$name: request input is never echoed back");
}
checkSecurity($checked > 50, "scanned $checked backend PHP files");
$frontend = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../frontend', FilesystemIterator::SKIP_DOTS));
foreach ($frontend as $file) {
    if (!in_array($file->getExtension(), ['js', 'jsx'], true)) continue;
    $name = substr($file->getPathname(), strlen(realpath(__DIR__ . '/../frontend')) + 1);
    checkSecurity(!preg_match('/dangerouslySetInnerHTML|\.innerHTML\s*=|insertAdjacentHTML|document\.write\s*\(/', file_get_contents($file->getPathname())), "$name: page text is never inserted as HTML");
}

// Bug: a MySQL connection falls back to emulated prepares, where PHP escapes the data instead of the database keeping it separate
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') continue;
    $code = file_get_contents($file->getPathname());
    if (strpos($code, 'new PDO(') === false || strpos($code, 'mysql:') === false) continue;
    $name = substr($file->getPathname(), strlen(realpath(__DIR__ . '/../backend')) + 1);
    checkSecurity((bool)preg_match('/ATTR_EMULATE_PREPARES\s*(=>|,)\s*false/', $code), "$name: MySQL connection uses real prepared statements");
}

exit($failures === 0 ? 0 : 1);
