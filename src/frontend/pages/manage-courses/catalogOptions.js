// Catalog courses an advisor can pick from: every real course in the catalog.
// "PLAN ..." rows are flowsheet placeholders, not courses to schedule.
export function normalizeCourseCode(value) {
  return String(value ?? "")
    .trim()
    .replace(/\s+/g, " ")
    .toUpperCase();
}

export function catalogCourseOptions(courses) {
  return courses.filter(
    (course) => !normalizeCourseCode(course.courseCode).startsWith("PLAN "),
  );
}

export function findCatalogCourse(options, typedCode) {
  const code = normalizeCourseCode(typedCode);
  if (code === "") return null;
  return (
    options.find((course) => normalizeCourseCode(course.courseCode) === code) ??
    null
  );
}
