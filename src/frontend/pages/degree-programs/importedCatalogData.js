export function filterImportedPrograms(programs, query, year = "all") {
  const text = query.trim().toLowerCase();
  return programs.filter(
    (p) =>
      (year === "all" || p.catalogYear === year) &&
      `${p.name} ${p.catalogYear}`.toLowerCase().includes(text),
  );
}
export function filterImportedCourses(courses, query, category = "all") {
  const text = query.trim().toLowerCase();
  return courses.filter(
    (c) =>
      (category === "all" || c.program_category === category) &&
      [
        c.course_code,
        c.title,
        c.program_category,
        c.requirement_rule,
        c.sample_plan_year_term,
      ]
        .join(" ")
        .toLowerCase()
        .includes(text),
  );
}
export function importedSourceUrl(value) {
  try {
    const url = new URL(value);
    return url.protocol === "https:" ? url.href : null;
  } catch {
    return null;
  }
}
