// Drop only orphaned placements; keep genuine duplicates for validation to report.
export function removeStalePlacements(program) {
  const known = new Set([
    ...(program.courses || []).map((course) => `course-${course.id}`),
    ...(program.requirements || []).map((requirement) => requirement.id),
  ]);
  return {
    ...program,
    placements: (program.placements || []).filter((placement) =>
      known.has(placement.itemId),
    ),
  };
}

function canonicalBuilder(program) {
  if (
    !Array.isArray(program?.placements) ||
    !Array.isArray(program?.requirements)
  ) {
    throw new Error(
      "The server is using the older degree-program API. Upload the updated degree-program backend files; this server is not returning saved semesters or requirements. Your current changes have been kept on this page.",
    );
  }
  return JSON.stringify({
    courses: program.courses.map((course) => course.id).sort((a, b) => a - b),
    requirements: program.requirements
      .map((r) => ({
        id: r.id,
        name: r.name.trim(),
        description: (r.description || "").trim(),
        creditMinimum: r.creditMinimum ?? null,
        creditMaximum: r.creditMaximum ?? null,
        courseIds: [...r.courseIds].sort((a, b) => a - b),
        excludedCourseIds: [...r.excludedCourseIds].sort((a, b) => a - b),
      }))
      .sort((a, b) => a.id.localeCompare(b.id)),
    placements: program.placements
      .map((p) => ({
        itemId: p.itemId,
        yearNumber: p.yearNumber,
        semester: p.semester,
      }))
      .sort((a, b) => a.itemId.localeCompare(b.itemId)),
  });
}

export function verifySavedProgram(expected, actual) {
  const submitted = {
    ...expected,
    requirements: expected.requirements || [],
    placements: expected.placements || [],
  };
  if (canonicalBuilder(submitted) !== canonicalBuilder(actual)) {
    throw new Error(
      "The server did not retain the same courses, requirements and semesters. Your current changes have been kept on this page. Check the deployed degree-program backend before trying again.",
    );
  }
}
