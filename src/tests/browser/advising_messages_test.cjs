// Real React UI, isolated mocked HTTP contract. No live accounts or backend claims.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const fs = require("node:fs/promises");
const front = process.env.FLOW_BROWSER_FRONTEND || "http://127.0.0.1:5173/";
if (!["127.0.0.1", "localhost"].includes(new URL(front).hostname))
  throw new Error("Local frontend only");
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
    console.log(`PASS ${++n}: ${name}`);
  };
  try {
    const records = [
      {
        id: 1,
        thread_id: 1,
        body: "Can we review my courses?",
        sender_name: "Alex Morgan",
        sender_role: "student",
        created_at: "2026-11-19T15:00:00Z",
      },
    ];
    async function actor(role) {
      const page = await browser.newPage({
        viewport: { width: 1440, height: 1000 },
      });
      const state = {
        failSend: false,
        failEdit: false,
        edits: [],
        deny: false,
        failList: false,
        empty: false,
        delay: 0,
        posts: [],
        getDelay: 0,
        incompleteSend: false,
      };
      await page.route("**/backend/**", async (route) => {
        const url = new URL(route.request().url());
        let status = 200;
        let data = { success: true };
        if (url.pathname.endsWith("/auth/session.php"))
          data.user = {
            role,
            displayName: role === "student" ? "Alex Morgan" : "Jordan Lee",
            email: "local@example.test",
          };
        else if (url.pathname.includes("/notifications/"))
          data = { success: true, notifications: [], unreadCount: 0 };
        else if (url.pathname.endsWith("/advising-messages/threads.php")) {
          if (state.failList) {
            status = 503;
            data = {
              success: false,
              message: "Messaging temporarily unavailable.",
            };
          } else
            data.threads = state.empty
              ? []
              : role === "student"
                ? [
                    {
                      id: 1,
                      participant: {
                        name: "Jordan Lee",
                        role: "advisor",
                        email: "jordan@example.test",
                      },
                    },
                  ]
                : [
                    {
                      id: 1,
                      participant: {
                        name: "Alex Morgan",
                        role: "student",
                        email: "alex@example.test",
                      },
                    },
                    {
                      id: 2,
                      participant: {
                        name: "Taylor Brooks",
                        role: "student",
                        email: "taylor@example.test",
                      },
                    },
                  ];
        } else if (url.pathname.endsWith("/advising-messages/messages.php")) {
          if (state.deny) {
            status = 403;
            data = {
              success: false,
              message: "This advising assignment is no longer active.",
            };
          } else if (route.request().method() === "PUT") {
            const body = route.request().postDataJSON();
            state.edits.push({ body, headers: route.request().headers() });
            const message = records.find(
              (item) =>
                String(item.id) === String(body.message_id) &&
                String(item.thread_id) === String(body.thread_id),
            );
            if (!message || message.sender_role !== role) {
              status = 403;
              data = {
                success: false,
                message: "Only your own messages can be edited.",
              };
            } else if (state.failEdit) {
              status = 503;
              data = {
                success: false,
                message: "Unable to save edit. Please try again.",
              };
            } else {
              if (!(message.edit_keys || []).includes(body.request_key)) {
                const time = new Date().toISOString();
                message.versions = message.versions || [
                  { body: message.body, created_at: message.created_at },
                ];
                message.versions.push({ body: body.body, created_at: time });
                message.body = body.body;
                message.edited_at = time;
                message.edit_keys = [
                  ...(message.edit_keys || []),
                  body.request_key,
                ];
              }
              data.message = { ...message, mine: true };
            }
          } else if (route.request().method() === "POST") {
            const body = route.request().postDataJSON();
            state.posts.push({ body, headers: route.request().headers() });
            if (state.delay)
              await new Promise((r) => setTimeout(r, state.delay));
            if (state.failSend) {
              status = 503;
              data = {
                success: false,
                message: "Unable to send. Please try again.",
              };
            } else {
              let message = records.find(
                (item) => item.request_key === body.request_key,
              );
              if (!message) {
                message = {
                  id: records.length + 1,
                  ...body,
                  sender_role: role,
                  sender_name:
                    role === "student" ? "Alex Morgan" : "Jordan Lee",
                  created_at: new Date().toISOString(),
                };
                records.push(message);
              }
              data.message = state.incompleteSend
                ? null
                : { ...message, mine: message.sender_role === role };
              status = 201;
            }
          } else {
            const snapshot = records
              .filter(
                (item) =>
                  String(item.thread_id) === url.searchParams.get("thread_id"),
              )
              .map((item) => ({ ...item, mine: item.sender_role === role }));
            if (state.getDelay)
              await new Promise((r) => setTimeout(r, state.getDelay));
            data = {
              success: true,
              csrfToken: "csrf-test",
              messages: snapshot,
            };
          }
        }
        await route.fulfill({
          status,
          contentType: "application/json",
          body: JSON.stringify(data),
        });
      });
      const open = async () => {
        await page.goto(front + "#/" + role + "-messages");
        await page
          .getByRole("heading", { name: "Meetings", exact: true })
          .waitFor();
      };
      return { page, state, open };
    }
    const student = await actor("student");
    const advisor = await actor("advisor");
    await check(
      "student opens assigned advisor thread and messages tab is current",
      async () => {
        await student.open();
        await student.page
          .getByText("Can we review my courses?", { exact: true })
          .waitFor();
        assert.equal(
          await student.page
            .getByRole("navigation", { name: "Meetings", exact: true })
            .getByRole("link", { name: "Messages", exact: true })
            .getAttribute("aria-current"),
          "page",
        );
        assert.equal(
          await student.page
            .getByRole("button", { name: "Send message", exact: true })
            .isEnabled(),
          false,
        );
      },
    );
    await check(
      "blank and over-limit messages disabled; exact limit accepted; multiline text remains literal",
      async () => {
        const draft = student.page.getByLabel("Message Jordan Lee", {
          exact: true,
        });
        const send = student.page.getByRole("button", {
          name: "Send message",
          exact: true,
        });
        for (const text of [" \n\t", "a".repeat(2001)]) {
          await draft.fill(text);
          assert.equal(await send.isEnabled(), false);
        }
        await draft.fill("a".repeat(2000));
        assert.equal(await send.isEnabled(), true);
        await draft.fill("<script>alert(1)</script>\nCould we meet?");
        await send.click();
        await student.page
          .getByText("Message sent.", { exact: true })
          .waitFor();
        assert.equal(
          await student.page
            .locator(".advising-message p")
            .last()
            .textContent(),
          "<script>alert(1)</script>\nCould we meet?",
        );
        assert.equal(await draft.inputValue(), "");
        assert.equal(
          student.state.posts[0].headers["x-csrf-token"],
          "csrf-test",
        );
      },
    );
    await check(
      "Enter sends once; Shift+Enter inserts a newline; composing Enter does not send",
      async () => {
        const draft = student.page.getByLabel("Message Jordan Lee", {
          exact: true,
        });
        const before = student.state.posts.length;
        await draft.fill("First line");
        await draft.press("Shift+Enter");
        await draft.pressSequentially("Second line");
        assert.equal(await draft.inputValue(), "First line\nSecond line");
        assert.equal(student.state.posts.length, before);
        await draft.evaluate((element) =>
          element.dispatchEvent(
            new KeyboardEvent("keydown", {
              key: "Enter",
              bubbles: true,
              isComposing: true,
            }),
          ),
        );
        assert.equal(student.state.posts.length, before);
        await draft.press("Enter");
        await student.page
          .getByText("Message sent.", { exact: true })
          .waitFor();
        assert.equal(student.state.posts.length, before + 1);
        assert.equal(
          student.state.posts.at(-1).body.body,
          "First line\nSecond line",
        );
        assert.equal(await draft.inputValue(), "");
      },
    );
    await check(
      "failed send preserves draft, successful retry reuses request key and renders once",
      async () => {
        student.state.failSend = true;
        const draft = student.page.getByLabel("Message Jordan Lee", {
          exact: true,
        });
        await draft.fill("Review my electives");
        await student.page
          .getByRole("button", { name: "Send message", exact: true })
          .click();
        await student.page
          .getByText("Unable to send. Please try again.", { exact: true })
          .waitFor();
        assert.equal(await draft.inputValue(), "Review my electives");
        assert.equal(
          await student.page
            .locator(".advising-history")
            .getByText("Review my electives", { exact: true })
            .count(),
          0,
        );
        student.state.failSend = false;
        await student.page
          .getByRole("button", { name: "Send message", exact: true })
          .click();
        await student.page
          .getByText("Message sent.", { exact: true })
          .waitFor();
        assert.equal(
          student.state.posts.at(-2).body.request_key,
          student.state.posts.at(-1).body.request_key,
        );
        assert.equal(
          await student.page
            .locator(".advising-history")
            .getByText("Review my electives", { exact: true })
            .count(),
          1,
        );
      },
    );
    await check(
      "rapid submit cannot create two requests while sending",
      async () => {
        student.state.delay = 300;
        const before = student.state.posts.length;
        await student.page
          .getByLabel("Message Jordan Lee", { exact: true })
          .fill("One request only");
        await student.page.locator(".advising-composer").evaluate((form) => {
          form.requestSubmit();
          form.requestSubmit();
        });
        await student.page
          .getByText("Message sent.", { exact: true })
          .waitFor();
        assert.equal(student.state.posts.length, before + 1);
      },
    );
    await check(
      "advisor sees student message, replies, and reload retains server-confirmed history",
      async () => {
        await advisor.open();
        await advisor.page
          .getByText("Review my electives", { exact: true })
          .waitFor();
        await advisor.page
          .getByLabel("Message Alex Morgan", { exact: true })
          .fill("Bring your proposed electives.");
        await advisor.page
          .getByRole("button", { name: "Send message", exact: true })
          .click();
        await advisor.page
          .getByText("Message sent.", { exact: true })
          .waitFor();
        await student.page.reload();
        await student.page
          .getByText("Bring your proposed electives.", { exact: true })
          .waitFor();
      },
    );
    await check(
      "visible conversation polls incoming messages without reload",
      async () => {
        await student.page.clock.install();
        records.push({
          id: records.length + 1,
          thread_id: 1,
          body: "Incoming during polling",
          sender_name: "Jordan Lee",
          sender_role: "advisor",
          created_at: new Date().toISOString(),
        });
        await student.page.clock.fastForward(15000);
        await student.page
          .getByText("Incoming during polling", { exact: true })
          .waitFor();
      },
    );
    await check(
      "incomplete send response cannot claim success and a replay resolves the uncertain delivery",
      async () => {
        student.state.incompleteSend = true;
        await student.page
          .getByLabel("Message Jordan Lee", { exact: true })
          .fill("Uncertain delivery");
        await student.page
          .getByRole("button", { name: "Send message", exact: true })
          .click();
        await student.page
          .getByText(
            "The server did not confirm your message. Retry to check delivery.",
            { exact: true },
          )
          .waitFor();
        assert.equal(
          await student.page
            .getByText("Message sent.", { exact: true })
            .count(),
          0,
        );
        assert.equal(
          await student.page
            .getByLabel("Message Jordan Lee", { exact: true })
            .inputValue(),
          "Uncertain delivery",
        );
        student.state.incompleteSend = false;
        await student.page
          .getByRole("button", { name: "Send message", exact: true })
          .click();
        await student.page
          .getByText("Message sent.", { exact: true })
          .waitFor();
        assert.equal(
          records.filter((item) => item.body === "Uncertain delivery").length,
          1,
        );
      },
    );
    await check(
      "advisor search and switching isolate messages and retain each unsent draft",
      async () => {
        await advisor.page
          .getByLabel("Message Alex Morgan", { exact: true })
          .fill("Alex draft");
        await advisor.page
          .getByRole("button", { name: /Taylor Brooks/ })
          .click();
        await advisor.page
          .getByRole("heading", { name: "Start the conversation", exact: true })
          .waitFor();
        assert.equal(
          await advisor.page
            .getByText("Review my electives", { exact: true })
            .count(),
          0,
        );
        await advisor.page
          .getByLabel("Message Taylor Brooks", { exact: true })
          .fill("Taylor draft");
        await advisor.page
          .getByRole("button", { name: /Alex Morgan alex/ })
          .click();
        assert.equal(
          await advisor.page
            .getByLabel("Message Alex Morgan", { exact: true })
            .inputValue(),
          "Alex draft",
        );
        await advisor.page
          .getByLabel("Search students", { exact: true })
          .fill("nobody");
        await advisor.page
          .getByText("No students match your search.", { exact: true })
          .waitFor();
        await advisor.page
          .getByLabel("Search students", { exact: true })
          .fill("taylor");
        assert.equal(await advisor.page.locator(".advising-thread").count(), 1);
        await advisor.page
          .getByRole("button", { name: /Taylor Brooks/ })
          .click();
        assert.equal(
          await advisor.page
            .getByLabel("Message Taylor Brooks", { exact: true })
            .inputValue(),
          "Taylor draft",
        );
        await advisor.page
          .getByLabel("Search students", { exact: true })
          .fill("");
      },
    );
    await check(
      "late previous-thread response cannot replace newly selected history",
      async () => {
        advisor.state.getDelay = 500;
        await advisor.page
          .getByRole("button", { name: /Alex Morgan alex/ })
          .click();
        await advisor.page
          .getByRole("button", { name: /Taylor Brooks/ })
          .click();
        await advisor.page
          .getByRole("heading", { name: "Start the conversation", exact: true })
          .waitFor();
        assert.equal(
          await advisor.page
            .getByText("Review my electives", { exact: true })
            .count(),
          0,
        );
        advisor.state.getDelay = 0;
      },
    );
    await check(
      "own-message editing, cancel and clickable history work for both participants",
      async () => {
        const draft = student.page.getByLabel("Message Jordan Lee", {
          exact: true,
        });
        await draft.fill("Original edit test");
        await draft.press("Enter");
        await student.page
          .getByText("Message sent.", { exact: true })
          .waitFor();
        const message = records.find(
          (item) => item.body === "Original edit test",
        );
        const edit = student.page.getByRole("button", {
          name: `Edit message ${message.id}`,
          exact: true,
        });
        await edit.click();
        await student.page
          .getByLabel("Edit message text", { exact: true })
          .fill("Canceled edit");
        await student.page
          .getByRole("button", { name: "Cancel", exact: true })
          .click();
        assert.equal(
          records.find((item) => item.id === message.id).body,
          "Original edit test",
        );
        assert.equal(
          await student.page
            .getByRole("button", {
              name: `View edit history for message ${message.id}`,
              exact: true,
            })
            .count(),
          0,
        );
        await edit.click();
        const field = student.page.getByLabel("Edit message text", {
          exact: true,
        });
        await field.fill("  ");
        assert.equal(
          await student.page
            .getByRole("button", { name: "Save changes", exact: true })
            .isEnabled(),
          false,
        );
        await field.fill("Updated edit test");
        await field.press("Enter");
        await student.page
          .getByText("Message updated.", { exact: true })
          .waitFor();
        assert.equal(
          student.state.edits.at(-1).headers["x-csrf-token"],
          "csrf-test",
        );
        await student.page
          .getByRole("button", {
            name: `View edit history for message ${message.id}`,
            exact: true,
          })
          .click();
        const history = student.page.getByRole("dialog", {
          name: "Edit history",
          exact: true,
        });
        await history
          .getByText("Original edit test", { exact: true })
          .waitFor();
        await history.getByText("Updated edit test", { exact: true }).waitFor();
        assert.equal(await history.locator("li").count(), 2);
        await student.page.keyboard.press("Escape");
        await history.waitFor({ state: "hidden" });
        await advisor.page.reload();
        await advisor.page
          .getByText("Updated edit test", { exact: true })
          .waitFor();
        assert.equal(
          await advisor.page
            .getByRole("button", {
              name: `Edit message ${message.id}`,
              exact: true,
            })
            .count(),
          0,
        );
        await advisor.page
          .getByRole("button", {
            name: `View edit history for message ${message.id}`,
            exact: true,
          })
          .click();
        await advisor.page
          .getByRole("dialog", { name: "Edit history", exact: true })
          .getByText("Original edit test", { exact: true })
          .waitFor();
        await advisor.page
          .getByRole("button", { name: "Done", exact: true })
          .click();
      },
    );
    await check(
      "failed edit preserves text, retries once, and keeps every version after reload",
      async () => {
        const message = records.find(
          (item) => item.body === "Updated edit test",
        );
        await student.page
          .getByRole("button", {
            name: `Edit message ${message.id}`,
            exact: true,
          })
          .click();
        await student.page
          .getByLabel("Edit message text", { exact: true })
          .fill("Final edited text");
        student.state.failEdit = true;
        await student.page
          .getByRole("button", { name: "Save changes", exact: true })
          .click();
        await student.page
          .getByText("Unable to save edit. Please try again.", { exact: true })
          .waitFor();
        assert.equal(
          await student.page
            .getByLabel("Edit message text", { exact: true })
            .inputValue(),
          "Final edited text",
        );
        assert.equal(message.body, "Updated edit test");
        assert.equal(message.versions.length, 2);
        student.state.failEdit = false;
        await student.page
          .getByRole("button", { name: "Save changes", exact: true })
          .click();
        await student.page
          .getByText("Message updated.", { exact: true })
          .waitFor();
        assert.equal(
          student.state.edits.at(-1).body.request_key,
          student.state.edits.at(-2).body.request_key,
        );
        await student.page.reload();
        await student.page
          .getByRole("button", {
            name: `View edit history for message ${message.id}`,
            exact: true,
          })
          .click();
        const history = student.page.getByRole("dialog", {
          name: "Edit history",
          exact: true,
        });
        for (const text of [
          "Original edit test",
          "Updated edit test",
          "Final edited text",
        ])
          await history.getByText(text, { exact: true }).waitFor();
        assert.equal(await history.locator("li").count(), 3);
        await student.page.setViewportSize({ width: 375, height: 812 });
        const box = await history.boundingBox();
        assert.ok(box.x >= 0 && box.x + box.width <= 375);
        await student.page.screenshot({
          path: "docs/messaging-preview/edit-history-mobile.png",
          fullPage: true,
        });
        await student.page
          .getByRole("button", { name: "Done", exact: true })
          .click();
        await student.page.setViewportSize({ width: 1440, height: 1000 });
      },
    );
    await check(
      "assignment denial clears history and disables sends without claiming success",
      async () => {
        student.state.deny = true;
        await student.page
          .getByLabel("Message Jordan Lee", { exact: true })
          .fill("Cannot send after reassignment");
        await student.page
          .getByRole("button", { name: "Send message", exact: true })
          .click();
        await student.page
          .getByText("This conversation is unavailable", { exact: true })
          .waitFor();
        assert.equal(
          await student.page.locator(".advising-message").count(),
          0,
        );
        assert.equal(
          await student.page
            .getByRole("button", { name: "Send message", exact: true })
            .isEnabled(),
          false,
        );
      },
    );
    await check(
      "list error retries and an unassigned account has no composer",
      async () => {
        student.state.deny = false;
        student.state.failList = true;
        await student.page.reload();
        await student.page
          .getByText("Messaging temporarily unavailable.", { exact: false })
          .waitFor();
        student.state.failList = false;
        student.state.empty = true;
        await student.page
          .getByRole("button", { name: "Try again", exact: true })
          .click();
        await student.page
          .getByRole("heading", {
            name: "No assigned advisor yet",
            exact: true,
          })
          .waitFor();
        assert.equal(await student.page.locator("textarea").count(), 0);
      },
    );
    await check(
      "mobile layout and keyboard send fit the viewport",
      async () => {
        await advisor.page.setViewportSize({ width: 375, height: 812 });
        await advisor.page
          .getByLabel("Search students", { exact: true })
          .fill("");
        await advisor.page
          .getByRole("button", { name: /Taylor Brooks/ })
          .click();
        const draft = advisor.page.getByLabel("Message Taylor Brooks", {
          exact: true,
        });
        await draft.fill("Keyboard message");
        await draft.press("Tab");
        await advisor.page.keyboard.press("Enter");
        await advisor.page
          .getByText("Message sent.", { exact: true })
          .waitFor();
        assert.equal(
          await advisor.page.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
          ),
          true,
        );
        await fs.mkdir("docs/messaging-preview", { recursive: true });
        await advisor.page.screenshot({
          path: "docs/messaging-preview/advisor-mobile.png",
          fullPage: true,
        });
      },
    );
    student.state.empty = false;
    await student.page.reload();
    await student.page
      .getByText("Bring your proposed electives.", { exact: true })
      .waitFor();
    await student.page.screenshot({
      path: "docs/messaging-preview/student-desktop.png",
      fullPage: true,
    });
    await advisor.page.setViewportSize({ width: 1440, height: 1000 });
    await advisor.page
      .getByRole("button", { name: /Alex Morgan alex/ })
      .click();
    await advisor.page
      .getByText("Review my electives", { exact: true })
      .waitFor();
    await advisor.page.screenshot({
      path: "docs/messaging-preview/advisor-desktop.png",
      fullPage: true,
    });
    await check(
      "long bubbles stay within history and never overlap at desktop and mobile widths",
      async () => {
        for (const actor of [student, advisor]) {
          await actor.page.reload();
          const draft = actor.page.locator(".advising-composer textarea");
          await draft.waitFor();
          const body =
            "Long message " +
            "unbroken".repeat(180) +
            "\n" +
            "Another line. ".repeat(25);
          await draft.fill(body);
          await draft.press("Enter");
          await actor.page
            .getByText("Message sent.", { exact: true })
            .waitFor();
          for (const width of [1440, 810, 375]) {
            await actor.page.setViewportSize({ width, height: 900 });
            const bounds = await actor.page
              .locator(".advising-history")
              .evaluate((history) => {
                const area = history.getBoundingClientRect();
                const padding = parseFloat(
                  getComputedStyle(history).paddingLeft,
                );
                const bubbles = [
                  ...history.querySelectorAll(".advising-message"),
                ];
                return {
                  noHorizontalOverflow:
                    history.scrollWidth <= history.clientWidth,
                  contained: bubbles.every((article) => {
                    const box = article.getBoundingClientRect();
                    const bubble = article
                      .querySelector("p")
                      .getBoundingClientRect();
                    return (
                      box.left >= area.left + padding - 1 &&
                      box.right <= area.right - padding + 1 &&
                      bubble.bottom <= box.bottom + 1 &&
                      bubble.right <= box.right + 1
                    );
                  }),
                  noOverlap: bubbles.every(
                    (article, index) =>
                      !index ||
                      article.getBoundingClientRect().top >=
                        bubbles[index - 1].getBoundingClientRect().bottom + 15,
                  ),
                };
              });
            assert.deepEqual(
              bounds,
              { noHorizontalOverflow: true, contained: true, noOverlap: true },
              `${actor === student ? "student" : "advisor"} width ${width}`,
            );
          }
        }
        await advisor.page.screenshot({
          path: "docs/messaging-preview/bubble-bounds-mobile.png",
          fullPage: true,
        });
      },
    );
    console.log(`${n} messaging browser scenarios passed (mocked contract).`);
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
