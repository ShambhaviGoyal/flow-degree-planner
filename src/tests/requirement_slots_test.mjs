import assert from "node:assert/strict";
import {
  requirementCourseIds,
  requirementSlot,
} from "../frontend/pages/student-flowsheet/requirementSlots.js";
const group = {
  id: "slot",
  kind: "requirement",
  credits: 3,
  status: "required",
};
const a = { id: 1, courseCode: "APY 108", credits: 3 };
const b = { id: 2, courseCode: "APY 146", credits: 3 };
const plan = new Map([
  [1, { id: 1, status: "completed", grade: "A", gradeLocked: true }],
]);
assert.deepEqual([...requirementCourseIds({ slot: b }, { slot: a })], [2, 1]);
assert.equal(requirementSlot(group, a, plan).id, "slot");
assert.equal(requirementSlot(group, a, plan).status, "completed");
assert.equal(requirementSlot(group, a, plan).grade, "A");
assert.equal(requirementSlot(group, a, plan).credits, 3);
assert.equal(requirementSlot(group, b, plan).status, "planned");
assert.equal(requirementSlot(group, null, plan).chosenCourse, null);
assert.equal(requirementSlot(group, null, plan).status, "required");
console.log("8 requirement slot checks passed");
