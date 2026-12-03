import assert from "node:assert/strict";
import {
  filterCourses,
  coursePage,
  courseCsvTemplate,
  hasRequirements,
} from "../frontend/pages/manage-courses/catalogFilters.js";
import { evaluateStudentPlanRequisites as evaluate } from "../frontend/pages/student-flowsheet/studentRequisiteChecks.js";
const courses = Array.from({ length: 607 }, (_, i) => ({
  id: i + 1,
  courseCode: `${i % 2 ? "CSE" : "MTH"} ${100 + i}`,
  title: i === 0 ? "Intro, calculus" : "Course " + i,
  description: i === 1 ? "Programming fundamentals" : "",
}));
const metadata = {
  members: { 1: [1, 2] },
  rules: { "CSE 101": { minimumGrade: "C" } },
};
assert.equal(coursePage(courses, 1, 25).courses.length, 25);
assert.equal(coursePage(courses, 99, 25).page, 25);
assert.equal(coursePage(courses, 99, 25).courses.length, 7);
assert.equal(coursePage([], 99, 25).page, 1);
assert.equal(
  filterCourses(courses, { search: "programming" }, metadata)[0].id,
  2,
);
assert.equal(
  filterCourses(courses, { search: "intro calculus" }, metadata)[0].id,
  1,
);
assert.equal(
  filterCourses(courses, { subject: "CSE", program: "1" }, metadata).length,
  1,
);
assert.equal(
  filterCourses(courses, { requirements: "with" }, metadata).length,
  1,
);
assert.equal(
  filterCourses(courses, { requirements: "without" }, metadata).length,
  606,
);
assert.ok(hasRequirements({ allOf: [], reviewNotes: "Advisor approval" }));
assert.match(courseCsvTemplate(), /requirements_json/);
assert.match(courseCsvTemplate(), /""minimumGrade""/);
const entry = (id, code, term, grade, status = "completed") => ({
  id,
  courseCode: code,
  title: code,
  year: 2026,
  term,
  grade,
  status,
  credits: 3,
});
const entries = [
  entry(1, "CSE 115", "Spring", "C"),
  entry(2, "MTH 141", "Spring", "A"),
  entry(3, "CSE 116", "Fall", null, "planned"),
];
const rules = {
  "CSE 116": {
    status: "advisor_reviewed",
    allOf: [
      { anyOf: ["CSE 115", "MTH 141"], timing: "before", minimumGrade: "B" },
    ],
  },
};
assert.equal(
  evaluate(entries, rules).length,
  0,
  "a qualifying OR alternative satisfies minimum grade",
);
assert.ok(
  evaluate(
    entries.filter((e) => e.id !== 2),
    rules,
  )[0].messages.some((m) => m.includes("at least B")),
  "low grade warns",
);
rules["CSE 116"].allOf[0].minimumGrade = "C";
assert.equal(
  evaluate(
    entries.filter((e) => e.id !== 2),
    rules,
  ).length,
  0,
  "edited lower floor takes effect",
);
rules["CSE 116"].minimumGrade = "B";
assert.ok(
  evaluate(entries, rules)[0].messages.some((m) => m.includes("degree credit")),
);
const accounting = [
  entry(1, "MGA 201", "Spring", "D"),
  entry(2, "MGA 301", "Fall", null, "planned"),
];
assert.equal(
  evaluate(accounting, {
    "MGA 301": {
      status: "advisor_reviewed",
      allOf: [{ anyOf: ["MGA 201"], timing: "before", minimumGrade: "" }],
    },
  }).length,
  0,
  "clearing advisor grade overrides legacy Accounting floors",
);
console.log(
  "PASS: catalog search, filters, pagination, template and editable grade rules",
);
