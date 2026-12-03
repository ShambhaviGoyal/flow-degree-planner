// Local mocked sessions only. Start npm run dev; no live account or database.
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
    for (const [role, photo] of [
      ["student", false],
      ["student", true],
      ["advisor", false],
    ]) {
      const page = await browser.newPage({
        viewport: { width: 1440, height: 900 },
      });
      const profile = role === "student" ? "#/profile" : "#/advisor-profile";
      const home = role === "student" ? "#/dashboard" : "#/advisor-dashboard";
      await page.route("**/backend/**", async (route) => {
        const url = route.request().url();
        let data = {
          success: true,
          advisor: { displayName: "Demo Name" },
          availability: [],
          requests: [],
          csrfToken: "test-token",
        };
        if (url.includes("auth/session.php"))
          data.user = {
            role,
            email: "isolated@example.test",
            displayName: "Demo Name",
          };
        else if (url.includes("student-profile/student-profile.php"))
          data = {
            success: true,
            studentName: "Demo Name",
            initials: "DN",
            interests: [],
            stats: [],
            careerTags: [],
            firstName: "Demo",
            lastName: "Name",
            preferredName: "Demo Name",
            email: "isolated@example.test",
            programs: [],
            previousEducation: [],
            revision: 1,
            photoUrl: photo
              ? "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII="
              : null,
          };
        else if (url.includes("interest-groups/groups.php"))
          Object.assign(data, { groups: [], csrfToken: "t" });
        await route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify(data),
        });
      });
      const base =
        process.env.FLOW_BROWSER_FRONTEND || "http://127.0.0.1:5173/";
      await page.goto(base + (role === "student" ? "#/interest-groups" : home));
      const nav = page.getByRole("navigation", {
        name: role === "student" ? "Student navigation" : "Advisor navigation",
        exact: true,
      });
      await nav.waitFor();
      for (const name of ["Dashboard", "Flow AI", "Profile"])
        assert.equal(
          await nav.getByRole("link", { name, exact: true }).count(),
          0,
        );
      if (role === "advisor")
        assert.equal(
          await nav
            .getByRole("link", { name: "Meetings", exact: true })
            .getAttribute("href"),
          profile,
        );
      await page
        .getByRole("link", { name: "Open Demo Name's profile", exact: true })
        .waitFor();
      const identity = page.locator(".app-identity");
      await identity.waitFor();
      assert.equal(await identity.getAttribute("href"), profile);
      const logo = page.getByRole("link", {
        name: "Flow dashboard",
        exact: true,
      });
      assert.equal(await logo.getAttribute("href"), home);
      if (photo) await identity.locator("img").waitFor();
      else assert.equal(await identity.locator(".app-avatar").count(), 1);
      assert.equal(
        await page
          .getByRole("button", { name: "Ask Flow AI", exact: true })
          .count(),
        role === "student" ? 1 : 0,
      );
      // Either visible name or photo/fallback is part of the same link.
      await identity.locator(".app-username").click();
      await page.waitForURL("**/" + profile);
      await logo.click();
      await page.waitForURL("**/" + home);
      await page.setViewportSize({ width: 390, height: 844 });
      await identity.waitFor();
      assert.equal(await identity.locator(".app-username").isVisible(), false);
      await identity.locator(".app-avatar").waitFor({ state: "visible" });
      await identity.locator(".app-avatar").waitFor({ state: "visible" });
      const menu = page.getByRole("button", {
        name: "Open navigation",
        exact: true,
      });
      await menu.click();
      await page
        .getByRole("button", { name: "Close navigation", exact: true })
        .waitFor();
      await page.keyboard.press("Escape");
      await page
        .getByRole("button", { name: "Open navigation", exact: true })
        .waitFor();
      await page.waitForFunction(
        () =>
          document.activeElement?.getAttribute("aria-label") ===
          "Open navigation",
      );
      assert.equal(
        await menu.evaluate((el) => el === document.activeElement),
        true,
      );
      await identity.focus();
      await page.keyboard.press("Enter");
      await page.waitForURL("**/" + profile);
      await identity.locator(".app-avatar").click();
      assert.equal(await identity.getAttribute("href"), profile);
      const rect = await identity.boundingBox();
      assert.ok(rect.x >= 0 && rect.x + rect.width <= 390);
      if (role === "student" && photo)
        await page.screenshot({ path: "/tmp/flow260-student-mobile.png" });
      await page.close();
    }
    console.log(
      "PASS student/advisor links, role logos, photo/fallback, desktop/mobile, keyboard/menu and widget visibility (local mocks)",
    );
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
