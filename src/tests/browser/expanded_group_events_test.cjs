// Real local PHP/MySQL only. Never use the fixture session router on a deployed site.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const back = process.env.FLOW_BROWSER_BACKEND || "http://127.0.0.1:8080";
const front = process.env.FLOW_BROWSER_FRONTEND || "http://127.0.0.1:5175/";
for (const u of [back, front])
  assert.ok(["127.0.0.1", "localhost"].includes(new URL(u).hostname));
(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.FLOW_BROWSER_CHROME
      ? { executablePath: process.env.FLOW_BROWSER_CHROME }
      : {}),
  });
  let n = 0;
  try {
    const actor = async (user) => {
      const context = await browser.newContext({
        viewport: { width: 1280, height: 1000 },
      });
      await context.request.get(back + "/__test/session?user=" + user);
      const token = (
        await (
          await context.request.get(
            back + "/backend/controllers/interest-groups/groups.php",
          )
        ).json()
      ).csrfToken;
      const page = await context.newPage();
      page.setDefaultTimeout(12000);
      return { context, page, token };
    };
    const a = await actor(1),
      b = await actor(2),
      c = await actor(3);
    const api = async (w, file, method = "GET", data) => {
      const r = await w.context.request.fetch(
        back + "/backend/controllers/interest-groups/" + file,
        { method, data, headers: { "X-CSRF-Token": w.token } },
      );
      const d = await r.json();
      assert.ok(d.success, JSON.stringify(d));
      return d;
    };
    const check = async (label, fn) => {
      await fn();
      console.log("PASS", ++n, label);
    };
    const publish = (
      await api(a, "meetups.php", "POST", {
        group_id: 1,
        slot_id: 1,
        title: "Robotics Showcase",
        location: "Capen 101",
      })
    ).meetup;
    const pid = publish.announcement.post_id,
      mid = publish.meetup_id;
    const ordinary = (
      await api(a, "posts.php", "POST", {
        group_id: 1,
        body: "New ordinary discussion",
      })
    ).post;
    const card = (w, id = pid) => w.page.locator("#group-post-" + id);
    const go = async (w, gid = 1, target) => {
      await w.page.goto(
        front +
          "#/interest-group?group_id=" +
          gid +
          (target ? "&post_id=" + target : ""),
      );
      await w.page
        .getByRole("heading", {
          name: gid === 1 ? "Robotics Club" : "Photography Club",
          exact: true,
        })
        .waitFor();
    };
    const tab = async (w, name) => {
      await w.page.getByRole("tab", { name, exact: true }).click();
    };
    await check(
      "newest-first posts, structured title/badge and exact notification target",
      async () => {
        await go(a, 1, pid);
        await card(a).waitFor();
        await a.page.waitForFunction(
          (id) => document.activeElement?.id === "group-post-" + id,
          pid,
        );
        const ids = await a.page
          .locator('article[id^="group-post-"]')
          .evaluateAll((es) => es.map((e) => Number(e.id.split("-").at(-1))));
        assert.deepEqual(ids, [ordinary.post_id, pid]);
        assert.equal(
          (await api(a, "posts.php?group_id=1&limit=1&offset=0")).posts[0]
            .post_id,
          ordinary.post_id,
        );
        assert.equal(
          (await api(a, "posts.php?group_id=1&limit=1&offset=1")).posts[0]
            .post_id,
          pid,
        );
        assert.equal(
          (await api(c, "posts.php?group_id=1&limit=1")).posts[0].post_id,
          ordinary.post_id,
        );

        await card(a)
          .getByRole("heading", { name: "Robotics Showcase", exact: true })
          .waitFor();
        await card(a).getByText("Event", { exact: true }).waitFor();
        assert.match(await card(a).innerText(), /10:00 - 11:00 AM EST/);
        assert.doesNotMatch(
          await card(a).innerText(),
          /America\/New_York|Official meetup:/,
        );
      },
    );
    await check(
      "zero attendee count opens keyboard-accessible empty dialog and returns focus",
      async () => {
        const count = card(a).getByRole("button", {
          name: "Attendees (0)",
          exact: true,
        });
        await count.waitFor();
        await count.click();
        await a.page
          .getByRole("dialog", { name: "Event attendees" })
          .getByText("No one has RSVPed yet.")
          .waitFor();
        await a.page.keyboard.press("Escape");
        await a.page.waitForFunction(
          () =>
            document.activeElement?.getAttribute("aria-label") ===
            "Attendees (0)",
        );
      },
    );
    await check(
      "one real post RSVP under double click, no optimistic count, synchronized Events and reload",
      async () => {
        let release,
          requests = 0;
        const gate = new Promise((r) => (release = r));
        await a.page.route("**/meetup-rsvps.php", async (route) => {
          if (route.request().method() === "POST") {
            requests++;
            await gate;
          }
          await route.continue();
        });
        const respond = card(a).getByRole("button", {
          name: "RSVP",
          exact: true,
        });
        await respond.click();
        await card(a)
          .getByRole("button", { name: "Saving RSVP...", exact: true })
          .waitFor();
        assert.equal(
          await card(a)
            .getByRole("button", { name: "Attendees (0)", exact: true })
            .count(),
          1,
        );
        await card(a)
          .getByRole("button", { name: "Saving RSVP...", exact: true })
          .evaluate((button) => button.click());
        assert.equal(requests, 1);
        release();
        await card(a)
          .getByRole("button", { name: "Attending · Cancel RSVP", exact: true })
          .waitFor();
        await a.page.unroute("**/meetup-rsvps.php");
        await tab(a, "Events");
        await a.page
          .getByRole("button", { name: "Attendees (1)", exact: true })
          .waitFor();
        await a.page
          .getByRole("button", { name: "Attendees (1)", exact: true })
          .click();
        await a.page
          .getByRole("dialog")
          .getByText("Alice Admin", { exact: true })
          .waitFor();
        await a.page
          .getByRole("button", { name: "Close attendees", exact: true })
          .click();
        await a.page
          .getByRole("button", { name: "Attending · Cancel RSVP", exact: true })
          .click();
        await a.page
          .getByRole("button", { name: "Attendees (0)", exact: true })
          .waitFor();
        await tab(a, "Posts");
        await card(a)
          .getByRole("button", { name: "RSVP", exact: true })
          .click();
        await card(a)
          .getByRole("button", { name: "Attendees (1)", exact: true })
          .waitFor();
        await a.page.reload();
        await card(a)
          .getByRole("button", { name: "Attending · Cancel RSVP", exact: true })
          .waitFor();
        const saved = await api(
          b,
          `meetup-rsvps.php?group_id=1&meetup_id=${mid}`,
        );
        assert.equal(saved.rsvp.count, 1);
        assert.equal(saved.rsvp.attending, false);
        const anotherSession = await actor(1);
        assert.equal(
          (
            await api(
              anotherSession,
              `meetup-rsvps.php?group_id=1&meetup_id=${mid}`,
            )
          ).rsvp.attending,
          true,
        );
        await anotherSession.context.close();
      },
    );
    await check(
      "failed RSVP keeps count/state; failed attendee loading offers successful retry",
      async () => {
        await a.page.route("**/meetup-rsvps.php", (route) =>
          route.request().method() === "DELETE"
            ? route.fulfill({
                status: 503,
                contentType: "application/json",
                body: JSON.stringify({
                  success: false,
                  message: "Isolated attendance failure",
                }),
              })
            : route.continue(),
        );
        await card(a)
          .getByRole("button", { name: "Attending · Cancel RSVP", exact: true })
          .click();
        await card(a)
          .getByText("Isolated attendance failure", { exact: false })
          .waitFor();
        assert.equal(
          await card(a)
            .getByRole("button", { name: "Attendees (1)", exact: true })
            .count(),
          1,
        );
        await a.page.unroute("**/meetup-rsvps.php");
        await card(a)
          .getByRole("button", { name: "Try again", exact: true })
          .click();
        await b.page.route("**/meetup-rsvps.php?*", (route) =>
          route.fulfill({
            status: 503,
            contentType: "application/json",
            body: JSON.stringify({
              success: false,
              message: "Isolated attendee load failure",
            }),
          }),
        );
        await go(b);
        await card(b)
          .getByText("Isolated attendee load failure", { exact: false })
          .waitFor();
        await b.page.unroute("**/meetup-rsvps.php?*");
        await card(b)
          .getByRole("button", { name: "Try again", exact: true })
          .click();
        await card(b)
          .getByRole("button", { name: "Attendees (1)", exact: true })
          .waitFor();
        await card(b)
          .getByRole("button", { name: "RSVP", exact: true })
          .click();
        await card(b)
          .getByRole("button", { name: "Attendees (2)", exact: true })
          .waitFor();
        await tab(b, "Events");
        await b.page
          .getByRole("button", { name: "Attending · Cancel RSVP", exact: true })
          .click();
        await b.page
          .getByRole("button", { name: "Attendees (1)", exact: true })
          .waitFor();
        await tab(b, "Posts");
      },
    );
    await check(
      "separate proposal date/time controls send exact Eastern instants and reject DST gaps/folds",
      async () => {
        await tab(a, "Events");
        const section = a.page.getByRole("region", {
          name: "Propose a meetup time",
        });
        for (const [label, value] of [
          ["Start date (ET)", "2099-02-01"],
          ["End date (ET)", "2099-02-01"],
        ])
          await section.getByLabel(label, { exact: true }).fill(value);
        await section
          .getByLabel("Start time (ET)", { exact: true })
          .selectOption("08:15");
        await section
          .getByLabel("End time (ET)", { exact: true })
          .selectOption("09:00");
        const response = a.page.waitForResponse(
          (r) =>
            r.url().includes("meetup-slots.php") &&
            r.request().method() === "POST",
        );
        await section
          .getByRole("button", { name: "Propose time", exact: true })
          .click();
        const result = await (await response).json();
        assert.equal(result.slot.starts_at, "2099-02-01T13:15:00Z");
        for (const [date, time] of [
          ["2027-03-14", "02:15"],
          ["2027-11-07", "01:15"],
        ]) {
          await section
            .getByLabel("Start date (ET)", { exact: true })
            .fill(date);
          await section.getByLabel("End date (ET)", { exact: true }).fill(date);
          await section
            .getByLabel("Start time (ET)", { exact: true })
            .selectOption(time);
          await section
            .getByLabel("End time (ET)", { exact: true })
            .selectOption("03:15");
          await section
            .getByRole("button", { name: "Propose time", exact: true })
            .click();
          await a.page
            .getByText(/Choose valid Eastern times outside/)
            .waitFor();
        }
      },
    );
    await check(
      "old event editing preserves non-quarter-hour seconds, original post position and exact details",
      async () => {
        await api(a, "meetups.php", "PATCH", {
          group_id: 1,
          meetup_id: mid,
          version: 1,
          title: "Robotics Showcase",
          location: "Capen 101",
          starts_at: "2099-01-15T15:07:19Z",
          ends_at: "2099-01-15T16:17:21Z",
        });
        await a.page.reload();
        await tab(a, "Events");
        await a.page
          .getByRole("button", {
            name: "Edit meetup Robotics Showcase",
            exact: true,
          })
          .click();
        assert.equal(
          await a.page
            .getByLabel("Start time (ET)", { exact: true })
            .first()
            .inputValue(),
          "10:07:19",
        );
        await a.page
          .getByLabel("Meeting title", { exact: true })
          .fill("Updated Robotics Showcase");
        await a.page.getByRole("button", { name: "Save", exact: true }).click();
        await a.page
          .getByRole("button", {
            name: "Edit meetup Updated Robotics Showcase",
            exact: true,
          })
          .waitFor();
        const saved = (await api(a, "meetups.php?group_id=1")).meetups.find(
          (x) => x.meetup_id === mid,
        );
        assert.equal(saved.starts_at, "2099-01-15T15:07:19Z");
        assert.equal(saved.ends_at, "2099-01-15T16:17:21Z");
        await tab(a, "Posts");
        await card(a)
          .getByRole("heading", {
            name: "Updated Robotics Showcase",
            exact: true,
          })
          .waitFor();
        assert.match(await card(a).innerText(), /10:07:19 - 11:17:21 AM EST/);
        assert.equal(
          await a.page
            .locator('article[id^="group-post-"]')
            .first()
            .getAttribute("id"),
          "group-post-" + ordinary.post_id,
        );
      },
    );
    await check(
      "event comments retain reply/edit/delete interactions with icon controls and replies survive deletion",
      async () => {
        await card(a)
          .getByRole("button", { name: /Show comments/ })
          .click();
        await card(a)
          .getByLabel("Write a comment", { exact: true })
          .fill("Event comment by Alice");
        await card(a)
          .getByRole("button", { name: "Post comment", exact: true })
          .click();
        await card(a)
          .getByText("Your comment is saved.", { exact: true })
          .waitFor();
        await b.page.reload();
        await card(b)
          .getByRole("button", { name: /Show comments/ })
          .click();
        const row = card(b)
          .locator("li[data-comment-id]")
          .filter({ hasText: "Event comment by Alice" });
        await row
          .getByRole("button", { name: "Like comment (0)", exact: true })
          .click();
        await row
          .getByRole("button", { name: "Unlike comment (1)", exact: true })
          .waitFor();
        await row.getByRole("button", { name: "Reply", exact: true }).click();
        await row.getByLabel(/Reply to Alice Admin:/).fill("Bob event reply");
        await row
          .getByRole("button", { name: "Post reply", exact: true })
          .click();
        await row.getByText("Bob event reply", { exact: true }).waitFor();
        await a.page.reload();
        await card(a)
          .getByRole("button", { name: /Show comments/ })
          .click();
        const mine = card(a)
          .locator("li[data-comment-id]")
          .filter({ hasText: "Event comment by Alice" })
          .first();
        await mine
          .getByRole("button", { name: "Edit comment", exact: true })
          .first()
          .locator("svg")
          .waitFor();
        const mineId = await mine.getAttribute("data-comment-id");
        const stableMine = card(a).locator(
          'li[data-comment-id="' + mineId + '"]',
        );
        assert.equal(
          await stableMine
            .getByRole("button", { name: "Edit comment", exact: true })
            .first()
            .locator("svg")
            .count(),
          1,
        );
        await stableMine
          .getByRole("button", { name: "Edit comment", exact: true })
          .click();
        await stableMine
          .getByLabel("Edit your comment", { exact: true })
          .fill("Edited event comment");
        await stableMine
          .getByRole("button", { name: "Save comment", exact: true })
          .click();
        await stableMine
          .getByText("Edited event comment", { exact: true })
          .waitFor();
        await stableMine
          .getByRole("button", { name: "Delete comment", exact: true })
          .click();
        await stableMine
          .getByRole("button", { name: "Confirm delete", exact: true })
          .click();
        await card(a).getByText("Comment deleted", { exact: true }).waitFor();
        await card(a).getByText("Bob event reply", { exact: true }).waitFor();
      },
    );
    await check(
      "deny failure, real denial, allowed re-request and approval regression use current private admin panel only",
      async () => {
        await a.page.route("**/membership-requests.php?*", async (route) => {
          const response = await route.fetch();
          const data = await response.json();
          delete data.actions;
          await route.fulfill({ response, json: data });
        });
        await go(a, 2);
        await tab(a, "Members");
        await a.page
          .getByRole("region", { name: "Membership requests", exact: true })
          .getByRole("button", { name: "Approve Casey Applicant", exact: true })
          .waitFor();
        assert.equal(
          await a.page
            .getByRole("button", { name: "Deny Casey Applicant", exact: true })
            .count(),
          0,
        );
        await a.page.unroute("**/membership-requests.php?*");
        await tab(a, "Posts");
        await tab(a, "Members");

        const panel = a.page.getByRole("region", {
          name: "Membership requests",
          exact: true,
        });
        await panel
          .getByRole("button", { name: "Deny Casey Applicant", exact: true })
          .waitFor();
        await a.page.route("**/membership-requests.php", (route) =>
          route.request().method() === "POST"
            ? route.fulfill({
                status: 503,
                contentType: "application/json",
                body: JSON.stringify({
                  success: false,
                  message: "Isolated deny failure",
                }),
              })
            : route.continue(),
        );
        await panel
          .getByRole("button", { name: "Deny Casey Applicant", exact: true })
          .click();
        await panel
          .getByText("Isolated deny failure", { exact: true })
          .waitFor();
        assert.equal(
          await panel
            .getByRole("button", {
              name: "Approve Casey Applicant",
              exact: true,
            })
            .count(),
          1,
        );
        await a.page.unroute("**/membership-requests.php");
        await panel
          .getByRole("button", { name: "Deny Casey Applicant", exact: true })
          .click();
        await panel
          .getByText("No pending membership requests.", { exact: true })
          .waitFor();
        await go(c, 2);
        await c.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .click();
        await c.page
          .getByText("Pending admin approval", { exact: true })
          .first()
          .waitFor();
        await tab(a, "Posts");
        await tab(a, "Members");
        await panel
          .getByRole("button", { name: "Approve Casey Applicant", exact: true })
          .click();
        await panel
          .getByText("No pending membership requests.", { exact: true })
          .waitFor();
        await a.page
          .getByRole("tabpanel", { name: "Members", exact: true })
          .getByText("2 members", { exact: true })
          .waitFor();
        await c.page.reload();
        await c.page.getByRole("tab", { name: "Posts", exact: true }).waitFor();
        assert.equal(
          await c.page
            .getByRole("region", { name: "Membership requests", exact: true })
            .count(),
          0,
        );
      },
    );
    await check(
      "cancelled event retains structured details/comments and has no active RSVP; narrow layout fits",
      async () => {
        await api(a, "meetups.php", "DELETE", {
          group_id: 1,
          meetup_id: mid,
          version: 3,
        });
        await go(a, 1, pid);
        await card(a).getByText("Cancelled", { exact: true }).waitFor();
        await card(a)
          .getByRole("heading", {
            name: "Updated Robotics Showcase",
            exact: true,
          })
          .waitFor();
        assert.match(await card(a).innerText(), /10:07:19 - 11:17:21 AM EST/);
        assert.equal(
          await card(a)
            .getByRole("button", { name: "RSVP", exact: true })
            .count(),
          0,
        );
        await card(a)
          .getByRole("button", { name: "Attendees (0)", exact: true })
          .click();
        await a.page
          .getByRole("dialog")
          .getByText("No one is attending this cancelled event.", {
            exact: true,
          })
          .waitFor();
        await a.page
          .getByRole("button", { name: "Close attendees", exact: true })
          .click();
        await a.page.screenshot({
          path: "/tmp/flow-expanded-event-desktop.png",
          fullPage: true,
        });
        await a.page.setViewportSize({ width: 390, height: 844 });
        assert.equal(
          await a.page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth,
          ),
          true,
        );
        await card(a).scrollIntoViewIfNeeded();
        await a.page.screenshot({
          path:
            process.env.FLOW_BROWSER_SCREENSHOT ||
            "/tmp/flow-expanded-event-narrow.png",
          fullPage: false,
        });
        await tab(a, "Events");
        await a.page.getByLabel("Start date (ET)", { exact: true }).waitFor();
        assert.equal(
          await a.page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth,
          ),
          true,
        );
        await a.page.screenshot({
          path: "/tmp/flow-expanded-event-fields-narrow.png",
          fullPage: true,
        });
      },
    );
    console.log("Expanded real browser scenarios:", n);
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
