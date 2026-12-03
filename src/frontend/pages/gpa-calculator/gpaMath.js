import { GRADE_POINTS } from "../../lib/gradePoints.js";

export function coursePoints(course, grade) {
  const credits = Number(course.credits);
  if (
    !Number.isFinite(credits) ||
    credits <= 0 ||
    !Object.hasOwn(GRADE_POINTS, grade)
  ) {
    return null;
  }
  return { credits, points: credits * GRADE_POINTS[grade] };
}

export function totals(courses, gradeFor) {
  const result = { credits: 0, points: 0 };
  for (const course of courses) {
    const scored = coursePoints(course, gradeFor(course));
    if (scored) {
      result.credits += scored.credits;
      result.points += scored.points;
    }
  }
  return result;
}

export const finalGrade = (course) => course.grade;

export function groupGpaCourses(entries) {
  const finalized = new Map();
  const terms = new Map();
  for (const course of entries) {
    const term = `${course.term} ${course.year}`;
    const group = course.gradeLocked
      ? finalized
      : course.status === "in-progress"
        ? terms
        : null;
    if (!group) continue;
    if (!group.has(term)) group.set(term, []);
    group.get(term).push(course);
  }
  const baseline = totals([...finalized.values()].flat(), finalGrade);

  return { finalized, terms, baseline };
}
