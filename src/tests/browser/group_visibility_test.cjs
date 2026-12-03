// Run only against the isolated fixture server described in group-visibility-frontend-207.md.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const backend = process.env.FLOW_BROWSER_BACKEND || "http://127.0.0.1:8080";
const frontend = process.env.FLOW_BROWSER_FRONTEND || "http://127.0.0.1:5173/";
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
      assert.equal(
        (
          await context.request.get(`${backend}/__test/session?user=${user}`)
        ).status(),
        200,
      );
      const data = await (
        await context.request.get(
          `${backend}/backend/controllers/interest-groups/groups.php`,
        )
      ).json();
      return { context, token: data.csrfToken, page: await context.newPage() };
    };
    const alice = await actor(1),
      bob = await actor(2),
      outsider = await actor(3);
    const api = async (actor, file, method = "GET", data) => {
      const response = await actor.context.request.fetch(
        `${backend}/backend/controllers/interest-groups/${file}.php`,
        {
          method,
          ...(data ? { data, headers: { "X-CSRF-Token": actor.token } } : {}),
        },
      );
      return { status: response.status(), body: await response.json() };
    };
    const check = async (name, action) => {
      await action();
      console.log("PASS", name);
    };
    const create = async (name, visibility) => {
      const page = alice.page;
      await page.goto(frontend + "#/interest-groups");
      await page
        .getByRole("button", { name: "Create Group", exact: true })
        .first()
        .click();
      const dialog = page.getByRole("dialog");
      await dialog.getByLabel("Group Name", { exact: true }).fill(name);
      await dialog
        .getByLabel("Interest / Topic", { exact: true })
        .fill("Visibility browser fixture");
      await dialog
        .getByLabel("Visibility", { exact: true })
        .selectOption(visibility);
      await dialog
        .getByRole("button", { name: "Create Group", exact: true })
        .click();
      await dialog.waitFor({ state: "hidden" });
      const group = (
        await (
          await alice.context.request.get(
            `${backend}/backend/controllers/interest-groups/groups.php?search=${encodeURIComponent(name)}`,
          )
        ).json()
      ).groups.find((g) => g.group_name === name);
      assert.equal(group.visibility, visibility);
      await page.reload();
      await page.getByRole("link", { name, exact: true }).waitFor();
      assert.match(
        await page
          .getByRole("article")
          .filter({ has: page.getByRole("link", { name, exact: true }) })
          .innerText(),
        new RegExp(visibility),
      );
      return group;
    };
    const suffix = Date.now();
    let pub, priv;
    await check(
      "Public and Private creation persist and display on cards after reload",
      async () => {
        pub = await create("Browser Public " + suffix, "Public");
        priv = await create("Browser Private " + suffix, "Private");
      },
    );
    const visit = async (actor, id, name) => {
      await actor.page.goto(frontend + "#/interest-group?group_id=" + id);
      await actor.page
        .getByRole("heading", { level: 1, name, exact: true })
        .waitFor();
    };
    await check(
      "Private requests persist across reload/new session, recover from failures, and deny content",
      async () => {
        let contentRequests = 0;
        outsider.page.on("request", (r) => {
          if (
            /\/(posts|post-comments|post-likes|members|meetups|meetup-slots|meetup-availability)\.php/.test(
              r.url(),
            )
          )
            contentRequests++;
        });
        await visit(outsider, priv.group_id, priv.group_name);
        await outsider.page
          .getByText(/Group admin approval is required/)
          .waitFor();
        assert.equal(contentRequests, 0);
        await outsider.page.route("**/memberships.php", (route) =>
          route.request().method() === "POST"
            ? route.abort()
            : route.continue(),
        );
        await outsider.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .click();
        await outsider.page.getByRole("alert").waitFor();
        assert.equal(
          await outsider.page
            .getByText("Pending admin approval", { exact: true })
            .count(),
          0,
        );
        await outsider.page.unroute("**/memberships.php");
        await outsider.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .click();
        await outsider.page
          .getByText("Pending admin approval", { exact: true })
          .waitFor();
        await outsider.page.reload();
        await outsider.page
          .getByText("Pending admin approval", { exact: true })
          .waitFor();
        await outsider.context.request.get(`${backend}/__test/session?user=3`);
        await outsider.page.reload();
        await outsider.page
          .getByText("Pending admin approval", { exact: true })
          .waitFor();
        assert.equal(
          await outsider.page
            .getByRole("button", { name: "Request to Join", exact: true })
            .count(),
          0,
        );

        assert.equal(
          await outsider.page
            .getByRole("button", { name: /Join Group|Request membership/ })
            .count(),
          0,
        );
        assert.equal(
          (
            await api(outsider, "memberships", "POST", {
              group_id: priv.group_id,
              action: "join",
            })
          ).status,
          403,
        );
        for (const file of [
          "posts",
          "members",
          "meetups",
          "meetup-slots",
          "meetup-availability",
        ]) {
          assert.equal(
            (
              await outsider.context.request.get(
                `${backend}/backend/controllers/interest-groups/${file}.php?group_id=${priv.group_id}`,
              )
            ).status(),
            403,
          );
        }
      },
    );
    await check(
      "Admin approval, failed-save retry, two-admin replay and private content access",
      async () => {
        await api(alice, "posts", "POST", {
          group_id: priv.group_id,
          body: "Approval unlocks this content",
        });
        const second = await actor(1);
        await visit(alice, priv.group_id, priv.group_name);
        await visit(second, priv.group_id, priv.group_name);
        await alice.page
          .getByRole("tab", { name: "Members", exact: true })
          .click();
        await second.page
          .getByRole("tab", { name: "Members", exact: true })
          .click();
        const queue = (
          await (
            await alice.context.request.get(
              `${backend}/backend/controllers/interest-groups/membership-requests.php?group_id=${priv.group_id}`,
            )
          ).json()
        ).requests;
        assert.equal(queue.length, 1);
        const label = "Approve " + queue[0].full_name;
        const panel = alice.page.getByRole("region", {
          name: "Membership requests",
        });
        await panel.getByRole("button", { name: label, exact: true }).waitFor();
        await alice.page.route("**/membership-requests.php", (route) =>
          route.request().method() === "POST"
            ? route.abort()
            : route.continue(),
        );
        await panel.getByRole("button", { name: label, exact: true }).click();
        await panel.getByRole("alert").waitFor();
        assert.equal(
          await panel.getByRole("button", { name: label, exact: true }).count(),
          1,
        );
        await alice.page.unroute("**/membership-requests.php");
        await panel.getByRole("button", { name: label, exact: true }).click();
        await panel
          .getByText("No pending membership requests.", { exact: true })
          .waitFor();
        await second.page
          .getByRole("button", { name: label, exact: true })
          .click();
        await second.page
          .getByText("No pending membership requests.", { exact: true })
          .waitFor();
        await outsider.page.reload();
        await outsider.page
          .getByText("Approval unlocks this content", { exact: true })
          .waitFor();
        assert.equal(
          await outsider.page
            .getByRole("region", { name: "Membership requests" })
            .count(),
          0,
        );
        const members = (
          await (
            await alice.context.request.get(
              `${backend}/backend/controllers/interest-groups/members.php?group_id=${priv.group_id}`,
            )
          ).json()
        ).members;
        assert.equal(
          members.filter((m) => m.student_id === queue[0].student_id).length,
          1,
        );
        await alice.page.route("**/membership-requests.php?*", (route) =>
          route.fulfill({
            status: 403,
            contentType: "application/json",
            body: JSON.stringify({
              success: false,
              message: "Group admin access required.",
            }),
          }),
        );
        await alice.page
          .getByRole("tab", { name: "Posts", exact: true })
          .click();
        await alice.page
          .getByRole("tab", { name: "Members", exact: true })
          .click();
        await alice.page.getByText(/Group admin access was lost/).waitFor();
        await alice.page.unroute("**/membership-requests.php?*");
        await second.context.close();
      },
    );
    await check(
      "Stale pages refresh admission policy after visibility transitions",
      async () => {
        let g = (
          await api(alice, "groups", "POST", {
            group_name: "Transition " + suffix,
            interest_name: "Testing",
            visibility: "Private",
          })
        ).body.group;
        await visit(bob, g.group_id, g.group_name);
        await bob.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .waitFor();
        g = (
          await api(alice, "groups", "PATCH", { ...g, visibility: "Public" })
        ).body.group;
        await bob.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .click();
        await bob.page
          .getByRole("button", { name: "Join Group", exact: true })
          .waitFor();
        g = (
          await api(alice, "groups", "PATCH", { ...g, visibility: "Private" })
        ).body.group;
        await bob.page
          .getByRole("button", { name: "Join Group", exact: true })
          .click();
        await bob.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .waitFor();
        assert.equal(
          await bob.page.getByText("Joined", { exact: true }).count(),
          0,
        );
      },
    );
    await check(
      "Public joining is immediate and ordinary members cannot edit visibility",
      async () => {
        await visit(bob, pub.group_id, pub.group_name);
        await bob.page
          .getByRole("button", { name: "Join Group", exact: true })
          .click();
        await bob.page.getByText("Joined", { exact: true }).waitFor();
        await bob.page.reload();
        await bob.page.getByText("Joined", { exact: true }).waitFor();
        assert.equal(
          await bob.page
            .getByRole("button", { name: "Edit group", exact: true })
            .count(),
          0,
        );
        assert.equal(
          (
            await api(bob, "groups", "PATCH", {
              group_id: pub.group_id,
              version: pub.version,
              group_name: pub.group_name,
              interest_name: pub.interest_name,
              visibility: "Private",
            })
          ).status,
          403,
        );
      },
    );
    await visit(alice, pub.group_id, pub.group_name);
    const management = alice.page.getByRole("region", {
      name: "Group management",
    });
    await check(
      "Cancel and failed visibility saves preserve saved value and keep failed draft",
      async () => {
        await alice.page
          .getByRole("button", { name: "Edit group", exact: true })
          .click();
        await management
          .getByLabel("Visibility", { exact: true })
          .selectOption("Private");
        await management
          .getByRole("button", { name: "Cancel", exact: true })
          .click();
        await alice.page
          .getByRole("button", { name: "Edit group", exact: true })
          .click();
        assert.equal(
          await management
            .getByLabel("Visibility", { exact: true })
            .inputValue(),
          "Public",
        );
        await management
          .getByLabel("Visibility", { exact: true })
          .selectOption("Private");
        await alice.page.route("**/groups.php", async (route) => {
          if (route.request().method() === "PATCH")
            await route.fulfill({
              status: 500,
              contentType: "application/json",
              body: JSON.stringify({
                success: false,
                message: "Fixture failed save",
              }),
            });
          else await route.continue();
        });
        await management
          .getByRole("button", { name: "Save group", exact: true })
          .click();
        await management
          .getByText("Fixture failed save", { exact: true })
          .waitFor();
        assert.equal(
          await management
            .getByLabel("Visibility", { exact: true })
            .inputValue(),
          "Private",
        );
        const saved = (
          await (
            await alice.context.request.get(
              `${backend}/backend/controllers/interest-groups/groups.php?group_id=${pub.group_id}`,
            )
          ).json()
        ).group;
        assert.equal(saved.visibility, "Public");
        await alice.page.unroute("**/groups.php");
      },
    );
    await check(
      "Saved visibility survives reload, preserves members and blocks outsiders",
      async () => {
        await management
          .getByRole("button", { name: "Save group", exact: true })
          .click();
        await alice.page
          .getByText("Group details saved.", { exact: true })
          .waitFor();
        await alice.page.reload();
        await alice.page
          .getByRole("heading", { name: pub.group_name, exact: true })
          .waitFor();
        assert.equal(
          (
            await (
              await alice.context.request.get(
                `${backend}/backend/controllers/interest-groups/groups.php?group_id=${pub.group_id}`,
              )
            ).json()
          ).group.visibility,
          "Private",
        );
        await visit(bob, pub.group_id, pub.group_name);
        assert.equal(
          await bob.page.getByText(/Group admin approval is required/).count(),
          0,
        );
        await visit(outsider, pub.group_id, pub.group_name);
        await outsider.page
          .getByText(/Group admin approval is required/)
          .waitFor();
      },
    );
    const post = (
      await api(alice, "posts", "POST", {
        group_id: pub.group_id,
        body: "Comment timer fixture",
      })
    ).body.post;
    assert.ok(post);
    await visit(alice, pub.group_id, pub.group_name);
    await alice.page.reload();
    await alice.page.getByRole("button", { name: /Show comments/ }).click();
    await alice.page.getByText("No comments yet.", { exact: true }).waitFor();
    await alice.page.clock.install();
    await alice.page.clock.pauseAt(new Date(Date.now() + 1000));
    const submit = async (text) => {
      await alice.page
        .getByLabel("Write a comment", { exact: true })
        .fill(text);
      await alice.page
        .getByRole("button", { name: "Post comment", exact: true })
        .click();
      await alice.page
        .getByText("Your comment is saved.", { exact: true })
        .waitFor();
    };
    await check(
      "Success notice lasts four seconds and restarts after consecutive submissions",
      async () => {
        await submit("First comment");
        await alice.page.clock.runFor(3000);
        await submit("Second comment");
        await alice.page.clock.runFor(3999);
        assert.equal(
          await alice.page
            .getByText("Your comment is saved.", { exact: true })
            .count(),
          1,
        );
        await alice.page.clock.runFor(1);
        assert.equal(
          await alice.page
            .getByText("Your comment is saved.", { exact: true })
            .count(),
          0,
        );
      },
    );
    await check(
      "Accessible comments have no list markers and retain order and counts",
      async () => {
        const list = alice.page.locator("ol.post-comment-list");
        if (process.env.FLOW_BROWSER_SCREENSHOT)
          await alice.page.screenshot({
            path: process.env.FLOW_BROWSER_SCREENSHOT,
            fullPage: true,
          });
        assert.equal(await list.getAttribute("role"), "list");
        assert.equal(
          await list.evaluate((e) => getComputedStyle(e).listStyleType),
          "none",
        );
        assert.deepEqual(
          await list.locator(".interest-group-post-body").allTextContents(),
          ["First comment", "Second comment"],
        );
        assert.equal(
          await alice.page
            .getByRole("button", { name: "Hide comments (2)", exact: true })
            .count(),
          1,
        );
      },
    );
    await check(
      "Validation and network errors remain visible beyond four seconds, retaining drafts",
      async () => {
        await alice.page
          .getByLabel("Write a comment", { exact: true })
          .fill("   ");
        await alice.page
          .getByRole("button", { name: "Post comment", exact: true })
          .click();
        const error = alice.page.locator('[id^="comment-error-"]');
        await error.waitFor();
        await alice.page.clock.runFor(5000);
        assert.ok(await error.isVisible());
        await alice.page
          .getByLabel("Write a comment", { exact: true })
          .fill("Retained failure draft");
        await alice.page.route("**/post-comments.php", (route) =>
          route.request().method() === "POST"
            ? route.abort()
            : route.continue(),
        );
        await alice.page
          .getByRole("button", { name: "Post comment", exact: true })
          .click();
        await error.waitFor();
        await alice.page.clock.runFor(5000);
        assert.ok(await error.isVisible());
        assert.equal(
          await alice.page
            .getByLabel("Write a comment", { exact: true })
            .inputValue(),
          "Retained failure draft",
        );
        await alice.page.unroute("**/post-comments.php");
        await alice.page
          .getByRole("button", { name: "Retry original comment", exact: true })
          .click();
        await alice.page
          .getByText("Your comment is saved.", { exact: true })
          .waitFor();
      },
    );
    await check(
      "Unmount cancels the notice timer; persisted comments reload in order",
      async () => {
        await alice.page.goto(frontend + "#/interest-groups");
        await alice.page.clock.runFor(5000);
        await visit(alice, pub.group_id, pub.group_name);
        await alice.page.getByRole("button", { name: /Show comments/ }).click();
        await alice.page
          .getByText("Retained failure draft", { exact: true })
          .waitFor();
        assert.equal(
          await alice.page
            .getByText("Your comment is saved.", { exact: true })
            .count(),
          0,
        );
        assert.deepEqual(
          await alice.page
            .locator("ol.post-comment-list .interest-group-post-body")
            .allTextContents(),
          ["First comment", "Second comment", "Retained failure draft"],
        );
      },
    );
    console.log("All browser visibility and comment checks passed.");
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
