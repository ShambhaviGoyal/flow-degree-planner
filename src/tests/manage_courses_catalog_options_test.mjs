import assert from "node:assert/strict";
import {
  catalogCourseOptions,
  findCatalogCourse,
} from "../frontend/pages/manage-courses/catalogOptions.js";

const course = (id, courseCode, extra = {}) => ({
  id,
  courseCode,
  title: "T" + id,
  credits: 3,
  professor: "",
  meetingTime: "",
  location: "",
  ...extra,
});
const courses = [
  course(1, "MGA 301"),
  course(2, "MGA 302", { professor: "Dr. Lee" }),
  course(3, "MGA 311", { location: "Jacobs 101" }),
  course(4, "PLAN ELECT"),
  course(5, "plan path1"),
  course(6, "MGF 301", { professor: null, meetingTime: null, location: null }),
];

const options = catalogCourseOptions(courses);
assert.deepEqual(
  options.map((item) => item.courseCode),
  ["MGA 301", "MGA 302", "MGA 311", "MGF 301"],
  "every real course is offered, scheduled or not; PLAN placeholders are not",
);
assert.equal(findCatalogCourse(options, "mga 301")?.id, 1, "case-insensitive");
assert.equal(findCatalogCourse(options, "  MGA   302 ")?.id, 2, "spacing");
assert.equal(findCatalogCourse(options, "PLAN ELECT"), null, "placeholder");
assert.equal(findCatalogCourse(options, "MGA 30"), null, "partial code");
assert.equal(findCatalogCourse(options, ""), null, "empty input");
console.log("Manage Courses catalog option tests passed.");
