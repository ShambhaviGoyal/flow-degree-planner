<?php
declare(strict_types=1);

require_once __DIR__.'/student_plan.php';

function partnerAuditCodes(mixed $codes, array $catalog, bool $allowEmpty = false): array
{
    if (!is_array($codes) || !array_is_list($codes) || (!$allowEmpty && !$codes) ||
        count($codes) > count($catalog)) {
        throw new InvalidArgumentException('Enter a list of published school course codes.');
    }
    $seen = [];
    foreach ($codes as $code) {
        if (!is_string($code) || !array_key_exists($code, $catalog) || isset($seen[$code])) {
            throw new InvalidArgumentException('Use distinct published course codes from your school.');
        }
        $seen[$code] = true;
    }
    return $codes;
}

function partnerAuditGroups(mixed $groups, array $catalog): array
{
    if (!is_array($groups) || !array_is_list($groups) || !$groups || count($groups) > 100) {
        throw new InvalidArgumentException('Enter between 1 and 100 requirement groups.');
    }
    $result = [];
    foreach ($groups as $group) {
        $name = is_array($group) ? ($group['name'] ?? null) : null;
        $options = is_array($group) ? ($group['options'] ?? null) : null;
        if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 160 ||
            !is_array($options) || !array_is_list($options) || !$options || count($options) > 100) {
            throw new InvalidArgumentException('Give each requirement a name and at least one option.');
        }
        $clean = [];
        foreach ($options as $option) {
            $codes = partnerAuditCodes($option['courses'] ?? null, $catalog);
            $min = $option['minimumCredits'] ?? null;
            if ($min !== null && ((!is_int($min) && !is_float($min)) || $min <= 0 ||
                $min > array_sum(array_intersect_key($catalog, array_fill_keys($codes, true))))) {
                throw new InvalidArgumentException('Enter a credit minimum achievable by the option courses.');
            }
            $clean[] = ['courses'=>$codes, 'minimumCredits'=>$min];
        }
        $result[] = ['name'=>trim($name), 'options'=>$clean];
    }
    return $result;
}

function evaluatePartnerAudit(array $groups, array $completed, array $catalog): array
{
    $result = [];
    foreach ($groups as $group) {
        $met = false;
        foreach ($group['options'] as $option) {
            $matched = array_intersect($option['courses'], $completed);
            $met = $option['minimumCredits'] === null
                ? count($matched) === count($option['courses'])
                : array_sum(array_intersect_key($catalog, array_fill_keys($matched, true))) >= $option['minimumCredits'];
            if ($met) break;
        }
        $result[] = ['name'=>$group['name'], 'met'=>$met];
    }
    return $result;
}
