<?php
declare(strict_types=1);
require_once __DIR__.'/scope.php';

/** Preserve unresolved source records until an advisor supplies actual catalog values. */
function schoolCatalogDrafts(PDO $pdo, string $school): array
{
    schoolRuntimeVerifyDatabase($pdo, $school);
    $known = array_fill_keys($pdo->query('SELECT course_code FROM courses')->fetchAll(PDO::FETCH_COLUMN), true);
    $drafts = [];
    foreach ($pdo->query('SELECT bundle_json FROM school_curriculum_sources')->fetchAll(PDO::FETCH_COLUMN) as $json) {
        $bundle = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (($bundle['school'] ?? null) !== $school) throw new DomainException('Curriculum school does not match this workspace.');
        foreach ($bundle['unresolvedCourses'] ?? [] as $row) {
            $code = $row['courseCode'] ?? '';
            if (!is_string($code) || !preg_match('/\A[A-Z]{2,4} [0-9]{3}[A-Z]?\z/D', $code)) throw new UnexpectedValueException('Invalid saved course draft.');
            if (isset($known[$code])) continue;
            $title = is_string($row['title'] ?? null) ? $row['title'] : '';
            $drafts[$code] = ['courseCode'=>$code, 'title'=>$title, 'credits'=>'', 'pendingDraft'=>true,
                'description'=>($row['reason'] ?? 'Course details require advisor review.')."\nSource: ".($row['sourceUrl'] ?? ''),
                'sourceUrl'=>$row['sourceUrl'] ?? ''];
        }
    }
    ksort($drafts);
    return array_values($drafts);
}
