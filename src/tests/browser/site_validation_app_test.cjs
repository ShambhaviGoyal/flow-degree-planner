// Actual App -> actual PHP controllers -> disposable MySQL. No request mocking.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const front = process.env.FLOW_VALIDATION_APP || "http://127.0.0.1:8802";
if (!["127.0.0.1", "localhost"].includes(new URL(front).hostname))
  throw Error("Local review app only");
(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.FLOW_BROWSER_CHROME
      ? { executablePath: process.env.FLOW_BROWSER_CHROME }
      : {}),
  });
  let n = 0;
  const errors = [];
  try {
    const check = async (label, fn) => {
      await fn();
      console.log(`PASS ${++n}: ${label}`);
    };
    const context = await browser.newContext();
    await context.request.get(front + "/__review/session?actor=student");
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.on("pageerror", (e) => errors.push(e.message));
    await check(
      "actual Profile form blocks over-limit name without a POST and preserves its draft",
      async () => {
        await page.goto(front + "/#/profile");
        await page
          .getByRole("button", { name: "Edit profile", exact: true })
          .click();
        let posts = 0;
        page.on("request", (r) => {
          if (r.method() === "POST" && r.url().includes("/student-profile.php"))
            posts++;
        });
        const input = page.locator('[name="firstName"]');
        await input.fill("学".repeat(101));
        await page
          .getByRole("button", { name: "Save profile", exact: true })
          .click();
        assert.equal(await input.inputValue(), "学".repeat(101));
        assert.equal(posts, 0);
        await input.fill("Review");
      },
    );
    await check(
      "actual Profile submit and reload persist text while preserving legacy dates",
      async () => {
        await page
          .locator('[name="summary"]')
          .fill("Actual App integration summary");
        const response = page.waitForResponse(
          (r) =>
            r.url().includes("/student-profile.php") &&
            r.request().method() === "POST",
        );
        await page
          .getByRole("button", { name: "Save profile", exact: true })
          .click();
        assert.equal((await response).status(), 200);
        await page.reload();
        await page
          .getByText("Actual App integration summary", { exact: true })
          .waitFor();
        const data = await (
          await context.request.get(
            front + "/backend/controllers/student-profile/student-profile.php",
          )
        ).json();
        assert.equal(data.startedAt, "2015-01-01");
        assert.equal(data.graduationDate, "2015-12-20");
      },
    );
    await check(
      "actual student registration wizard reaches Review and creates a disposable account",
      async () => {
        const anonymous = await browser.newContext(),
          p = await anonymous.newPage();
        p.setDefaultTimeout(10000);
        p.on("pageerror", (e) => errors.push(e.message));
        await p.goto(front + "/#/register");
        const suffix = Date.now().toString();
        await p.locator("#field-email").fill(`review-${suffix}@buffalo.edu`);
        await p.locator("#field-password").fill("LocalReviewFixture123!");
        await p.getByRole("button", { name: /Continue/ }).click();
        await p.locator("#field-firstName").fill("Disposable");
        await p.locator("#field-lastName").fill("Review");
        await p.locator("#field-universityId").fill("review" + suffix);
        await p.getByRole("button", { name: /Continue/ }).click();
        await p.locator("#field-classYear").selectOption("Senior");
        await p.locator("#field-graduationSeason").selectOption("Spring");
        await p.locator("#field-graduationYear").fill("2028");
        await p.locator("#field-program-1").fill("Review Program");
        await p.locator("#field-catalog-1").fill("2016");
        await p.getByRole("button", { name: /Continue/ }).click();
        await p.getByRole("button", { name: /Review profile/ }).click();
        const response = p.waitForResponse(
          (r) =>
            r.url().includes("/student-create-account.php") &&
            r.request().method() === "POST",
        );
        await p
          .getByRole("button", { name: "Create account", exact: true })
          .click();
        const r = await response;
        assert.equal(r.status(), 201, await r.text());
        await p
          .getByRole("button", { name: "Account created ✓", exact: true })
          .waitFor();
        await anonymous.close();
      },
    );
    await check(
      "actual meetup publication remains idempotent and renders its announcement in App",
      async () => {
        const endpoint = "/backend/controllers/interest-groups/";
        const token = (
          await (
            await context.request.get(front + endpoint + "groups.php")
          ).json()
        ).csrfToken;
        const post = async (file, data) => {
          const response = await context.request.post(
            front + endpoint + file + ".php",
            { data, headers: { "X-CSRF-Token": token } },
          );
          const body = await response.json();
          assert.ok(response.ok(), JSON.stringify(body));
          return body;
        };
        const group = (
          await post("groups", {
            group_name: "QA259 local review " + Date.now(),
            interest_name: "Validation fixture",
            visibility: "Public",
          })
        ).group;
        const slot = (
          await post("meetup-slots", {
            group_id: group.group_id,
            starts_at: "2030-01-15T15:00:00Z",
            ends_at: "2030-01-15T16:00:00Z",
          })
        ).slot;
        const payload = {
          group_id: group.group_id,
          slot_id: slot.slot_id,
          title: "QA259 review announcement",
          location: "Local fixture room",
        };
        const first = await post("meetups", payload),
          again = await post("meetups", payload);
        assert.equal(first.replayed, false);
        assert.equal(again.replayed, true);
        assert.equal(
          first.meetup.announcement.post_id,
          again.meetup.announcement.post_id,
        );
        await page.goto(front + `/#/interest-group?group_id=${group.group_id}`);
        await page.getByText("Event", { exact: true }).waitFor();
        await page
          .getByText(/QA259 review announcement/)
          .first()
          .waitFor();
      },
    );
    await check(
      "actual group search keeps oversized draft out of the API then accepts a valid search",
      async () => {
        await page.goto(front + "/#/interest-groups");
        await page.getByRole("searchbox").waitFor();
        await page
          .getByText(/QA259 local review/)
          .first()
          .waitFor();
        let searches = 0;
        const observe = (r) => {
          if (r.url().includes("/groups.php") && r.method() === "GET")
            searches++;
        };
        page.on("request", observe);
        const search = page.getByRole("searchbox");
        await search.fill("x".repeat(151));
        await page.getByText(/150 characters or fewer/).waitFor();
        assert.equal(await search.inputValue(), "x".repeat(151));
        await page.waitForTimeout(550);
        assert.equal(searches, 0);
        const response = page.waitForResponse(
          (r) =>
            r.url().includes("/groups.php") && r.request().method() === "GET",
        );
        await search.fill("QA259 local review");
        assert.equal((await response).status(), 200);
        await page
          .getByText(/QA259 local review/)
          .first()
          .waitFor();
        page.off("request", observe);
      },
    );
    await check(
      "future profile changes show a nonblocking estimate notice; unrelated edits do not",
      async () => {
        const future = await browser.newContext({
          viewport: { width: 390, height: 844 },
        });
        await future.addInitScript(() => {
          const OriginalDate = Date;
          window.Date = class extends OriginalDate {
            constructor(...args) {
              super(...(args.length ? args : ["2030-11-23T17:00:00Z"]));
            }
            static now() {
              return new OriginalDate("2030-11-23T17:00:00Z").getTime();
            }
          };
        });
        await future.request.get(front + "/__review/session?actor=student");
        const p = await future.newPage();
        p.setDefaultTimeout(10000);
        p.on("pageerror", (e) => errors.push(e.message));
        await p.goto(front + "/#/profile");
        await p
          .getByRole("button", { name: "Edit profile", exact: true })
          .click();
        assert.equal(await p.locator(".flow-calendar-notice").count(), 0);
        await p.locator('[name="graduationYear"]').fill("2035");
        await p.getByText(/Flow is using estimated term boundaries/).waitFor();
        assert.equal(
          await p.locator(".flow-calendar-notice[data-flow-invalid]").count(),
          0,
        );
        const width = await p
          .locator(".flow-calendar-notice")
          .evaluate((el) => el.getBoundingClientRect().width);
        assert.ok(width <= 390, "notice fits narrow screen");
        await p.locator('[name="graduationDate"]').fill("2035-12-20");
        const response = p.waitForResponse(
          (r) =>
            r.url().includes("/student-profile.php") &&
            r.request().method() === "POST",
        );
        await p
          .getByRole("button", { name: "Save profile", exact: true })
          .click();
        assert.equal((await response).status(), 200);
        await p.reload();
        await p
          .getByRole("button", { name: "Edit profile", exact: true })
          .click();
        assert.equal(
          await p.locator('[name="graduationYear"]').inputValue(),
          "2035",
        );
        assert.equal(await p.locator(".flow-calendar-notice").count(), 0);
        await future.close();
      },
    );
    assert.deepEqual(errors, [], "No application runtime errors");
    await context.close();
    console.log(`All ${n} actual App/PHP/MySQL scenarios passed.`);
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
