import test from "node:test";
import assert from "node:assert/strict";
import {
  filterImportedPrograms,
  filterImportedCourses,
  importedSourceUrl,
} from "../frontend/pages/degree-programs/importedCatalogData.js";
const programs = [
  { name: "Accounting BS", catalogYear: "2026-2027" },
  { name: "Accounting BA", catalogYear: "2027-2028" },
  { name: "Finance BS", catalogYear: "2026-2027" },
];
const courses = [
  {
    course_code: "ECO 181",
    title: "Introduction to Macroeconomics",
    program_category: "Accounting Foundation",
    requirement_rule: "Required",
    sample_plan_year_term: "1 Fall",
  },
  {
    course_code: "ENG 105",
    title: "Writing and Rhetoric",
    program_category: "UB Curriculum",
    requirement_rule: "Additional degree requirement",
    sample_plan_year_term: "1 Fall OR 1 Spring",
  },
];
test("all imported degrees appear without hard-coded program names", () =>
  assert.equal(filterImportedPrograms(programs, "").length, 3));
test("program search and full catalog-year filter remain independent", () =>
  assert.deepEqual(
    filterImportedPrograms(programs, " accounting ", "2026-2027").map(
      (p) => p.name,
    ),
    ["Accounting BS"],
  ));
test("course search matches supplied codes, descriptions of requirements, and sample terms", () => {
  assert.equal(filterImportedCourses(courses, "eco 181").length, 1);
  assert.equal(filterImportedCourses(courses, "OR 1 Spring").length, 1);
  assert.equal(filterImportedCourses(courses, "Additional").length, 1);
});
test("category filtering does not treat UB Curriculum rows as Accounting Foundation", () =>
  assert.equal(
    filterImportedCourses(courses, "", "Accounting Foundation").length,
    1,
  ));
test("zero matches produces an empty result without editing imported data", () => {
  const before = JSON.stringify(courses);
  assert.deepEqual(filterImportedCourses(courses, "missing"), []);
  assert.equal(JSON.stringify(courses), before);
});
test("external links require HTTPS and reject script and data schemes", () => {
  assert.ok(
    importedSourceUrl("https://catalogs.buffalo.edu/preview_course.php?id=1"),
  );
  for (const value of [
    "javascript:alert(1)",
    "data:text/html,test",
    "http://example.com",
    "not a URL",
  ])
    assert.equal(importedSourceUrl(value), null);
});
