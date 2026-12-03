import assert from "node:assert/strict";
import {
  termKeyForPlan,
  outsidePlanTerms,
} from "../frontend/pages/student-flowsheet/semesterPlacement.js";
const a = { id: 1, term: "Fall", year: 2026, status: "planned", credits: 3 };
const b = { id: 2, term: "Fall", year: 2027, status: "planned", credits: 3 };
assert.equal(termKeyForPlan(a, 2026), "year-1-fall");
assert.equal(termKeyForPlan(a, 2027), null);
assert.equal(termKeyForPlan(b, 2027), "year-1-fall");
assert.equal(
  termKeyForPlan({ term: "Spring", year: 2027 }, 2026),
  "year-1-spring",
);
assert.equal(
  termKeyForPlan({ term: "Spring", year: 2027 }, 2027, "Spring"),
  "year-1-spring",
);
assert.equal(
  termKeyForPlan({ term: "Fall", year: 2027 }, 2027, "Spring"),
  "year-1-fall",
);
assert.equal(
  termKeyForPlan({ term: "Spring", year: 2031 }, 2027),
  "year-4-spring",
);
assert.equal(termKeyForPlan({ term: "Fall", year: 2031 }, 2027), null);
const api = [
  {
    key: "year-1-fall",
    courses: [{ ...a, title: "Original", courseCode: "COL 111" }],
  },
  { key: "personal", courses: [a] },
];
const outside = outsidePlanTerms(
  api,
  new Map([
    [1, a],
    [2, b],
  ]),
  2027,
  "Fall",
);
assert.equal(outside.length, 1);
assert.equal(outside[0].courses.length, 1);
assert.equal(outside[0].courses[0].academicYear, 2026);
assert.equal(outside[0].courses[0].courseCode, "COL 111");
assert.deepEqual(
  outsidePlanTerms(
    api,
    new Map([
      [1, a],
      [2, b],
    ]),
    2026,
    "Fall",
  ),
  [],
);
assert.equal(
  outsidePlanTerms(
    [],
    new Map([[3, { id: 3, term: "Summer", year: 2028 }]]),
    2027,
    "Fall",
  ).length,
  1,
);
console.log("14 semester placement checks passed");
