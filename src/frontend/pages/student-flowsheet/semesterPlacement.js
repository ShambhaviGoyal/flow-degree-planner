export function termKeyForPlan(entry, cohortYear, admissionTerm = "Fall") {
  if (!Number.isInteger(cohortYear)) return null;
  const term = String(entry.term || entry.termLabel || "");
  const calendarYear = Number(entry.year ?? entry.academicYear);
  const relativeYear =
    calendarYear -
    cohortYear +
    (admissionTerm === "Fall" ? (term === "Fall" ? 1 : 0) : 1);
  if (
    !Number.isInteger(relativeYear) ||
    relativeYear < 1 ||
    relativeYear > 4 ||
    !["Fall", "Spring"].includes(term)
  )
    return null;
  return `year-${relativeYear}-${term.toLowerCase()}`;
}

/** Collect every dated plan entry outside the visible grid, including fixed courses. */
export function outsidePlanTerms(apiTerms, planById, cohort, admission) {
  const metadata = new Map();
  for (const course of apiTerms.flatMap((term) => term.courses || [])) {
    metadata.set(Number(course.id), {
      ...metadata.get(Number(course.id)),
      ...course,
    });
  }
  const groups = new Map();
  for (const entry of planById.values()) {
    if (termKeyForPlan(entry, cohort, admission) !== null) continue;
    const key = `outside-${entry.term}-${entry.year}`;
    if (!groups.has(key))
      groups.set(key, {
        key,
        label: `Your plan · ${entry.term} ${entry.year}`,
        courses: [],
      });
    groups.get(key).courses.push({
      ...metadata.get(Number(entry.id)),
      ...entry,
      scheduled: true,
      termLabel: entry.term,
      academicYear: entry.year,
    });
  }
  return [...groups.values()].sort((a, b) => {
    const first = a.courses[0],
      second = b.courses[0];
    const order = { Winter: 0, Spring: 1, Summer: 2, Fall: 3 };
    return (
      Number(first.year) - Number(second.year) ||
      order[first.term] - order[second.term]
    );
  });
}
