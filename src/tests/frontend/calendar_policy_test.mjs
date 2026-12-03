import test, { after } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
const calendar = JSON.parse(
  readFileSync(
    new URL("../../backend/config/academic-calendar.json", import.meta.url),
  ),
);
const cases = JSON.parse(
  readFileSync(
    new URL("../fixtures/calendar_policy_cases.json", import.meta.url),
  ),
);
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(() => vite.close());
const policy = await vite.ssrLoadModule("/lib/validation.js");
for (const school of Object.keys(calendar.schools)) {
  test(`${school}: verified and estimated seasonal/midnight boundaries through2100`, () => {
    for (const item of cases.filter((item) => item.school === school)) {
      const config = structuredClone(calendar);
      config.schools[school].terms.push(...(item.overrides ?? []));
      const actual = policy.calculateCurrentTerm(
        config,
        school,
        new Date(item.now),
      );
      for (const [key, value] of Object.entries(item.expected))
        assert.equal(actual[key], value, `${item.label}: ${key}`);
    }
  });
}
test("all four seasons have sourced seeds and no feature expiry", () => {
  assert.equal("validUntil" in calendar, false);
  for (const school of Object.values(calendar.schools))
    for (const term of ["Winter", "Spring", "Summer", "Fall"]) {
      assert.ok(school.terms.some((row) => row.term === term));
      if (term === "Summer")
        assert.ok(
          school.terms.some(
            (row) => row.term === term && row.source?.startsWith("https://"),
          ),
        );
    }
});
test("future current-term checks continue without relaxing 2016 or saved-record checks", () => {
  for (const year of [2027, 2030, 2040, 2100]) {
    const now = new Date(`${year}-11-23T17:00:00Z`),
      current = policy.currentTerm("ub", now);
    assert.equal(
      policy.termError(current.term, current.year, "planned", null, "ub", now),
      "",
    );
    assert.match(
      policy.termError("Fall", year - 1, "planned", null, "ub", now),
      /current institutional term/,
    );
    assert.equal(
      policy.termError(
        "Fall",
        2015,
        "completed",
        { term: "Fall", year: 2015, status: "completed" },
        "ub",
        now,
      ),
      "",
    );
    assert.equal(
      policy.termError("Spring", 2016, "completed", null, "ub", now),
      "",
    );
    assert.match(
      policy.termError(
        "Fall",
        2014,
        "completed",
        { term: "Fall", year: 2015, status: "completed" },
        "ub",
        now,
      ),
      /2016/,
    );
  }
});
test("notice is informational, relevant, and includes uncertainty in the next boundary", async () => {
  globalThis.window = { location: { href: "http://127.0.0.1/app/" } };
  const { default: Notice } = await vite.ssrLoadModule(
    "/components/CalendarEstimateNotice.jsx",
  );
  const render = (props) =>
    renderToStaticMarkup(React.createElement(Notice, props));
  assert.equal(
    render({ schoolKey: "ub", now: new Date("2027-05-01T04:00:00Z") }),
    "",
  );
  assert.match(
    render({
      schoolKey: "buffalo-state",
      now: new Date("2027-05-01T04:00:00Z"),
    }),
    /estimated term boundaries/,
  );
  const html = render({
    schoolKey: "ub",
    now: new Date("2030-11-23T17:00:00Z"),
  });
  assert.match(html, /role="status"/);
  assert.doesNotMatch(html, /data-flow-invalid|role="alert"/);
  assert.equal(
    render({
      schoolKey: "ub",
      active: false,
      now: new Date("2030-11-23T17:00:00Z"),
    }),
    "",
  );
  assert.equal(policy.requiresCurrentTerm("Fall", 2015, "completed"), false);
  assert.equal(
    policy.requiresCurrentTerm("Fall", 2015, "planned", {
      term: "Fall",
      year: 2015,
      status: "planned",
    }),
    false,
  );
  assert.equal(policy.requiresCurrentTerm("Fall", 2030, "planned"), true);
});
