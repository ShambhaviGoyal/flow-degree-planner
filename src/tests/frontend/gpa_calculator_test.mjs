import test from "node:test";
import assert from "node:assert/strict";
import {
  totals,
  groupGpaCourses,
  coursePoints,
} from "../../frontend/pages/gpa-calculator/gpaMath.js";
import { routeAccess } from "../../frontend/lib/routeAccess.js";
import { destinationAfterLogin } from "../../frontend/lib/featureDestinations.js";

test("GPA Calculator is a student-only destination", () => {
  const auth = { status: "ready", routeVersion: 1 };
  assert.equal(
    routeAccess("gpa-calculator", { ...auth, role: "student" }, 1),
    "allowed",
  );
  for (const role of ["advisor", "admin"]) {
    assert.equal(routeAccess("gpa-calculator", { ...auth, role }, 1), "denied");
  }
  assert.equal(
    destinationAfterLogin("student", "gpa-calculator"),
    "gpa-calculator",
  );
});

test("GPA totals weight grades by course credits and count failed credits", () => {
  const courses = [
    { id: 1, credits: 4 },
    { id: 2, credits: 2 },
  ];
  const grades = { 1: "A", 2: "F" };
  const result = totals(courses, (course) => grades[course.id]);
  assert.deepEqual(result, { credits: 6, points: 16 });
  assert.equal((result.points / result.credits).toFixed(3), "2.667");
});

test("clearing a grade or choosing a non-GPA grade removes it from the projection", () => {
  const course = { credits: 3 };
  assert.deepEqual(coursePoints(course, "B"), { credits: 3, points: 9 });
  for (const grade of ["", "S", "U", "R", undefined]) {
    assert.deepEqual(
      totals([course], () => grade),
      { credits: 0, points: 0 },
    );
  }
  assert.equal(coursePoints({ credits: 0 }, "A"), null);
  assert.equal(coursePoints({ credits: null }, "A"), null);
});

test("historical GPA uses locked grades and leaves only in-progress courses open to projection", () => {
  const semester = { term: "Fall", year: 2026 };
  const locked = {
    ...semester,
    credits: 4,
    status: "completed",
    grade: "B",
    gradeLocked: true,
  };
  const selfReported = {
    ...semester,
    credits: 3,
    status: "completed",
    grade: "A",
  };
  const inProgress = { ...semester, credits: 3, status: "in-progress" };
  const result = groupGpaCourses([locked, selfReported, inProgress]);
  assert.deepEqual(result.baseline, { credits: 4, points: 12 });
  assert.deepEqual(result.finalized.get("Fall 2026"), [locked]);
  assert.deepEqual(result.terms.get("Fall 2026"), [inProgress]);
});
