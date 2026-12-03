// Uses the isolated session fixture server; never run against a deployed site.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const backend = process.env.FLOW_BROWSER_BACKEND || "http://127.0.0.1:8080",
  frontend = process.env.FLOW_BROWSER_FRONTEND || "http://127.0.0.1:5173/";
(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.FLOW_BROWSER_CHROME
      ? { executablePath: process.env.FLOW_BROWSER_CHROME }
      : {}),
  });
  try {
    const actor = async (user) => {
      const context = await browser.newContext();
      await context.request.get(`${backend}/__test/session?user=${user}`);
      const token = (
        await (
          await context.request.get(
            `${backend}/backend/controllers/interest-groups/groups.php`,
          )
        ).json()
      ).csrfToken;
      return { context, token, page: await context.newPage() };
    };
    const a = await actor(1),
      b = await actor(2);
    const api = async (w, file, data) => {
      const response = await w.context.request.post(
        `${backend}/backend/controllers/interest-groups/${file}.php`,
        { data, headers: { "X-CSRF-Token": w.token } },
      );
      const body = await response.json();
      assert.ok(body.success, JSON.stringify(body));
      return body;
    };
    const g = (
        await api(a, "groups", {
          group_name: "Comment browser " + Date.now(),
          interest_name: "Testing",
          visibility: "Public",
        })
      ).group,
      gid = g.group_id;
    await api(b, "memberships", { group_id: gid, action: "join" });
    const post = (
        await api(a, "posts", { group_id: gid, body: "Comment browser post" })
      ).post,
      pid = post.post_id;
    const top = async (w, body, key) =>
      (
        await api(w, "post-comments", {
          group_id: gid,
          post_id: pid,
          body,
          request_key: key,
        })
      ).comment;
    const one = await top(a, "Alice original", "a"),
      two = await top(b, "Bob original", "b");
    const open = async (w) => {
      await w.page.goto(frontend + "#/interest-group?group_id=" + gid);
      await w.page.reload();
      await w.page.getByRole("button", { name: /Show comments/ }).click();
      await w.page.locator(`li[data-comment-id="${one.comment_id}"]`).waitFor();
    };
    const row = (w, id) => w.page.locator(`li[data-comment-id="${id}"]`);
    const check = async (name, fn) => {
      await fn();
      console.log("PASS", name);
    };
    await open(b);
    await check(
      "Like/unlike persists on intended comment independently of post likes",
      async () => {
        await row(b, one.comment_id)
          .getByRole("button", { name: "Like comment (0)", exact: true })
          .click();
        await row(b, one.comment_id)
          .getByRole("button", { name: "Unlike comment (1)", exact: true })
          .waitFor();
        await open(b);
        assert.equal(
          await row(b, one.comment_id)
            .getByRole("button", { name: "Unlike comment (1)", exact: true })
            .getAttribute("aria-pressed"),
          "true",
        );
        await row(b, one.comment_id)
          .getByRole("button", { name: "Unlike comment (1)", exact: true })
          .click();
        await row(b, one.comment_id)
          .getByRole("button", { name: "Like comment (0)", exact: true })
          .waitFor();
        assert.equal(
          await row(b, one.comment_id)
            .getByRole("button", { name: "Edit comment", exact: true })
            .count(),
          0,
        );
      },
    );
    await check(
      "Contextual reply retains failed draft and safely retries under correct parent",
      async () => {
        await row(b, one.comment_id)
          .getByRole("button", { name: "Reply", exact: true })
          .click();
        const input = row(b, one.comment_id).getByRole("textbox");
        await input.fill("Reply from Bob");
        await b.page.route("**/comment-actions.php", (r) => r.abort());
        await row(b, one.comment_id)
          .getByRole("button", { name: "Post reply", exact: true })
          .click();
        await row(b, one.comment_id)
          .getByRole("button", { name: "Retry reply", exact: true })
          .waitFor();
        assert.equal(await input.inputValue(), "Reply from Bob");
        await b.page.unroute("**/comment-actions.php");
        await row(b, one.comment_id)
          .getByRole("button", { name: "Retry reply", exact: true })
          .click();
        await row(b, one.comment_id)
          .getByText("Reply from Bob", { exact: true })
          .waitFor();
        await open(b);
        assert.equal(
          await row(b, one.comment_id)
            .getByText("Reply from Bob", { exact: true })
            .count(),
          1,
        );
        assert.equal(
          await row(b, two.comment_id)
            .getByText("Reply from Bob", { exact: true })
            .count(),
          0,
        );
      },
    );
    await check(
      "Author editing validates, cancels and persists without duplicates",
      async () => {
        const r = row(b, two.comment_id);
        await r
          .getByRole("button", { name: "Edit comment", exact: true })
          .click();
        await r.getByRole("textbox").fill("Cancelled");
        await r.getByRole("button", { name: "Cancel", exact: true }).click();
        assert.equal(
          await r.getByText("Bob original", { exact: true }).count(),
          1,
        );
        await r
          .getByRole("button", { name: "Edit comment", exact: true })
          .click();
        await r.getByRole("textbox").fill(" ");
        await r
          .getByRole("button", { name: "Save comment", exact: true })
          .click();
        await r.getByRole("alert").waitFor();
        await r.getByRole("textbox").fill("x".repeat(2001));
        await r
          .getByRole("button", { name: "Save comment", exact: true })
          .click();
        await r.getByText(/2000 characters or fewer/).waitFor();
        await r.getByRole("textbox").fill("Bob revised");
        await r
          .getByRole("button", { name: "Save comment", exact: true })
          .click();
        await r.getByText("Bob revised", { exact: true }).waitFor();
        await open(b);
        assert.equal(
          await row(b, two.comment_id)
            .getByText("Bob revised", { exact: true })
            .count(),
          1,
        );
      },
    );
    await check(
      "Delete cancellation and placeholders preserve replies without attribution",
      async () => {
        await open(a);
        const r = row(a, one.comment_id);
        await r
          .getByRole("button", { name: "Delete comment", exact: true })
          .click();
        await r.getByRole("button", { name: "Cancel", exact: true }).click();
        assert.equal(
          await r.getByText("Alice original", { exact: true }).count(),
          1,
        );
        await r
          .getByRole("button", { name: "Delete comment", exact: true })
          .click();
        await r
          .getByRole("button", { name: "Confirm delete", exact: true })
          .click();
        await r.getByText("Comment deleted", { exact: true }).waitFor();
        assert.equal(
          await r.getByText("Alice original", { exact: true }).count(),
          0,
        );
        assert.equal(
          await r.locator(":scope > .interest-group-post-heading").count(),
          0,
        );
        assert.equal(
          await r.getByText("Reply from Bob", { exact: true }).count(),
          1,
        );
        await open(b);
        assert.equal(
          await row(b, one.comment_id)
            .getByText("Comment deleted", { exact: true })
            .count(),
          1,
        );
        assert.equal(
          await row(b, one.comment_id)
            .locator("ol")
            .evaluate((e) => getComputedStyle(e).listStyleType),
          "none",
        );
      },
    );
    await check(
      "Reply author can edit/delete replies and failed edits keep drafts",
      async () => {
        const reply = row(b, one.comment_id).locator("ol > li");
        await reply
          .getByRole("button", { name: "Edit comment", exact: true })
          .click();
        await reply.getByRole("textbox").fill("Revised reply");
        await b.page.route("**/comment-actions.php", (route) => route.abort());
        await reply
          .getByRole("button", { name: "Save comment", exact: true })
          .click();
        await b.page.waitForFunction(() =>
          [...document.querySelectorAll("button")].some(
            (button) =>
              button.textContent === "Save comment" && !button.disabled,
          ),
        );
        assert.equal(
          await reply.getByRole("textbox").inputValue(),
          "Revised reply",
        );
        await b.page.unroute("**/comment-actions.php");
        await reply
          .getByRole("button", { name: "Save comment", exact: true })
          .click();
        await reply.getByText("Revised reply", { exact: true }).waitFor();
        await reply
          .getByRole("button", { name: "Delete comment", exact: true })
          .click();
        await reply
          .getByRole("button", { name: "Confirm delete", exact: true })
          .click();
        await reply.getByText("Comment deleted", { exact: true }).waitFor();
        assert.equal(
          await reply.locator(".interest-group-post-heading").count(),
          0,
        );
      },
    );
    await check(
      "Permission loss clears stale comment access after rejected author edit",
      async () => {
        await row(b, two.comment_id)
          .getByRole("button", { name: "Edit comment", exact: true })
          .click();
        await row(b, two.comment_id).getByRole("textbox").fill("Must not save");
        await api(b, "memberships", { group_id: gid, action: "leave" });
        await row(b, two.comment_id)
          .getByRole("button", { name: "Save comment", exact: true })
          .click();
        await b.page
          .getByRole("alert")
          .filter({ hasText: /Join this group before interacting/ })
          .first()
          .waitFor();
        assert.equal(await b.page.locator("ol.post-comment-list").count(), 0);
      },
    );
    console.log("All comment browser scenarios passed.");
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
