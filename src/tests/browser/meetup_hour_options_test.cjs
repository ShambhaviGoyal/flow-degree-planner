// Actual App, selectors and submission paths against disposable local PHP/MySQL.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const front = process.env.FLOW_VALIDATION_APP || "http://127.0.0.1:8802";
assert.ok(["localhost", "127.0.0.1"].includes(new URL(front).hostname));
(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.FLOW_BROWSER_CHROME
      ? { executablePath: process.env.FLOW_BROWSER_CHROME }
      : {}),
  });
  let checks = 0;
  try {
    const context = await browser.newContext({ timezoneId: "Asia/Tokyo" });
    await context.request.get(front + "/__review/session?actor=student");
    const root = front + "/backend/controllers/interest-groups/";
    const token = (
      await (await context.request.get(root + "groups.php")).json()
    ).csrfToken;
    const created = await context.request.post(root + "groups.php", {
      data: {
        group_name: "QA259 exact hours local only",
        interest_name: "Local test",
        visibility: "Public",
      },
      headers: { "X-CSRF-Token": token },
    });
    assert.equal(created.status(), 201);
    const gid = (await created.json()).group.group_id;
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    const errors = [];
    page.on("pageerror", (e) => errors.push(e.message));
    await page.goto(front + `/#/interest-group?group_id=${gid}`);
    await page.getByRole("tab", { name: "Events", exact: true }).click();
    const pairs = [
      ["00:00", "00:15"],
      ["11:00", "12:00"],
      ["12:00", "13:00"],
      ["13:00", "14:00"],
      ["13:15", "14:15"],
      ["13:30", "14:30"],
      ["13:45", "14:45"],
      ["23:45", "00:00"],
    ];
    const utc = (time, date = "2099-01-15") =>
      new Date(Date.parse(`${date}T${time}:00Z`) + 5 * 3600000)
        .toISOString()
        .replace(".000Z", "Z");
    const check = async (label, run) => {
      await run();
      console.log(`PASS ${++checks}: ${label}`);
    };
    let noonSlot, meetup;
    await check(
      "proposal start/end preserve all requested hour/minute options after rerenders and send exact ET instants",
      async () => {
        for (const [start, end] of pairs) {
          const endDate = end === "00:00" ? "2099-01-16" : "2099-01-15";
          await page.locator("#group-event-start-date").fill("2099-01-15");
          await page.locator("#group-event-end-date").fill(endDate);
          const a = page.locator("#group-event-start-time"),
            b = page.locator("#group-event-end-time");
          await a.selectOption(start);
          await b.selectOption(end);
          await page.locator("#group-event-start-date").fill("2099-01-16");
          await page.locator("#group-event-start-date").fill("2099-01-15");
          assert.equal(await a.inputValue(), start);
          assert.equal(await b.inputValue(), end);
          assert.doesNotMatch(
            await a.locator("option:checked").textContent(),
            /undefined|saved time/,
          );
          assert.doesNotMatch(
            await b.locator("option:checked").textContent(),
            /undefined|saved time/,
          );
          const pending = page.waitForResponse(
            (r) =>
              r.url().includes("/meetup-slots.php") &&
              r.request().method() === "POST",
          );
          await page
            .getByRole("button", { name: "Propose time", exact: true })
            .click();
          const response = await pending;
          assert.equal(response.status(), 201);
          const payload = response.request().postDataJSON(),
            body = await response.json();
          assert.equal(payload.starts_at, utc(start));
          assert.equal(payload.ends_at, utc(end, endDate));
          assert.equal(body.slot.starts_at, payload.starts_at);
          assert.equal(body.slot.ends_at, payload.ends_at);
          if (start === "12:00") noonSlot = body.slot;
        }
      },
    );
    await check(
      "publishing the noon proposal preserves noon-to-1PM without a separate time selector",
      async () => {
        const card = page.locator(`[data-slot-id="${noonSlot.slot_id}"]`);
        await card
          .getByRole("button", { name: "Publish this time", exact: true })
          .click();
        await card
          .getByLabel("Meeting title", { exact: true })
          .fill("QA259 exact-hour meetup");
        await card
          .getByLabel("Location", { exact: true })
          .fill("Local fixture");
        const pending = page.waitForResponse(
          (r) =>
            r.url().includes("/meetups.php") && r.request().method() === "POST",
        );
        await card
          .getByRole("button", { name: "Publish meetup", exact: true })
          .click();
        const response = await pending;
        assert.equal(response.status(), 201);
        meetup = (await response.json()).meetup;
        assert.equal(meetup.starts_at, utc("12:00"));
        assert.equal(meetup.ends_at, utc("13:00"));
      },
    );
    await check(
      "editing start/end preserves quarter hours across rerenders, PATCH, reload and reopening",
      async () => {
        for (const [start, end] of pairs) {
          const card = page.locator(`[data-meetup-id="${meetup.meetup_id}"]`);
          await card
            .getByRole("button", {
              name: "Edit meetup QA259 exact-hour meetup",
              exact: true,
            })
            .click();
          const a = card.getByLabel("Start time (ET)", { exact: true }),
            b = card.getByLabel("End time (ET)", { exact: true });
          await a.selectOption(start);
          await b.selectOption(end);
          await card
            .getByLabel("Start date (ET)", { exact: true })
            .fill("2099-01-15");
          const endDate = end === "00:00" ? "2099-01-16" : "2099-01-15";
          await card.getByLabel("End date (ET)", { exact: true }).fill(endDate);
          assert.equal(await a.inputValue(), start);
          assert.equal(await b.inputValue(), end);
          const pending = page.waitForResponse(
            (r) =>
              r.url().includes("/meetups.php") &&
              r.request().method() === "PATCH",
          );
          await card.getByRole("button", { name: "Save", exact: true }).click();
          const response = await pending;
          assert.equal(response.status(), 200);
          const payload = response.request().postDataJSON();
          assert.equal(payload.starts_at, utc(start));
          assert.equal(payload.ends_at, utc(end, endDate));
          meetup = (await response.json()).meetup;
          await card
            .getByRole("button", {
              name: "Edit meetup QA259 exact-hour meetup",
              exact: true,
            })
            .waitFor();
          await page.reload();
          await page.getByRole("tab", { name: "Events", exact: true }).click();
          await card
            .getByRole("button", {
              name: "Edit meetup QA259 exact-hour meetup",
              exact: true,
            })
            .click();
          assert.equal(await a.inputValue(), start);
          assert.equal(await b.inputValue(), end);
          await card
            .getByRole("button", { name: "Cancel", exact: true })
            .click();
        }
      },
    );
    await check(
      "legitimate saved off-grid seconds remain unchanged during an unrelated edit",
      async () => {
        const response = await context.request.patch(root + "meetups.php", {
          headers: { "X-CSRF-Token": token },
          data: {
            ...meetup,
            group_id: gid,
            starts_at: "2099-01-15T15:07:19Z",
            ends_at: "2099-01-15T16:17:21Z",
          },
        });
        assert.equal(response.status(), 200);
        await page.reload();
        await page.getByRole("tab", { name: "Events", exact: true }).click();
        const card = page.locator(`[data-meetup-id="${meetup.meetup_id}"]`);
        await card
          .getByRole("button", {
            name: "Edit meetup QA259 exact-hour meetup",
            exact: true,
          })
          .click();
        const a = card.getByLabel("Start time (ET)", { exact: true }),
          b = card.getByLabel("End time (ET)", { exact: true });
        assert.equal(await a.inputValue(), "10:07:19");
        assert.equal(await b.inputValue(), "11:17:21");
        assert.match(
          await a.locator("option:checked").textContent(),
          /10:07:19 AM \(saved time\)/,
        );
        await card
          .locator(`#meetup-location-${meetup.meetup_id}`)
          .fill("Local fixture updated");
        const pending = page.waitForResponse(
          (r) =>
            r.url().includes("/meetups.php") &&
            r.request().method() === "PATCH",
        );
        await card.getByRole("button", { name: "Save", exact: true }).click();
        const saved = await pending;
        assert.equal(saved.status(), 200);
        const payload = saved.request().postDataJSON();
        assert.equal(payload.starts_at, "2099-01-15T15:07:19Z");
        assert.equal(payload.ends_at, "2099-01-15T16:17:21Z");
      },
    );
    assert.deepEqual(errors, []);
    await context.close();
    console.log(
      `All ${checks} exact-hour application/PHP/MySQL scenarios passed.`,
    );
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
