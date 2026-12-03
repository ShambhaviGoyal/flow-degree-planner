// Real local #282 PHP/MySQL fixtures; never run against deployed/shared environments.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const back = process.env.FLOW_BROWSER_BACKEND || "http://127.0.0.1:8080";
const front = process.env.FLOW_BROWSER_FRONTEND || "http://127.0.0.1:5175/";
for (const url of [back, front])
  assert.ok(
    ["127.0.0.1", "localhost"].includes(new URL(url).hostname),
    "Disposable localhost fixtures required",
  );
(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.FLOW_BROWSER_CHROME
      ? { executablePath: process.env.FLOW_BROWSER_CHROME }
      : {}),
  });
  let n = 0;
  const check = async (name, fn) => {
    await fn();
    console.log("PASS", ++n, name);
  };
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
    const notices = async (w) =>
      (
        await (
          await w.context.request.get(
            back + "/backend/controllers/notifications/notifications.php",
          )
        ).json()
      ).notifications;
    const target = async (w, gid, pid) => {
      const url = front + `#/interest-group?group_id=${gid}&post_id=${pid}`;
      if (w.page.url() === url) await w.page.reload();
      else await w.page.goto(url);
      await w.page.waitForFunction(
        (id) => document.activeElement?.id === `group-post-${id}`,
        pid,
      );
      assert.equal(
        await w.page
          .getByRole("tab", { name: "Posts", exact: true })
          .getAttribute("aria-selected"),
        "true",
      );
    };
    const post = (w, id) => w.page.locator("#group-post-" + id);
    const ordinary = (
      await api(a, "posts.php", "POST", {
        group_id: 1,
        body: "Ordinary integration discussion",
      })
    ).post;
    let published, second;
    await check(
      "real publication refreshes Posts, Events and publisher bell; one pending submission; drafts survive",
      async () => {
        await a.page.goto(front + "#/interest-group?group_id=1");
        await post(a, ordinary.post_id).waitFor();
        await a.page
          .getByRole("textbox", {
            name: "Share a thought with your group",
            exact: true,
          })
          .fill("Unsent composer draft");
        await post(a, ordinary.post_id)
          .getByRole("button", { name: /Show comments/ })
          .click();
        await a.page
          .locator("#comment-draft-" + ordinary.post_id)
          .fill("Unsent comment draft");
        await a.page.getByRole("tab", { name: "Events", exact: true }).click();
        await a.page
          .getByRole("button", { name: "Publish this time", exact: true })
          .click();
        await a.page
          .getByLabel("Meeting title", { exact: true })
          .fill("Robot workshop");
        await a.page.getByLabel("Location", { exact: true }).fill("Capen 101");
        let submitted = 0;
        await a.page.route("**/interest-groups/meetups.php", async (route) => {
          if (route.request().method() === "POST") {
            submitted++;
            await new Promise((r) => setTimeout(r, 200));
          }
          await route.continue();
        });
        const saved = a.page.waitForResponse(
          (r) =>
            r.url().includes("/meetups.php") && r.request().method() === "POST",
        );
        await a.page
          .locator("form.interest-group-event-publish")
          .evaluate((form) => {
            form.requestSubmit();
            form.requestSubmit();
          });
        const response = await saved;
        assert.equal(response.status(), 201);
        published = (await response.json()).meetup;
        await a.page
          .getByText("The meetup was published.", { exact: true })
          .waitFor();
        assert.equal(submitted, 1);
        await a.page.unroute("**/interest-groups/meetups.php");
        await a.page
          .getByRole("link", { name: "Notifications, 1 unread", exact: true })
          .waitFor();
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        await post(a, published.announcement.post_id)
          .getByRole("heading", {
            name: "Robot workshop",
            exact: true,
          })
          .waitFor();
        assert.equal(
          await a.page
            .getByRole("textbox", {
              name: "Share a thought with your group",
              exact: true,
            })
            .inputValue(),
          "Unsent composer draft",
        );
        assert.equal(
          await a.page
            .locator("#comment-draft-" + ordinary.post_id)
            .inputValue(),
          "Unsent comment draft",
        );
        assert.equal(
          await post(a, published.announcement.post_id)
            .getByRole("button", { name: /Edit post|Delete post/ })
            .count(),
          0,
        );
        assert.equal(
          await post(a, ordinary.post_id)
            .getByRole("button", { name: /Edit post/ })
            .count(),
          1,
        );
      },
    );
    await check(
      "notification from another page opens and focuses exact announcement and marks read",
      async () => {
        await b.page.goto(front + "#/notifications");
        await b.page
          .locator(".notification-title")
          .filter({ hasText: "New group meetup" })
          .first()
          .waitFor();
        await b.page.getByRole("link", { name: "Open", exact: true }).click();
        await b.page.waitForFunction(
          (id) => document.activeElement?.id === `group-post-${id}`,
          published.announcement.post_id,
        );
        assert.ok(
          (
            await post(b, published.announcement.post_id).getAttribute("class")
          ).includes("interest-group-post-target"),
        );
        const item = (await notices(b))[0];
        assert.equal(item.read, true);
      },
    );
    await check(
      "same-group target and delayed posts wait for correct data rather than focusing another card",
      async () => {
        await b.page.goto(front + "#/interest-group?group_id=1");
        await post(b, ordinary.post_id).waitFor();
        await b.page.getByRole("tab", { name: "Events", exact: true }).click();
        let release;
        const gate = new Promise((r) => (release = r));
        await b.page.route("**/posts.php?group_id=1", async (route) => {
          await gate;
          await route.continue();
        });
        await b.page.evaluate(
          (hash) => (window.location.hash = hash),
          published.announcement.link,
        );
        await b.page.getByText("Loading posts...", { exact: true }).waitFor();
        assert.equal(
          await b.page.getByText(/This announcement is unavailable/).count(),
          0,
        );
        release();
        await b.page.waitForFunction(
          (id) => document.activeElement?.id === `group-post-${id}`,
          published.announcement.post_id,
        );
        await b.page.unroute("**/posts.php?group_id=1");
      },
    );
    await check(
      "failed publication preserves draft and does not manufacture announcements or unread counts",
      async () => {
        await api(a, "meetup-slots.php", "POST", {
          group_id: 1,
          starts_at: "2099-01-16T15:00:00Z",
          ends_at: "2099-01-16T16:00:00Z",
        });
        await a.page.getByRole("tab", { name: "Events", exact: true }).click();
        await a.page
          .getByRole("button", { name: "Publish this time", exact: true })
          .click();
        await a.page
          .getByLabel("Meeting title", { exact: true })
          .fill("Second workshop");
        await a.page.getByLabel("Location", { exact: true }).fill("Room 2");
        await a.page.route("**/interest-groups/meetups.php", async (route) => {
          if (route.request().method() === "POST")
            return route.fulfill({
              status: 503,
              contentType: "application/json",
              body: JSON.stringify({
                success: false,
                message: "Apply migration 055 before publishing meetups.",
              }),
            });
          await route.continue();
        });
        await a.page
          .getByRole("button", { name: "Publish meetup", exact: true })
          .click();
        await a.page
          .getByText("Apply migration 055 before publishing meetups.", {
            exact: true,
          })
          .waitFor();
        assert.equal(
          await a.page
            .getByLabel("Meeting title", { exact: true })
            .inputValue(),
          "Second workshop",
        );
        assert.equal(
          await a.page
            .getByText("The meetup was published.", { exact: true })
            .count(),
          0,
        );
        assert.equal((await notices(a)).length, 1);
        assert.equal((await api(a, "posts.php?group_id=1")).posts.length, 2);
        await a.page.unroute("**/interest-groups/meetups.php");
      },
    );
    await check(
      "second real publication and switching targets focus the correct post each time",
      async () => {
        const saved = a.page.waitForResponse(
          (r) =>
            r.url().includes("/meetups.php") && r.request().method() === "POST",
        );
        await a.page
          .getByRole("button", { name: "Publish meetup", exact: true })
          .click();
        second = (await (await saved).json()).meetup;
        await a.page
          .getByText("The meetup was published.", { exact: true })
          .waitFor();
        await b.page.evaluate(
          (hash) => (window.location.hash = hash),
          second.announcement.link,
        );
        await b.page.waitForFunction(
          (id) => document.activeElement?.id === `group-post-${id}`,
          second.announcement.post_id,
        );
        await b.page.evaluate(
          (hash) => (window.location.hash = hash),
          published.announcement.link,
        );
        await b.page.waitForFunction(
          (id) => document.activeElement?.id === `group-post-${id}`,
          published.announcement.post_id,
        );
      },
    );
    await check(
      "real replay remains one publication and notification per member",
      async () => {
        const replay = await api(a, "meetups.php", "POST", {
          group_id: 1,
          slot_id: published.slot_id,
          title: "Robot workshop",
          location: "Capen 101",
        });
        assert.equal(replay.replayed, true);
        assert.equal(
          replay.meetup.announcement.post_id,
          published.announcement.post_id,
        );
        assert.equal((await notices(a)).length, 2);
        assert.equal((await notices(b)).length, 2);
      },
    );
    await check(
      "real meetup editing and deletion refresh the same post and preserve comments",
      async () => {
        const pid = published.announcement.post_id;
        await api(a, "post-comments.php", "POST", {
          group_id: 1,
          post_id: pid,
          body: "Keep this comment",
          request_key: "announcement-browser-comment",
        });
        await a.page
          .getByRole("button", {
            name: "Edit meetup Robot workshop",
            exact: true,
          })
          .click();
        await a.page
          .getByLabel("Meeting title", { exact: true })
          .fill("Updated robot workshop");
        await a.page.getByRole("button", { name: "Save", exact: true }).click();
        await a.page
          .getByText("The meetup was updated.", { exact: true })
          .waitFor();
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        await post(a, pid)
          .getByRole("heading", { name: "Updated robot workshop", exact: true })
          .waitFor();
        await a.page.getByRole("tab", { name: "Events", exact: true }).click();
        await a.page
          .getByRole("button", {
            name: "Delete meetup Updated robot workshop",
            exact: true,
          })
          .click();
        await a.page
          .getByRole("dialog")
          .getByRole("button", { name: "Delete", exact: true })
          .click();
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        await post(a, pid).getByText("Cancelled", { exact: true }).waitFor();
        await post(a, pid)
          .getByRole("button", { name: /Show comments/ })
          .click();
        await post(a, pid)
          .getByText("Keep this comment", { exact: true })
          .waitFor();
        await target(b, 1, pid);
        await post(b, pid).getByText("Cancelled", { exact: true }).waitFor();
      },
    );
    await check(
      "malformed and missing targets report useful states without focusing an unrelated post",
      async () => {
        await b.page.goto(front + "#/interest-group?group_id=1&post_id=bad");
        await b.page.getByText(/Invalid post link/).waitFor();
        assert.notEqual(
          await b.page.evaluate(() => document.activeElement.id),
          "group-post-" + ordinary.post_id,
        );
        await b.page.goto(front + "#/interest-group?group_id=1&post_id=999999");
        await b.page.getByText(/This announcement is unavailable/).waitFor();
        assert.equal(
          await b.page.locator(".interest-group-post-target").count(),
          0,
        );
      },
    );
    await check(
      "pending/nonmember destinations never reveal private announcements",
      async () => {
        const p = (
          await api(a, "meetups.php", "POST", {
            group_id: 2,
            slot_id: 2,
            title: "Private workshop",
            location: "Private room",
          })
        ).meetup;
        for (const w of [b, c]) {
          await w.page.goto(front + p.announcement.link);
          await w.page
            .getByRole("heading", { name: "Photography Club", exact: true })
            .waitFor();
          await w.page
            .getByText(/Private group|private group/)
            .first()
            .waitFor();
          assert.equal(
            await w.page
              .locator(".interest-group-announcement-heading")
              .count(),
            0,
          );
          assert.equal(
            await w.page.getByText("Private room", { exact: true }).count(),
            0,
          );
        }
      },
    );
    await check(
      "narrow layout keeps target focus and official status readable",
      async () => {
        await b.page.setViewportSize({ width: 390, height: 844 });
        await target(b, 1, published.announcement.post_id);
        const box = await post(b, published.announcement.post_id).boundingBox();
        assert.ok(box.x >= 0 && box.x + box.width <= 392);
        if (process.env.FLOW_BROWSER_SCREENSHOT)
          await b.page.screenshot({
            path: process.env.FLOW_BROWSER_SCREENSHOT,
            fullPage: true,
          });
      },
    );
    await check(
      "target beyond 100 ordinary posts is found in the real complete collection",
      async () => {
        for (let i = 0; i < 101; i++)
          await api(a, "posts.php", "POST", {
            group_id: 1,
            body: `Disposable long collection post ${i}`,
          });
        const slot = (
          await api(a, "meetup-slots.php", "POST", {
            group_id: 1,
            starts_at: "2099-01-17T15:00:00Z",
            ends_at: "2099-01-17T16:00:00Z",
          })
        ).slot;
        await b.page.goto(front + "#/notifications");
        await b.page.locator(".notification-item").nth(1).waitFor();
        const late = (
          await api(a, "meetups.php", "POST", {
            group_id: 1,
            slot_id: slot.slot_id,
            title: "Last announcement",
            location: "Room",
          })
        ).meetup;
        await b.page.evaluate(() =>
          window.dispatchEvent(new Event("flow:notifications-changed")),
        );
        await b.page.waitForFunction(
          () => document.querySelectorAll(".notification-item").length === 3,
        );
        await api(a, "meetups.php", "POST", {
          group_id: 1,
          slot_id: slot.slot_id,
          title: "Last announcement",
          location: "Room",
        });
        await b.page.evaluate(() => window.dispatchEvent(new Event("focus")));
        await b.page.waitForFunction(
          () => document.querySelectorAll(".notification-item").length === 3,
        );
        const all = (await api(b, "posts.php?group_id=1")).posts;
        assert.ok(all.length > 100);
        await target(b, 1, late.announcement.post_id);
        await post(b, late.announcement.post_id)
          .getByRole("heading", { name: "Last announcement", exact: true })
          .waitFor();
      },
    );
    await check(
      "lost membership removes announcement destinations while ordinary Public posts remain readable",
      async () => {
        await api(b, "memberships.php", "POST", {
          group_id: 1,
          action: "leave",
        });
        await b.page.reload();
        await b.page.getByText(/This announcement is unavailable/).waitFor();
        assert.equal(
          await b.page.locator(".interest-group-announcement-heading").count(),
          0,
        );
        assert.equal(
          await b.page.locator(".interest-group-post-target").count(),
          0,
        );
        await b.page
          .getByText("Ordinary integration discussion", { exact: true })
          .waitFor();
      },
    );
    console.log("Integrated announcement browser scenarios:", n);
  } finally {
    if (process.env.FLOW_BROWSER_DEBUG_DIR) {
      const fs = require("node:fs/promises");
      await fs.mkdir(process.env.FLOW_BROWSER_DEBUG_DIR, { recursive: true });
      let i = 0;
      for (const context of browser.contexts())
        for (const page of context.pages()) {
          await fs.writeFile(
            `${process.env.FLOW_BROWSER_DEBUG_DIR}/page-${i}.txt`,
            await page
              .locator("body")
              .innerText()
              .catch(() => ""),
          );
          await page
            .screenshot({
              path: `${process.env.FLOW_BROWSER_DEBUG_DIR}/page-${i++}.png`,
            })
            .catch(() => {});
        }
    }
    await browser.close();
  }
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
