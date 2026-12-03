import assert from "node:assert/strict";
import test from "node:test";
import { partnerLoginError, partnerSchools } from "../frontend/pages/partner-login/schools.js";

test("each of the three schools accepts its own domain", () => {
  assert.equal(Object.keys(partnerSchools).length, 3);
  for (const [school, { domain }] of Object.entries(partnerSchools)) {
    assert.equal(partnerLoginError(school, ` Student@${domain.toUpperCase()} `), "");
  }
});

test("rejects UB, invalid school keys and mismatched or deceptive domains", () => {
  for (const [school, email] of [
    ["", "student@binghamton.edu"], ["ub", "student@buffalo.edu"],
    ["__proto__", "student@binghamton.edu"],
    ["binghamton", "student@stonybrook.edu"],
    ["stony-brook", "student@stonybrook.edu.example.com"],
    ["buffalo-state", "student@@buffalostate.edu"],
  ]) assert.notEqual(partnerLoginError(school, email), "");
});
