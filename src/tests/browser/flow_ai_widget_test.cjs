// Isolated browser checks: start npm run dev; no real credentials/provider/database.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.FLOW_BROWSER_CHROME
      ? { executablePath: process.env.FLOW_BROWSER_CHROME }
      : {}),
  });
  try {
    const page = await browser.newPage({
      viewport: { width: 1280, height: 900 },
    });
    let user = {
        role: "student",
        email: "isolated-a@example.test",
        displayName: "Isolated Student",
      },
      delayed = null,
      fail = false;
    const questions = [];
    await page.route("**/backend/**", async (route) => {
      const url = route.request().url();
      let data = { success: true };
      let status = 200;
      if (url.includes("auth/session.php")) {
        if (user) data.user = user;
        else {
          status = 401;
          data = { success: false, message: "Authentication required." };
        }
      } else if (url.includes("flow-ai/chat.php")) {
        if (route.request().method() === "GET")
          data.csrfToken = "isolated-token";
        else {
          const fields = Object.fromEntries(
            new URLSearchParams(route.request().postData()),
          );
          questions.push(fields);
          if (fields.question === "Slow")
            await new Promise((resolve) => (delayed = resolve));
          if (fail) {
            status = 503;
            data = { success: false, message: "AI unavailable" };
          } else data.answer = "Answer to " + fields.question;
        }
      } else if (url.includes("interest-groups/groups.php"))
        Object.assign(data, { groups: [], csrfToken: "t" });
      await route
        .fulfill({
          status,
          contentType: "application/json",
          body: JSON.stringify(data),
        })
        .catch(() => {});
    });
    const base = process.env.FLOW_BROWSER_FRONTEND || "http://127.0.0.1:5173/";
    const visit = async (route) => {
      await page.goto(base + "#/" + route);
    };
    await visit("interest-groups");
    const launcher = page.getByRole("button", {
      name: "Ask Flow AI",
      exact: true,
    });
    await launcher.focus();
    await page.keyboard.press("Enter");
    const input = page.getByRole("textbox", { name: "Ask Flow AI a question" });
    await input.fill("First");
    await page.getByRole("button", { name: "Send", exact: true }).click();
    await page.getByText("Answer to First", { exact: true }).waitFor();
    await input.fill("draft");
    await page.keyboard.press("Escape");
    await launcher.waitFor();
    assert.equal(
      await launcher.evaluate((el) => el === document.activeElement),
      true,
    );
    await launcher.click();
    assert.equal(
      (await input.inputValue?.()) || (await input.getAttribute("value")),
      "draft",
    );
    // Hash navigation revalidates session and temporarily unmounts page content.
    await page.evaluate(() => {
      location.hash = "/flow-ai";
    });
    await page.getByRole("heading", { name: "Flow AI", exact: true }).waitFor();
    assert.equal(await page.locator(".flow-ai-widget").count(), 0);
    assert.equal(await page.locator(".flow-ai-chat").count(), 1);
    await page.getByText("Answer to First", { exact: true }).waitFor();
    assert.equal(
      await page
        .getByRole("textbox", { name: "Ask Flow AI a question" })
        .inputValue(),
      "draft",
    );
    await page.evaluate(() => {
      location.hash = "/interest-groups";
    });
    await page.locator(".flow-ai-widget-panel").waitFor();
    await input.fill("Slow");
    await page.getByRole("button", { name: "Send", exact: true }).click();
    await page.getByText("Thinking…", { exact: true }).waitFor();
    assert.equal(
      await page
        .getByRole("button", { name: "Send", exact: true })
        .isDisabled(),
      true,
    );
    await page
      .getByRole("button", { name: "Close Flow AI", exact: true })
      .first()
      .click();
    await page.evaluate(() => {
      location.hash = "/flow-ai";
    });
    await page.getByText("Thinking…", { exact: true }).waitFor();
    delayed();
    await page.getByText("Answer to Slow", { exact: true }).waitFor();
    await page.evaluate(() => {
      location.hash = "/interest-groups";
    });
    await launcher.click();
    fail = true;
    await input.fill("Failure");
    await page.getByRole("button", { name: "Send", exact: true }).click();
    await page
      .getByRole("alert")
      .filter({ hasText: "AI unavailable" })
      .waitFor();
    fail = false;
    assert.deepEqual(questions, [
      { question: "First" },
      { question: "Slow" },
      { question: "Failure" },
    ]);
    await page.setViewportSize({ width: 390, height: 700 });
    const box = await page.locator(".flow-ai-widget-panel").boundingBox();
    assert.ok(
      box.x >= 0 &&
        box.y >= 56 &&
        box.x + box.width <= 390 &&
        box.y + box.height <= 700,
    );
    await page.screenshot({
      path: process.env.FLOW_BROWSER_SCREENSHOT || "/tmp/flow256-narrow.png",
    });
    await page
      .getByRole("button", { name: "Open navigation", exact: true })
      .click();
    await page
      .locator(".flow-ai-widget[hidden]")
      .waitFor({ state: "attached" });
    await page.keyboard.press("Escape");
    await page.locator(".flow-ai-widget").waitFor({ state: "visible" });
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.screenshot({ path: "/tmp/flow256-desktop.png" });
    // Simulate an existing modal: widget must yield rather than cover its controls.
    await page.evaluate(() => {
      const d = document.createElement("div");
      d.id = "test-modal";
      d.setAttribute("aria-modal", "true");
      d.textContent = "Other dialog";
      document.body.append(d);
    });
    await page
      .locator(".flow-ai-widget[hidden]")
      .waitFor({ state: "attached" });
    await page.evaluate(() => document.getElementById("test-modal").remove());
    // In-flight response must not reappear after logout/account replacement.
    await input.fill("Slow");
    await page.getByRole("button", { name: "Send", exact: true }).click();
    await page.getByText("Thinking…", { exact: true }).waitFor();
    user = null;
    await page.getByRole("button", { name: "Log Out", exact: true }).click();
    await page.waitForURL("**/#/home");
    assert.equal(await page.locator(".flow-ai-widget").count(), 0);
    delayed();
    user = {
      role: "student",
      email: "isolated-b@example.test",
      displayName: "Other Student",
    };
    await page.evaluate(() => {
      location.hash = "/interest-groups";
    });
    await launcher.click();
    assert.equal(
      await page.getByText("Answer to First", { exact: true }).count(),
      0,
    );
    assert.equal(
      await page.getByText("Answer to Slow", { exact: true }).count(),
      0,
    );
    assert.equal(await input.inputValue(), "");
    user = {
      role: "advisor",
      email: "advisor@example.test",
      displayName: "Advisor",
    };
    await visit("advisor-dashboard");
    await page.locator(".app-navbar-advisor").waitFor();
    assert.equal(await page.locator(".flow-ai-widget").count(), 0);
    await visit("login");
    assert.equal(await page.locator(".flow-ai-widget").count(), 0);
    console.log(
      "PASS widget visibility, shared route state, navigation/loading, newest-only payloads, failures, focus/Escape, responsive bounds, modal yielding and logout/account cleanup (isolated mocks)",
    );
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
