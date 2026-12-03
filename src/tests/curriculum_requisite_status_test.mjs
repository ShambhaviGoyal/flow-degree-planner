import test from "node:test";
import assert from "node:assert/strict";
import { requisiteReviewMessage } from "../frontend/pages/curriculum/requisiteStatus.js";

test("missing and conditional rules do not imply prerequisite-free courses", () => {
  assert.match(
    requisiteReviewMessage({ ruleKnown: false }),
    /does not confirm/,
  );
  for (const status of ["conditional", "unverified", "placeholder"]) {
    assert.match(
      requisiteReviewMessage({
        ruleKnown: true,
        rule: {
          status,
          allOf: [],
          reviewNotes: "Placement or permission required",
        },
      }),
      /missing arrows do not confirm/,
    );
  }
});
test("structured courses retain additional conditions without suppressing arrows", () => {
  assert.match(
    requisiteReviewMessage({
      ruleKnown: true,
      rule: { status: "conditional", allOf: [{ anyOf: ["CE 318"] }] },
    }),
    /Additional catalog conditions/,
  );
  assert.equal(
    requisiteReviewMessage({
      ruleKnown: true,
      rule: { status: "none", allOf: [] },
    }),
    "",
  );
  assert.equal(
    requisiteReviewMessage({
      ruleKnown: true,
      rule: { status: "required", allOf: [{ anyOf: ["MGA 201"] }] },
    }),
    "",
  );
});
