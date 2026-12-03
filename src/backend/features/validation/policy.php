<?php
declare(strict_types=1);

/** Shared validation. Legacy baselines must come from an authorized, server-loaded row. */
function flowText(mixed $value, int $limit, string $label, bool $required = false): string
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $limit)
        throw new InvalidArgumentException("$label must be $limit characters or fewer.");
    $clean = preg_replace('/^\s+|\s+$/u', '', $value);
    if ($required && $clean === '') throw new InvalidArgumentException("$label is required.");
    return $clean;
}

function flowYear(mixed $value, string $label = 'Year', mixed $saved = null): void
{
    if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]{4}$/D', (string)$value))
        throw new InvalidArgumentException("Enter a valid four-digit $label.");
    if ((int)$value < 2016 && ($saved === null || (string)$saved !== (string)$value))
        throw new InvalidArgumentException("$label must be 2016 or later.");
}

function flowDate(mixed $value, string $label = 'Date', mixed $saved = null, bool $month = false): void
{
    $format = $month ? 'Y-m' : 'Y-m-d';
    $d = is_string($value) ? DateTimeImmutable::createFromFormat('!'.$format, $value) : false;
    if (!$d || $d->format($format) !== $value) throw new InvalidArgumentException("Enter a valid $label.");
    flowYear(substr($value, 0, 4), $label, is_string($saved) && $saved === $value ? substr($saved, 0, 4) : null);
}

function flowCatalogYear(string $value, ?string $saved = null): void
{
    if ($value === '' || $value === $saved) return;
    if (!preg_match('/^[0-9]{4}(?:[-–][0-9]{4})?$/uD', $value))
        throw new InvalidArgumentException('Use a catalog year or year range such as 2026-2027.');
    $years=preg_split('/[-–]/u',$value);
    foreach ($years as $year) flowYear($year,'Catalog year');
    if (count($years)===2 && (int)$years[1]<(int)$years[0])
        throw new InvalidArgumentException('The catalog range must end on or after its start year.');
}

/** Exact rows override recurring planning estimates; neither coverage nor features expire. */
function flowCalculateCurrentTerm(array $calendar, string $school, DateTimeImmutable $now): array
{
    $rows=$calendar['schools'][$school]['terms'] ?? [];
    $today=$now->setTimezone(new DateTimeZone($calendar['timezone']))->format('Y-m-d');
    $calendarYear=(int)substr($today,0,4);
    $candidates=[];
    foreach (['Winter','Spring','Summer','Fall'] as $term) {
        $verified=array_values(array_filter($rows,fn($row)=>$row['term']===$term));
        usort($verified,fn($a,$b)=>$a['year']<=>$b['year']);
        if (!$verified) throw new InvalidArgumentException('The institutional calendar configuration is unavailable.');
        $seed=$verified[count($verified)-1];
        for ($year=$calendarYear-1;$year<=$calendarYear+1;$year++) {
            $exact=null;
            foreach ($verified as $row) if ($row['year']===$year) { $exact=$row; break; }
            [$seedYear,$month,$day]=array_map('intval',explode('-',$seed['startsOn']));
            $startYear=$year+$seedYear-$seed['year'];
            $lastDay=(int)(new DateTimeImmutable(sprintf('%04d-%02d-01',$startYear,$month),new DateTimeZone('UTC')))->format('t');
            $startsOn=$exact['startsOn'] ?? sprintf('%04d-%02d-%02d',$startYear,$month,min($day,$lastDay));
            $candidates[]=['term'=>$term,'year'=>$year,'startsOn'=>$startsOn,'estimated'=>$exact===null,'basisYear'=>$exact ? $year : $seed['year']];
        }
    }
    usort($candidates,fn($a,$b)=>strcmp($a['startsOn'],$b['startsOn']));
    $index=-1;
    foreach ($candidates as $i=>$row) if ($row['startsOn']<=$today) $index=$i;
    if ($index<0 || !isset($candidates[$index+1])) throw new InvalidArgumentException('The institutional calendar configuration is unavailable.');
    $current=$candidates[$index]; $next=$candidates[$index+1];
    return $current+['usesEstimates'=>$current['estimated'] || $next['estimated'],'nextTransition'=>$next];
}
function flowCurrentTerm(?string $school = null, ?DateTimeImmutable $now = null): array
{
    $calendar=json_decode(file_get_contents(__DIR__.'/../../config/academic-calendar.json'),true,32,JSON_THROW_ON_ERROR);
    $school ??= defined('FLOW_RUNTIME_SCHOOL') ? FLOW_RUNTIME_SCHOOL : 'ub';
    return flowCalculateCurrentTerm($calendar,$school,$now ?? new DateTimeImmutable('now'));
}

function flowTermIndex(string $term, int $year): int
{
    $order = ['Winter'=>0, 'Spring'=>1, 'Summer'=>2, 'Fall'=>3];
    if (!isset($order[$term])) throw new InvalidArgumentException('Select a valid academic term.');
    return $year * 4 + $order[$term];
}

function flowTerm(string $term, mixed $year, string $status = 'planned', ?array $saved = null, ?string $school = null, ?DateTimeImmutable $now = null): void
{
    $sameDate = $saved !== null && ($saved['term'] ?? null) === $term && (string)($saved['year'] ?? '') === (string)$year;
    $unchanged = $saved !== null && ($saved['term'] ?? null) === $term
        && (string)($saved['year'] ?? '') === (string)$year && ($saved['status'] ?? $status) === $status;
    flowYear($year, 'Year', $sameDate ? $saved['year'] : null);
    $index = flowTermIndex($term, (int)$year);
    if ($unchanged || $status === 'completed') return;
    $current = flowCurrentTerm($school, $now);
    if ($index < flowTermIndex($current['term'], $current['year']))
        throw new InvalidArgumentException('Choose the current institutional term or a later term. Historical courses must be Completed.');
}
