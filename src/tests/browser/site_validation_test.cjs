// Local React fixture only: no live accounts, application records or external requests.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const url =
  process.env.FLOW_VALIDATION_FIXTURE ||
  "http://127.0.0.1:8798/src/tests/fixtures/site_validation.html";
if (!["127.0.0.1", "localhost"].includes(new URL(url).hostname))
  throw Error("Local fixture only");
(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.FLOW_BROWSER_CHROME
      ? { executablePath: process.env.FLOW_BROWSER_CHROME }
      : {}),
  });
  let checks = 0;
  const errors = [];
  try {
    const page = await browser.newPage({
      viewport: { width: 1440, height: 1000 },
    });
    page.setDefaultTimeout(7000);
    page.on("pageerror", (e) => errors.push(e.message));
    await page.addInitScript(() => {
      const Original = Date;
      class Clock extends Original {
        constructor(...a) {
          super(...(a.length ? a : ["2026-11-23T17:00:00Z"]));
        }
        static now() {
          return new Original("2026-11-23T17:00:00Z").getTime();
        }
      }
      window.Date = Clock;
    });
    await page.goto(url);
    await page
      .getByRole("heading", { name: "Local validation fixture" })
      .waitFor();
    const check = async (label, fn) => {
      await fn();
      console.log(`PASS ${++checks}: ${label}`);
    };
    await check(
      "over-limit Unicode is retained; keyboard submit is blocked until corrected",
      async () => {
        const input = page.getByRole("textbox", { name: "Name", exact: true });
        await input.fill("学".repeat(101));
        await input.press("Enter");
        assert.equal(await input.inputValue(), "学".repeat(101));
        assert.equal(await page.getByLabel("Name saved").textContent(), "");
        await input.fill("学".repeat(100));
        await page
          .getByRole("button", { name: "Save Name", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Name saved").textContent(),
          "学".repeat(100),
        );
      },
    );
    await check(
      "search rejects 151 without truncation and saves 150",
      async () => {
        const input = page.getByRole("searchbox");
        await input.fill("x".repeat(151));
        await page
          .getByRole("button", { name: "Save Search", exact: true })
          .click();
        assert.equal(await input.inputValue(), "x".repeat(151));
        assert.equal(await page.getByLabel("Search saved").textContent(), "");
        await input.fill("x".repeat(150));
        await page
          .getByRole("button", { name: "Save Search", exact: true })
          .click();
        assert.equal(
          (await page.getByLabel("Search saved").textContent()).length,
          150,
        );
      },
    );
    await check("new date/year reject 2015 and accept 2016", async () => {
      for (const [label, a, b] of [
        ["New date", "2015-12-31", "2016-01-01"],
        ["New year", "2015", "2016"],
      ]) {
        const input = page.getByLabel(label, { exact: true });
        await input.fill(a);
        await page
          .getByRole("button", { name: `Save ${label}`, exact: true })
          .click();
        assert.equal(await page.getByLabel(`${label} saved`).textContent(), "");
        await input.fill(b);
        await page
          .getByRole("button", { name: `Save ${label}`, exact: true })
          .click();
        assert.equal(await page.getByLabel(`${label} saved`).textContent(), b);
      }
    });
    await check(
      "unchanged legacy date saves; invalid replacement does not overwrite it",
      async () => {
        await page
          .getByRole("button", { name: "Save Legacy date", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Legacy date saved").textContent(),
          "2015-12-31",
        );
        await page
          .getByLabel("Legacy date", { exact: true })
          .fill("2014-12-31");
        await page
          .getByRole("button", { name: "Save Legacy date", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Legacy date saved").textContent(),
          "2015-12-31",
        );
      },
    );
    await check(
      "earlier today is rejected and future Eastern scheduling is accepted",
      async () => {
        const input = page.getByLabel("Schedule", { exact: true });
        await input.fill("2026-11-23T10:00");
        await page
          .getByRole("button", { name: "Save Schedule", exact: true })
          .click();
        assert.equal(await page.getByLabel("Schedule saved").textContent(), "");
        await input.fill("2026-11-23T13:00");
        await page
          .getByRole("button", { name: "Save Schedule", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Schedule saved").textContent(),
          "2026-11-23T13:00",
        );
      },
    );
    await check(
      "past planned term fails; historical completed course succeeds",
      async () => {
        await page.getByLabel(/Semester/).selectOption("Spring");
        await page
          .getByRole("button", { name: "Save plan", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Result", { exact: true }).textContent(),
          "",
        );
        await page.getByLabel("Year", { exact: true }).fill("2016");
        await page.getByLabel(/Status/).selectOption("completed");
        await page.getByLabel(/Final grade/).selectOption("A");
        await page
          .getByRole("button", { name: "Save plan", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Result", { exact: true }).textContent(),
          "plan:2016",
        );
      },
    );
    await check(
      "narrow layout keeps validation feedback and controls in view",
      async () => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page
          .getByRole("textbox", { name: "Name", exact: true })
          .fill("x".repeat(101));
        assert.ok(
          await page
            .getByText("Your input has not been shortened.", { exact: false })
            .first()
            .isVisible(),
        );
        assert.ok(
          await page
            .getByRole("button", { name: "Save Name", exact: true })
            .isVisible(),
        );
      },
    );
    await check(
      "async loaded legacy year and read-only profile value allow unrelated save",
      async () => {
        await page
          .getByRole("button", { name: "Load legacy year", exact: true })
          .click();
        await page
          .getByRole("button", { name: "Save loaded year", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Loaded year result").textContent(),
          "2015",
        );
        await page
          .getByLabel("Loaded legacy year", { exact: true })
          .fill("2014");
        await page
          .getByRole("button", { name: "Save loaded year", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Loaded year result").textContent(),
          "2015",
        );
      },
    );
    await check(
      "actual AdvisorSummaryEditor Publish cannot bypass validation",
      async () => {
        await page
          .getByLabel("Summary", { exact: true })
          .fill("x".repeat(10001));
        await page
          .getByRole("button", { name: "Publish summary", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Loaded year result").textContent(),
          "2015",
        );
        await page.locator("#meeting-summary-body").fill("Reviewed summary");
        await page
          .getByRole("button", { name: "Publish summary", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Loaded year result").textContent(),
          "publish",
        );
      },
    );
    await check(
      "actual PartnerAudit rejects oversized serialized JSON without losing the draft",
      async () => {
        const groups = Array.from({ length: 80 }, () => ({
          name: "学".repeat(160),
          options: [{ courses: ["ABC 101"] }],
        }));
        const draft = JSON.stringify(groups);
        const field = page.getByRole("textbox", {
          name: "Requirement groups",
          exact: true,
        });
        await field.fill(draft);
        await page
          .getByRole("button", { name: "Save requirements", exact: true })
          .click();
        assert.equal(await field.inputValue(), draft);
        assert.equal(
          await page.getByLabel("Loaded year result").textContent(),
          "publish",
        );
        await page.getByText(/audit request must be 32 KiB/).waitFor();
        await field.fill(
          JSON.stringify([
            { name: "Requirement", options: [{ courses: ["ABC 101"] }] },
          ]),
        );
        await page
          .getByRole("button", { name: "Save requirements", exact: true })
          .click();
        assert.equal(
          await page.getByLabel("Loaded year result").textContent(),
          "audit-saved",
        );
      },
    );
    assert.deepEqual(errors, [], "No component runtime errors");
    console.log(`All ${checks} local browser validation scenarios passed.`);
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
