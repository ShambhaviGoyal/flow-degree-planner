<?php
declare(strict_types=1);

function loadPartnerReviewManifest(string $file): array
{
    $text = file_get_contents($file);
    if ($text === false || strlen($text) > 1048576) throw new InvalidArgumentException('Invalid review manifest.');
    $manifest = json_decode($text, true, 16, JSON_THROW_ON_ERROR);
    $names = ['buffalo-state'=>'Mathematics BA', 'stony-brook'=>'Civil Engineering BE', 'binghamton'=>'Biology BS'];
    if (!is_array($manifest) || count($manifest) !== count($names))
        throw new InvalidArgumentException('Expected one program per partner school.');
    foreach ($names as $key=>$name) {
        $item = $manifest[$key] ?? [];
        if (($item['program'] ?? '') !== $name || ($item['catalogYear'] ?? null) !== 2026 ||
            !is_array($item['courses'] ?? null) || !array_is_list($item['courses']) ||
            !$item['courses'] || count($item['courses']) > 200) {
            throw new InvalidArgumentException('Invalid school program in review manifest.');
        }
        $seen = [];
        foreach ($item['courses'] as $course) {
            $code = $course['courseCode'] ?? null;
            $source = $course['sourceUrl'] ?? null;
            $note = $course['note'] ?? null;
            if (!is_string($code) || !preg_match('/\A[A-Z]{2,5} [0-9]{3}[A-Z]?\z/', $code) || isset($seen[$code]) ||
                ($course['verificationStatus'] ?? '') !== 'unverified' ||
                !is_string($source) || mb_strlen($source) > 1000 || !filter_var($source, FILTER_VALIDATE_URL) ||
                parse_url($source, PHP_URL_SCHEME) !== 'https' || !is_string($note) || mb_strlen($note) > 1000) {
                throw new InvalidArgumentException('Invalid course in review manifest.');
            }
            $seen[$code] = true;
        }
    }
    return $manifest;
}

/** Idempotent: never replaces an advisor's edits or copies drafts into the live catalog. */
function importPartnerReview(PDO $pdo, array $manifest): array
{
    $pdo->beginTransaction();
    try {
        $exists = $pdo->prepare('SELECT 1 FROM partner_curriculum_review
            WHERE school_key = ? AND catalog_year = ? AND course_code = ?');
        $insert = $pdo->prepare('INSERT INTO partner_curriculum_review
            (school_key, catalog_year, course_code, source_url, note) VALUES (?, ?, ?, ?, ?)');
        $counts = ['inserted'=>0, 'unchanged'=>0];
        foreach ($manifest as $school=>$item) {
            foreach ($item['courses'] as $course) {
                $key = [$school, $item['catalogYear'], $course['courseCode']];
                $exists->execute($key);
                if ($exists->fetchColumn()) {
                    $counts['unchanged']++;
                    continue;
                }
                $insert->execute([...$key, $course['sourceUrl'], $course['note']]);
                $counts['inserted']++;
            }
        }
        $pdo->commit();
        return $counts;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}
