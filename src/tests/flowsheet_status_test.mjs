import test from "node:test";
import assert from "node:assert/strict";
import {
  statusOf,
  STATUS_LABELS,
} from "../frontend/pages/student-flowsheet/statusPresentation.js";
for (const status of [
  "completed",
  "in-progress",
  "enrolled",
  "planned",
  "missing",
  "failed",
  "required",
]) {
  test(`preserves ${status}`, () =>
    assert.equal(
      statusOf({ status, grade: status === "completed" ? "A" : null }),
      status,
    ));
}
test("normalizes existing aliases and unknown status without granting credit", () => {
  assert.equal(statusOf({ status: " IN_PROGRESS " }), "in-progress");
  assert.equal(statusOf({ status: "unknown", scheduled: false }), "required");
  assert.equal(statusOf({ status: "unknown", scheduled: true }), "planned");
  assert.equal(statusOf(null), "required");
});
test("non-credit grades retain existing failed presentation", () => {
  for (const grade of ["F", "U", "W", "I", " f "])
    assert.equal(statusOf({ status: "completed", grade }), "failed");
  assert.equal(
    statusOf({ status: "completed", grade: "A", finalGrade: "F" }),
    "failed",
  );
  assert.equal(STATUS_LABELS.failed, "No credit earned");
});
