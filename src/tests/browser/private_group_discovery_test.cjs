// Only for the isolated fixture server documented in group-visibility-frontend-207.md.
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
      const context = await browser.newContext();
      await context.request.get(`${back}/__test/session?user=${user}`);
      const token = (
        await (
          await context.request.get(
            `${back}/backend/controllers/interest-groups/groups.php`,
          )
        ).json()
      ).csrfToken;
      return { context, token, page: await context.newPage() };
    };
    const a = await actor(1),
      o = await actor(3);
    const api = async (w, file, method = "GET", data) => {
      const r = await w.context.request.fetch(
        `${back}/backend/controllers/interest-groups/${file}.php${method === "GET" && data ? "?" + new URLSearchParams(data) : ""}`,
        {
          method,
          ...(method === "GET"
            ? {}
            : { data, headers: { "X-CSRF-Token": w.token } }),
        },
      );
      return { status: r.status(), body: await r.json() };
    };
    const ok = async (...args) => {
      const r = await api(...args);
      assert.ok(r.body.success, JSON.stringify(r));
      return r.body;
    };
    const check = async (name, fn) => {
      await fn();
      console.log("PASS", name);
    };
    let g = (
      await ok(a, "groups", "POST", {
        group_name: "Discover Private " + Date.now(),
        interest_name: "Testing",
        visibility: "Private",
      })
    ).group;
    const id = g.group_id;
    const post = (
      await ok(a, "posts", "POST", { group_id: id, body: "SECRET_POST_209" })
    ).post;
    const comment = (
      await ok(a, "post-comments", "POST", {
        group_id: id,
        post_id: post.post_id,
        body: "SECRET_COMMENT_209",
        request_key: "root",
      })
    ).comment;
    await ok(a, "comment-actions", "POST", {
      group_id: id,
      post_id: post.post_id,
      comment_id: comment.comment_id,
      action: "reply",
      body: "SECRET_REPLY_209",
      request_key: "reply",
    });
    const slot = (
      await ok(a, "meetup-slots", "POST", {
        group_id: id,
        starts_at: "2099-11-11T15:00:00Z",
        ends_at: "2099-11-11T16:00:00Z",
      })
    ).slot;
    await ok(a, "meetup-availability", "PUT", {
      group_id: id,
      slot_id: slot.slot_id,
      status: "available",
    });
    await ok(a, "meetups", "POST", {
      group_id: id,
      slot_id: slot.slot_id,
      title: "SECRET_MEETUP_209",
      location: "SECRET_LOCATION_209",
    });
    await ok(a, "meetup-slots", "POST", {
      group_id: id,
      starts_at: "2099-11-12T15:00:00Z",
      ends_at: "2099-11-12T16:00:00Z",
    });
    const verify = async () => {
      for (const file of ["groups"]) {
        const detail = await ok(o, file, "GET", { group_id: id });
        assert.equal(detail.group.member_count, null);
        assert.equal(detail.group.visibility, "Private");
        assert.equal(detail.group.can_view_content, false);
        assert.doesNotMatch(
          JSON.stringify(detail),
          /SECRET_|author_name|like_count|comment_count|responses|first_name/,
        );
        const search = await ok(o, file, "GET", { search: g.group_name });
        assert.equal(
          search.groups.find((x) => x.group_id === id).member_count,
          null,
        );
      }
      for (const file of [
        "posts",
        "post-comments",
        "post-likes",
        "members",
        "meetups",
        "meetup-slots",
        "meetup-availability",
        "membership-requests",
      ]) {
        const r = await api(o, file, "GET", {
          group_id: id,
          post_id: post.post_id,
        });
        assert.equal(r.status, 403, file);
        assert.doesNotMatch(
          JSON.stringify(r.body),
          /SECRET_|author_name|like_count|comment_count|responses|first_name/,
        );
      }
    };
    await check(
      "Distinctive private fixture stays discoverable without content or aggregates in direct API responses",
      verify,
    );
    await check(
      "Nonmember search and direct link show only safe page without protected requests",
      async () => {
        let content = 0;
        o.page.on("request", (r) => {
          if (
            /\/(posts|post-comments|post-likes|members|meetups|meetup-slots|meetup-availability)\.php/.test(
              r.url(),
            )
          )
            content++;
        });
        await o.page.goto(front + "#/interest-groups");
        await o.page
          .getByRole("link", { name: g.group_name, exact: true })
          .waitFor();
        const card = o.page.getByRole("article").filter({
          has: o.page.getByRole("link", { name: g.group_name, exact: true }),
        });
        assert.doesNotMatch(await card.innerText(), /\d+ members/);
        await card.getByRole("link").click();
        await o.page
          .getByRole("heading", { level: 1, name: g.group_name, exact: true })
          .waitFor();
        await o.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .waitFor();
        assert.equal(content, 0);
        assert.doesNotMatch(
          await o.page.locator("main").innerText(),
          /SECRET_|\d+ members/,
        );
        await o.page.reload();
        await o.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .waitFor();
        assert.equal(content, 0);
      },
    );
    await check(
      "Pending stays protected; explicit approval unlocks content; leaving removes it again",
      async () => {
        await o.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .click();
        await o.page
          .getByText("Pending admin approval", { exact: true })
          .waitFor();
        await verify();
        await ok(a, "membership-requests", "POST", {
          group_id: id,
          student_id: 103,
        });
        await o.page.reload();
        await o.page.getByText("SECRET_POST_209", { exact: true }).waitFor();
        await o.page.getByRole("button", { name: /Show comments/ }).click();
        await o.page.getByText("SECRET_REPLY_209", { exact: true }).waitFor();
        await ok(o, "memberships", "POST", { group_id: id, action: "leave" });
        await o.page.reload();
        await o.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .waitFor();
        assert.doesNotMatch(
          await o.page.locator("main").innerText(),
          /SECRET_/,
        );
        await verify();
      },
    );
    const pub = (
      await ok(a, "groups", "POST", {
        group_name: "Discover Public " + Date.now(),
        interest_name: "Testing",
        visibility: "Public",
      })
    ).group;
    await ok(a, "posts", "POST", {
      group_id: pub.group_id,
      body: "PUBLIC_PREVIEW_209",
    });
    await check(
      "Public previews persist, cross-group substitutions fail, and privacy transitions hide old previews",
      async () => {
        await o.page.goto(front + "#/interest-group?group_id=" + pub.group_id);
        await o.page.getByText("PUBLIC_PREVIEW_209", { exact: true }).waitFor();
        const cross = await api(o, "post-likes", "GET", {
          group_id: pub.group_id,
          post_id: post.post_id,
        });
        assert.equal(cross.status, 404);
        await ok(a, "groups", "PATCH", { ...pub, visibility: "Private" });
        await o.page.reload();
        await o.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .waitFor();
        assert.doesNotMatch(
          await o.page.locator("main").innerText(),
          /PUBLIC_PREVIEW_209/,
        );
      },
    );
    await check(
      "Failed and missing private lookups expose no stale content and offer recovery",
      async () => {
        await o.page.route(`**/groups.php?group_id=${id}`, (route) =>
          route.fulfill({
            status: 500,
            contentType: "application/json",
            body: JSON.stringify({
              success: false,
              message: "Fixture lookup failure",
            }),
          }),
        );
        await o.page.goto(front + "#/interest-group?group_id=" + id);
        await o.page
          .getByRole("heading", { name: "Unable to load group", exact: true })
          .waitFor();
        assert.doesNotMatch(
          await o.page.locator("main").innerText(),
          /PUBLIC_PREVIEW_209|SECRET_/,
        );
        await o.page.unroute(`**/groups.php?group_id=${id}`);
        await o.page
          .getByRole("button", { name: "Try again", exact: true })
          .click();
        await o.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .waitFor();
        await o.page.goto(front + "#/interest-group?group_id=2147483647");
        await o.page
          .getByRole("heading", { name: "Group not found", exact: true })
          .waitFor();
        assert.doesNotMatch(
          await o.page.locator("main").innerText(),
          /PUBLIC_PREVIEW_209|SECRET_/,
        );
      },
    );
    await check(
      "Late public response cannot populate a different limited private page",
      async () => {
        await ok(a, "groups", "PATCH", {
          ...pub,
          version: 2,
          visibility: "Public",
        });
        await o.page.goto(front + "#/interest-groups");
        let release, started;
        const gate = new Promise((r) => (release = r)),
          seen = new Promise((r) => (started = r));
        await o.page.route(
          `**/posts.php?group_id=${pub.group_id}`,
          async (route) => {
            const response = await route.fetch();
            started();
            await gate;
            try {
              await route.fulfill({ response });
            } catch {}
          },
        );
        await o.page.goto(front + "#/interest-group?group_id=" + pub.group_id);
        await seen;
        await o.page.goto(front + "#/interest-group?group_id=" + id);
        await o.page
          .getByRole("button", { name: "Request to Join", exact: true })
          .waitFor();
        release();
        await o.page.unroute(`**/posts.php?group_id=${pub.group_id}`);
        assert.doesNotMatch(
          await o.page.locator("main").innerText(),
          /PUBLIC_PREVIEW_209|SECRET_/,
        );
      },
    );
    console.log("All private discovery browser checks passed.");
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
