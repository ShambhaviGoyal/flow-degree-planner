import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(() => vite.close());
const policy = await vite.ssrLoadModule("/lib/validation.js");
const { ValidatedInput, ValidatedTextarea, rejectInvalidForm } =
  await vite.ssrLoadModule("/components/ValidatedField.jsx");
const render = (component, props) =>
  renderToStaticMarkup(React.createElement(component, props));
test("over-limit drafts remain intact and have accessible feedback, not native truncation", () => {
  const value = "学".repeat(101);
  const html = render(ValidatedInput, { value, limit: 100, onChange() {} });
  assert.ok(html.includes(value));
  assert.match(html, /aria-invalid="true"/);
  assert.match(html, /role="alert"/);
  assert.doesNotMatch(html, /maxlength=/i);
  assert.doesNotMatch(
    render(ValidatedInput, {
      value: "学".repeat(100),
      limit: 100,
      onChange() {},
    }),
    /role="alert"/,
  );
});
test("all searches use 150 even if an old smaller limit was supplied", () => {
  const html = render(ValidatedInput, {
    type: "search",
    value: "x".repeat(151),
    maxLength: 100,
    onChange() {},
  });
  assert.match(html, /data-flow-limit="150"/);
  assert.match(html, /150 characters/);
  assert.doesNotMatch(
    render(ValidatedInput, {
      type: "search",
      value: "x".repeat(150),
      onChange() {},
    }),
    /role="alert"/,
  );
});
test("new passwords enforce byte bounds without shortening Unicode", () => {
  const value = "学".repeat(25);
  const html = render(ValidatedInput, {
    type: "password",
    value,
    limit: 72,
    onChange() {},
  });
  assert.match(html, /72 bytes/);
  assert.ok(html.includes(value));
});
test("textarea and list limits preserve the approved contracts", () => {
  assert.match(
    render(ValidatedTextarea, {
      value: "x".repeat(2001),
      limit: 2000,
      onChange() {},
    }),
    /2000 characters/,
  );
  assert.equal(policy.listError(Array(50).fill("学".repeat(100))), "");
  assert.match(policy.listError(Array(51).fill("x")), /50/);
  assert.match(policy.listError(["学".repeat(101)]), /100/);
});
test("institutional terms, not calendar year alone, govern planning", () => {
  const now = new Date("2026-11-23T17:00:00Z");
  assert.match(
    policy.termError("Spring", 2026, "planned", null, "ub", now),
    /current institutional term/,
  );
  assert.equal(policy.termError("Fall", 2026, "planned", null, "ub", now), "");
  assert.equal(
    policy.termError("Spring", 2016, "completed", null, "ub", now),
    "",
  );
  assert.match(
    policy.termError("Fall", 2015, "completed", null, "ub", now),
    /2016/,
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
    policy.currentTerm("ub", new Date("2026-12-24T05:00:00Z")).year,
    2027,
  );
  assert.equal(
    policy.currentTerm("buffalo-state", new Date("2026-12-24T05:00:00Z")).term,
    "Fall",
  );
});
test("capture rejects invalid retained drafts even on noValidate forms", () => {
  let prevented = false,
    stopped = false,
    focused = false;
  rejectInvalidForm({
    target: {
      querySelector() {
        return {
          focus() {
            focused = true;
          },
        };
      },
    },
    preventDefault() {
      prevented = true;
    },
    stopPropagation() {
      stopped = true;
    },
  });
  assert.ok(prevented && stopped && focused);
});
test("read-only and disabled values do not block unrelated edits", () => {
  for (const props of [{ readOnly: true }, { disabled: true }]) {
    assert.doesNotMatch(
      render(ValidatedInput, { value: "x".repeat(300), limit: 5, ...props }),
      /data-flow-invalid="true"/,
    );
  }
});
test("explicit asynchronous legacy baseline permits unchanged year but not replacement", () => {
  assert.doesNotMatch(
    render(ValidatedInput, {
      value: "2015",
      legacyValue: "2015",
      calendarYear: true,
      onChange() {},
    }),
    /data-flow-invalid="true"/,
  );
  assert.match(
    render(ValidatedInput, {
      value: "2014",
      legacyValue: "2015",
      calendarYear: true,
      onChange() {},
    }),
    /data-flow-invalid="true"/,
  );
});
test("catalog ranges accept both separators and reject reversed or pre-2016 years", () => {
  for (const value of ["2016-2027", "2016–2027"])
    assert.doesNotMatch(
      render(ValidatedInput, {
        value,
        calendarYear: true,
        legacyValue: "",
        onChange() {},
      }),
      /data-flow-invalid="true"/,
    );
  for (const value of ["2015-2027", "2027–2016"])
    assert.match(
      render(ValidatedInput, {
        value,
        calendarYear: true,
        legacyValue: "",
        onChange() {},
      }),
      /data-flow-invalid="true"/,
    );
});
test("schools use their own first-class-day and Eastern midnight boundaries", () => {
  assert.equal(
    policy.currentTerm("stony-brook", new Date("2027-01-05T04:59:59Z")).term,
    "Fall",
  );
  assert.equal(
    policy.currentTerm("stony-brook", new Date("2027-01-05T05:00:00Z")).term,
    "Winter",
  );
  assert.equal(
    policy.currentTerm("buffalo-state", new Date("2027-01-04T05:00:00Z")).term,
    "Winter",
  );
  assert.equal(
    policy.currentTerm("binghamton", new Date("2026-12-17T05:00:00Z")).term,
    "Winter",
  );
});
test("planning continues after May1 while retaining saved terms and completed history", () => {
  const now = new Date("2027-05-01T04:00:00Z");
  assert.equal(policy.termError("Fall", 2027, "planned", null, "ub", now), "");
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
});
test("real PlanFields accepts explicit partner school instead of UB fallback", async () => {
  globalThis.window = { location: { href: "http://127.0.0.1/app/" } };
  const { default: PlanFields } = await vite.ssrLoadModule(
    "/pages/degree-plan/PlanFields.jsx",
  );
  const { defaultPlanFields } = await vite.ssrLoadModule(
    "/pages/degree-plan/PlanFields.jsx",
  );
  const OriginalDate = globalThis.Date;
  globalThis.Date = class extends OriginalDate {
    constructor(...args) {
      super(...(args.length ? args : ["2027-01-04T17:00:00Z"]));
    }
    static now() {
      return new OriginalDate("2027-01-04T17:00:00Z").getTime();
    }
  };
  try {
    assert.equal(defaultPlanFields("stony-brook").term, "Fall");
    assert.equal(defaultPlanFields("ub").term, "Winter");
    const props = {
      value: { term: "Fall", year: "2026", status: "planned", grade: "" },
      onChange() {},
    };
    assert.doesNotMatch(
      render(PlanFields, { ...props, schoolKey: "stony-brook" }),
      /current institutional term or a later term/,
    );
    assert.match(
      render(PlanFields, { ...props, schoolKey: "ub" }),
      /current institutional term or a later term/,
    );
  } finally {
    globalThis.Date = OriginalDate;
  }
});
