import { removeStalePlacements } from "./saveContract.js";

// Admission cohorts have independent course selections and placements.
// Resolve IDs from the shared catalog without treating the two terms as separate programs.
export function forAdmission(program, term, catalog) {
  const definition = program?.admissionVersions?.[term];
  if (!definition) return removeStalePlacements(program);
  const available = new Map([...(program.courses || []), ...catalog].map((c) => [Number(c.id), c]));
  const courses = (definition.courseIds || []).map((id) => available.get(Number(id))).filter(Boolean);
  if (courses.length !== (definition.courseIds || []).length) {
    throw new Error("The course catalog is not fully loaded. Wait for it to load before switching admission terms.");
  }
  return removeStalePlacements({ ...program, courses, requirements: definition.requirements || [], placements: definition.placements || [] });
}

