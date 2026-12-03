// Local isolated fixture server only; see group-visibility-frontend-207.md.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const back = process.env.FLOW_BROWSER_BACKEND || "http://127.0.0.1:8080",
  front = process.env.FLOW_BROWSER_FRONTEND || "http://127.0.0.1:5173/";
(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.FLOW_BROWSER_CHROME
      ? { executablePath: process.env.FLOW_BROWSER_CHROME }
      : {}),
  });
  try {
    const actor = async (user) => {
      const context = await browser.newContext({
        viewport: { width: 1280, height: 1000 },
      });
      await context.request.get(`${back}/__test/session?user=${user}`);
      const token = (
        await (
          await context.request.get(
            `${back}/backend/controllers/interest-groups/groups.php`,
          )
        ).json()
      ).csrfToken;
      return { context, token, page: await context.newPage(), loads: 0 };
    };
    const a = await actor(1),
      b = await actor(2),
      c = await actor(3);
    const api = async (w, file, method, data) => {
      const r = await w.context.request.fetch(
        `${back}/backend/controllers/interest-groups/${file}.php`,
        { method, data, headers: { "X-CSRF-Token": w.token } },
      );
      const d = await r.json();
      assert.ok(d.success, JSON.stringify(d));
      return d;
    };
    for (const w of [a, b, c])
      w.page.on("request", (r) => {
        if (
          r.url().includes("/membership-requests.php") &&
          r.method() === "GET"
        )
          w.loads++;
      });
    const create = async (visibility) =>
      (
        await api(a, "groups", "POST", {
          group_name: "Panel " + visibility + " " + Date.now(),
          interest_name: "Testing",
          visibility,
        })
      ).group;
    let pub = await create("Public"),
      priv = await create("Private");
    const visit = async (w, g) => {
      await w.page.goto(front + "#/interest-group?group_id=" + g.group_id);
      await w.page
        .getByRole("heading", { name: g.group_name, exact: true })
        .waitFor();
    };
    const panel = (w) =>
      w.page.getByRole("region", { name: "Membership requests", exact: true });
    const members = async (w) => {
      await w.page.getByRole("tab", { name: "Members", exact: true }).click();
      await w.page
        .locator("#group-members-panel")
        .waitFor({ state: "visible" });
    };
    const check = async (name, fn) => {
      await fn();
      console.log("PASS", name);
    };
    await check(
      "Public admin never displays or fetches requests on any tab",
      async () => {
        await visit(a, pub);
        for (const tab of ["Members", "Events", "Posts"]) {
          await a.page.getByRole("tab", { name: tab, exact: true }).click();
          await a.page
            .getByRole("tabpanel", { name: tab, exact: true })
            .waitFor({ state: "visible" });
          assert.equal(await panel(a).count(), 0);
        }
        assert.equal(a.loads, 0);
      },
    );
    await check(
      "Private nonmember and pending applicant have no review fetch or controls",
      async () => {
        await visit(c, priv);
        await c.page.reload();
        assert.equal(await panel(c).count(), 0);
        await api(c, "memberships", "POST", {
          group_id: priv.group_id,
          action: "request",
        });
        await c.page.reload();
        await c.page
          .getByText("Pending admin approval", { exact: true })
          .waitFor();
        assert.equal(c.loads, 0);
      },
    );
    await check(
      "Private admin auto-loads only in Members, below directory, and revisits reload",
      async () => {
        await visit(a, priv);
        assert.equal(a.loads, 0);
        assert.equal(await panel(a).count(), 0);
        await members(a);
        await panel(a)
          .getByRole("button", { name: /^Approve / })
          .waitFor();
        assert.equal(a.loads, 1);
        assert.equal(
          await a.page
            .locator(
              "#group-members-panel .interest-group-member-list + .interest-group-requests",
            )
            .count(),
          1,
        );
        assert.equal(
          await a.page
            .getByRole("button", { name: "Refresh requests", exact: true })
            .count(),
          0,
        );
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        assert.equal(await panel(a).count(), 0);
        await members(a);
        await panel(a)
          .getByRole("button", { name: /^Approve / })
          .waitFor();
        assert.equal(a.loads, 2);
      },
    );
    await check(
      "Layout has padded responsive rows on desktop and narrow screens",
      async () => {
        assert.equal(
          await panel(a).evaluate((e) => getComputedStyle(e).paddingTop),
          "24px",
        );
        await a.page.screenshot({
          path: "/tmp/flow216-panel/desktop.png",
          fullPage: true,
        });
        await a.page.setViewportSize({ width: 390, height: 900 });
        assert.equal(
          await panel(a).evaluate((e) => getComputedStyle(e).paddingTop),
          "20px",
        );
        assert.equal(
          await panel(a)
            .locator("li")
            .evaluate((e) => getComputedStyle(e).flexDirection),
          "column",
        );
        assert.equal(
          await a.page.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
          ),
          true,
        );
        await a.page.screenshot({
          path: "/tmp/flow216-panel/narrow.png",
          fullPage: true,
        });
        await a.page.setViewportSize({ width: 1280, height: 1000 });
      },
    );
    await check(
      "Approval removes applicant and updates member directory automatically",
      async () => {
        await panel(a)
          .getByRole("button", { name: /^Approve / })
          .click();
        await panel(a)
          .getByText("No pending membership requests.", { exact: true })
          .waitFor();
        assert.equal(
          await a.page.locator(".interest-group-member-list > li").count(),
          2,
        );
        await visit(c, priv);
        await c.page.reload();
        await c.page
          .getByRole("tab", { name: "Members", exact: true })
          .waitFor();
        await members(c);
        assert.equal(await panel(c).count(), 0);
        assert.equal(c.loads, 0);
      },
    );
    await check(
      "Failed automatic load provides only an error-specific working retry",
      async () => {
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        await a.page.route("**/membership-requests.php?*", (route) =>
          route.fulfill({
            status: 500,
            contentType: "application/json",
            body: JSON.stringify({
              success: false,
              message: "Fixture load failure",
            }),
          }),
        );
        await members(a);
        await panel(a)
          .getByText("Fixture load failure", { exact: true })
          .waitFor();
        await a.page.unroute("**/membership-requests.php?*");
        await panel(a)
          .getByRole("button", { name: "Try again", exact: true })
          .click();
        await panel(a)
          .getByText("No pending membership requests.", { exact: true })
          .waitFor();
        assert.equal(
          await panel(a)
            .getByRole("button", { name: "Try again", exact: true })
            .count(),
          0,
        );
      },
    );
    await check(
      "Visibility changes hide review, preserve applicants, and revalidate on return",
      async () => {
        await api(b, "memberships", "POST", {
          group_id: priv.group_id,
          action: "request",
        });
        const latest = (
          await (
            await a.context.request.get(
              `${back}/backend/controllers/interest-groups/groups.php?group_id=${priv.group_id}`,
            )
          ).json()
        ).group;
        await api(a, "groups", "PATCH", { ...latest, visibility: "Public" });
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        const count = a.loads;
        await members(a);
        assert.equal(await panel(a).count(), 0);
        assert.equal(a.loads, count);
        const pending = (
          await (
            await a.context.request.get(
              `${back}/backend/controllers/interest-groups/groups.php?group_id=${priv.group_id}`,
            )
          ).json()
        ).group;
        await api(a, "groups", "PATCH", { ...pending, visibility: "Private" });
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        await members(a);
        await panel(a)
          .getByRole("button", { name: /^Approve / })
          .waitFor();
      },
    );
    await check(
      "Late response after leaving Members cannot restore panel",
      async () => {
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        let release, started;
        const gate = new Promise((r) => (release = r)),
          seen = new Promise((r) => (started = r));
        await a.page.route("**/membership-requests.php?*", async (route) => {
          const response = await route.fetch();
          started();
          await gate;
          try {
            await route.fulfill({ response });
          } catch {}
        });
        await members(a);
        await seen;
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        release();
        await a.page.unroute("**/membership-requests.php?*");
        assert.equal(await panel(a).count(), 0);
      },
    );
    await check(
      "Late responses cannot restore review after local visibility or admin changes",
      async () => {
        let release, started;
        const gate = new Promise((r) => (release = r)),
          seen = new Promise((r) => (started = r));
        await a.page.route("**/membership-requests.php?*", async (route) => {
          const response = await route.fetch();
          started();
          await gate;
          try {
            await route.fulfill({ response });
          } catch {}
        });
        await members(a);
        await seen;
        await a.page
          .getByRole("button", { name: "Edit group", exact: true })
          .click();
        await a.page
          .getByLabel("Visibility", { exact: true })
          .selectOption("Public");
        await a.page
          .getByRole("button", { name: "Save group", exact: true })
          .click();
        await a.page
          .getByText("Group details saved.", { exact: true })
          .waitFor();
        assert.equal(await panel(a).count(), 0);
        release();
        await a.page.unroute("**/membership-requests.php?*");
        const saved = (
          await (
            await a.context.request.get(
              `${back}/backend/controllers/interest-groups/groups.php?group_id=${priv.group_id}`,
            )
          ).json()
        ).group;
        await api(a, "groups", "PATCH", { ...saved, visibility: "Private" });
        await api(a, "member-roles", "POST", {
          group_id: priv.group_id,
          student_id: 103,
          role: "admin",
        });
        await api(c, "member-roles", "POST", {
          group_id: priv.group_id,
          student_id: 101,
          role: "member",
        });
        await a.page.getByRole("tab", { name: "Posts", exact: true }).click();
        const count = a.loads;
        await members(a);
        assert.equal(await panel(a).count(), 0);
        assert.equal(a.loads, count);
      },
    );
    console.log("All request panel scenarios passed.");
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
