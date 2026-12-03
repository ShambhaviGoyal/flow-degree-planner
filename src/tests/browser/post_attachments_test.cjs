// Requires the disposable attachment_http_setup.php fixture and local PHP/Vite servers.
// Never run against a deployed application. Only the explicit failure/delay cases mock POST.
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE_PATH || "playwright",
);
const assert = require("node:assert/strict");
const fs = require("node:fs");
const front = process.env.FLOW_BROWSER_FRONTEND || "http://127.0.0.1:5173/";
const back = process.env.FLOW_BROWSER_BACKEND || "http://127.0.0.1:8080";
const png = {
  name: "robotics.png",
  mimeType: "image/png",
  buffer: Buffer.from(
    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=",
    "base64",
  ),
};
const pdf = {
  name: "meeting.pdf",
  mimeType: "application/pdf",
  buffer: Buffer.from(
    "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n",
  ),
};
(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.FLOW_BROWSER_CHROME
      ? { executablePath: process.env.FLOW_BROWSER_CHROME }
      : {}),
  });
  try {
    const context = await browser.newContext({
      viewport: { width: 1280, height: 1000 },
    });
    await context.request.get(back + "/__test/session?user=1");
    const token = (
      await (
        await context.request.get(
          back + "/backend/controllers/interest-groups/groups.php",
        )
      ).json()
    ).csrfToken;
    const create = async (visibility) => {
      const response = await context.request.post(
        back + "/backend/controllers/interest-groups/groups.php",
        {
          headers: { "X-CSRF-Token": token },
          data: {
            group_name: "Attachment browser " + visibility + " " + Date.now(),
            interest_name: "Robotics",
            visibility,
          },
        },
      );
      const result = await response.json();
      assert.ok(result.success, JSON.stringify(result));
      return result.group.group_id;
    };
    const publicId = await create("Public"),
      privateId = await create("Private");
    await context.request.get(back + "/__test/session?user=2");
    const memberToken = (
      await (
        await context.request.get(
          back + "/backend/controllers/interest-groups/groups.php",
        )
      ).json()
    ).csrfToken;
    assert.equal(
      (
        await context.request.post(
          back + "/backend/controllers/interest-groups/memberships.php",
          {
            headers: { "X-CSRF-Token": memberToken },
            data: { group_id: publicId, action: "join" },
          },
        )
      ).status(),
      200,
    );
    await context.request.get(back + "/__test/session?user=1");
    const page = await context.newPage();
    await page.addInitScript(() => {
      window.previewURLs = new Set();
      window.revokedURLs = [];
      const create = URL.createObjectURL.bind(URL),
        revoke = URL.revokeObjectURL.bind(URL);
      URL.createObjectURL = (blob) => {
        const url = create(blob);
        window.previewURLs.add(url);
        return url;
      };
      URL.revokeObjectURL = (url) => {
        window.previewURLs.delete(url);
        window.revokedURLs.push(url);
        revoke(url);
      };
    });
    const visit = async (id) => {
      await page.goto(front + "#/interest-group?group_id=" + id);
      await page.locator("#interest-group-post-body").waitFor();
    };
    const composer = page
      .locator(".interest-group-composer")
      .filter({ has: page.locator("#interest-group-post-body") });
    const body = page.locator("#interest-group-post-body"),
      input = page.locator("#post-attachment-files");
    const postButton = composer.locator('button[type="submit"]');
    const check = async (name, fn) => {
      await fn();
      console.log("PASS", name);
    };
    await visit(publicId);
    await check(
      "Selection, previews, removal, limits and text requirement",
      async () => {
        await input.setInputFiles([png, pdf]);
        assert.equal(
          await composer.locator(".post-selected-attachments li").count(),
          2,
        );
        await composer.getByAltText("Preview of robotics.png").waitFor();
        await composer
          .getByRole("button", { name: "Remove robotics.png" })
          .click();
        assert.equal(await page.evaluate(() => window.previewURLs.size), 0);
        await input.setInputFiles({
          name: "bad.txt",
          mimeType: "text/plain",
          buffer: Buffer.from("x"),
        });
        await composer.getByText(/choose JPEG/).waitFor();
        await input.setInputFiles([png, png, png]);
        await composer.getByText(/at most 3/).waitFor();
        await input.setInputFiles({ ...png, buffer: Buffer.alloc(2097153) });
        await composer.getByText(/2 MiB or smaller/).waitFor();
        await postButton.click();
        await composer.getByText("Write a post before submitting.").waitFor();
        await input.setInputFiles(png);
      },
    );
    let created;
    const text = "Attachment frontend " + Date.now();
    await body.fill(text);
    await check(
      "Recoverable failure retains text/files and prevents duplicate multipart submissions",
      async () => {
        let release, started;
        const gate = new Promise((r) => (release = r)),
          seen = new Promise((r) => (started = r));
        let count = 0;
        await page.route("**/interest-groups/posts.php", async (route) => {
          const r = route.request();
          if (r.method() !== "POST") return route.continue();
          count++;
          assert.match(
            r.headers()["content-type"],
            /^multipart\/form-data; boundary=/,
          );
          assert.ok(r.headers()["x-csrf-token"]);
          const data = r.postDataBuffer().toString();
          assert.match(data, /name="attachments\[\]"; filename="robotics.png"/);
          assert.match(data, /name="group_id"/);
          assert.match(data, /name="body"/);
          started();
          await gate;
          await route.fulfill({
            status: 503,
            contentType: "application/json",
            body: JSON.stringify({
              success: false,
              message: "Isolated storage failure",
            }),
          });
        });
        await postButton.click();
        await Promise.race([
          seen,
          new Promise((_, reject) =>
            setTimeout(
              () =>
                reject(new Error("Upload request not observed: " + "timeout")),
              8000,
            ),
          ),
        ]);
        assert.equal(await postButton.isDisabled(), true);
        await composer.locator("form").evaluate((f) => {
          f.requestSubmit();
          f.requestSubmit();
        });
        release();
        await composer.getByText("Isolated storage failure").waitFor();
        assert.equal(count, 1);
        assert.equal(await body.inputValue(), text);
        assert.equal(
          await composer.locator(".post-selected-attachments li").count(),
          2,
        );
        await page.unroute("**/interest-groups/posts.php");
      },
    );
    await check(
      "Real multipart upload, image/PDF delivery, clearing, and reload persistence",
      async () => {
        const saved = page.waitForResponse(
          (r) =>
            r.url().endsWith("/posts.php") && r.request().method() === "POST",
        );
        await postButton.click();
        const response = await saved;
        const data = await response.json();
        assert.equal(response.status(), 201, JSON.stringify(data));
        created = data.post;
        await page
          .getByText("Your post was published.", { exact: true })
          .waitFor();
        assert.equal(created.attachments.length, 2);
        assert.equal(await body.inputValue(), "");
        assert.equal(
          await composer.locator(".post-selected-attachments li").count(),
          0,
        );
        assert.equal(await page.evaluate(() => window.previewURLs.size), 0);
        await page.getByAltText("robotics.png", { exact: true }).waitFor();
        assert.equal(
          await page
            .getByAltText("robotics.png", { exact: true })
            .evaluate((i) => i.complete && i.naturalWidth === 1),
          true,
        );
        const download = page.waitForEvent("download");
        await page.getByRole("link", { name: "Download meeting.pdf" }).click();
        const item = await download;
        assert.equal(item.suggestedFilename(), "meeting.pdf");
        assert.equal(await item.failure(), null);
        await page.reload();
        await page.getByText(text, { exact: true }).waitFor();
        await page
          .getByRole("link", { name: "Download meeting.pdf" })
          .waitFor();
      },
    );
    await check(
      "Text editing keeps attachments; unavailable image/PDF failures stay inside post",
      async () => {
        const card = page
          .locator(".interest-group-post")
          .filter({ hasText: text });
        await card.getByRole("button", { name: /^Edit post by/ }).click();
        await card
          .getByLabel("Edit post", { exact: true })
          .fill(text + " edited");
        await card.getByRole("button", { name: "Save", exact: true }).click();
        await page.getByText(text + " edited", { exact: true }).waitFor();
        await page.reload();
        await page.getByText(text + " edited", { exact: true }).waitFor();
        await page.route("**/attachments.php?*", (route) =>
          route.fulfill({
            status: 404,
            contentType: "application/json",
            body: '{"success":false}',
          }),
        );
        await page.reload();
        await page.getByText("Image unavailable: robotics.png").waitFor();
        await page.getByRole("link", { name: "Download meeting.pdf" }).click();
        await page.getByText(/This document is unavailable/).waitFor();
        await page.unroute("**/attachments.php?*");
        await page.getByRole("button", { name: "Try image again" }).click();
        await page.getByAltText("robotics.png", { exact: true }).waitFor();
      },
    );
    await check(
      "Narrow layout, accessible controls, group/account scoping and URL cleanup",
      async () => {
        await page.setViewportSize({ width: 390, height: 844 });
        await body.fill("Must not cross groups");
        await input.setInputFiles(png);
        await composer
          .getByRole("button", { name: "Remove robotics.png" })
          .focus();
        assert.equal(
          await page.evaluate(() =>
            document.activeElement.getAttribute("aria-label"),
          ),
          "Remove robotics.png",
        );
        assert.equal(
          await page.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
          ),
          true,
        );
        await page
          .getByRole("button", { name: "Ask Flow AI", exact: true })
          .waitFor();
        fs.mkdirSync("/tmp/flow263-browser", { recursive: true });
        await page.screenshot({
          path: "/tmp/flow263-browser/narrow.png",
          fullPage: true,
        });
        await page.evaluate((id) => {
          location.hash = "/interest-group?group_id=" + id;
        }, privateId);
        await body.waitFor();
        assert.equal(await body.inputValue(), "");
        assert.equal(await page.evaluate(() => window.previewURLs.size), 0);
        await visit(publicId);
        await body.fill("Must not cross accounts");
        await input.setInputFiles(png);
        await context.request.get(back + "/__test/session?user=2");
        await page.evaluate(() => {
          location.hash = "/interest-groups";
        });
        await page
          .getByRole("heading", { name: "Interest Groups", exact: true })
          .waitFor();
        await page.evaluate((id) => {
          location.hash = "/interest-group?group_id=" + id;
        }, publicId);
        await body.waitFor();
        assert.equal(await body.inputValue(), "");
        assert.equal(
          await composer.locator(".post-selected-attachments li").count(),
          0,
        );
      },
    );
    await context.request.get(back + "/__test/session?user=1");
    await visit(publicId);
    await page.reload();
    await body.waitFor();
    await check(
      "Navigating away during upload clears previews and ignores late failures",
      async () => {
        await body.fill("Obsolete upload");
        await input.setInputFiles(png);
        let release, started;
        const gate = new Promise((r) => (release = r)),
          seen = new Promise((r) => (started = r));
        await page.route("**/interest-groups/posts.php", async (route) => {
          started();
          await gate;
          await route
            .fulfill({
              status: 503,
              contentType: "application/json",
              body: JSON.stringify({
                success: false,
                message: "Obsolete failure",
              }),
            })
            .catch(() => {});
        });
        await postButton.click();
        await seen;
        await page.evaluate(() => {
          location.hash = "/interest-groups";
        });
        await page
          .getByRole("heading", { name: "Interest Groups", exact: true })
          .waitFor();
        assert.equal(await page.evaluate(() => window.previewURLs.size), 0);
        release();
        await page.unroute("**/interest-groups/posts.php");
        await visit(publicId);
        assert.equal(await body.inputValue(), "");
        assert.equal(
          await page.getByText("Obsolete failure", { exact: true }).count(),
          0,
        );
      },
    );
    await check(
      "Existing JSON text-only creation and post deletion remain functional",
      async () => {
        await body.fill("Text only fixture");
        const sent = page.waitForRequest(
          (r) => r.url().endsWith("/posts.php") && r.method() === "POST",
        );
        await postButton.click();
        const request = await sent;
        assert.match(request.headers()["content-type"], /application\/json/);
        await page
          .getByText("Your post was published.", { exact: true })
          .waitFor();
        const card = page
          .locator(".interest-group-post")
          .filter({ hasText: text + " edited" });
        await card.getByRole("button", { name: /^Delete post by/ }).click();
        await page
          .getByRole("dialog")
          .getByRole("button", { name: "Delete", exact: true })
          .click();
        await card.waitFor({ state: "detached" });
        await page.reload();
        assert.equal(
          await page.getByText(text + " edited", { exact: true }).count(),
          0,
        );
      },
    );
    await check(
      "Private outsider and pending applicant cannot render or fetch attachments",
      async () => {
        const csrf = (
          await (
            await context.request.get(
              back + "/backend/controllers/interest-groups/groups.php",
            )
          ).json()
        ).csrfToken;
        const response = await context.request.post(
          back + "/backend/controllers/interest-groups/posts.php",
          {
            headers: { "X-CSRF-Token": csrf },
            multipart: {
              group_id: String(privateId),
              body: "Private attachment fixture",
              "attachments[]": png,
            },
          },
        );
        const result = await response.json();
        assert.equal(response.status(), 201, JSON.stringify(result));
        const delivery = new URL(result.post.attachments[0].url, back + "/app/")
          .href;
        const outsider = await browser.newContext();
        await outsider.request.get(back + "/__test/session?user=3");
        const outsiderToken = (
          await (
            await outsider.request.get(
              back + "/backend/controllers/interest-groups/groups.php",
            )
          ).json()
        ).csrfToken;
        const outsiderPage = await outsider.newPage();
        let attachmentReads = 0;
        outsiderPage.on("request", (r) => {
          if (r.url().includes("/attachments.php")) attachmentReads++;
        });
        for (const pending of [false, true]) {
          if (pending)
            assert.equal(
              (
                await outsider.request.post(
                  back + "/backend/controllers/interest-groups/memberships.php",
                  {
                    headers: { "X-CSRF-Token": outsiderToken },
                    data: { group_id: privateId, action: "request" },
                  },
                )
              ).status(),
              200,
            );
          await outsiderPage.goto(
            front + "#/interest-group?group_id=" + privateId,
          );
          await outsiderPage.reload();
          if (pending)
            await outsiderPage
              .getByText("Pending admin approval", { exact: true })
              .waitFor();
          else
            await outsiderPage
              .getByRole("button", { name: "Request to Join", exact: true })
              .waitFor();
          assert.equal(
            await outsiderPage
              .getByText("Private attachment fixture", { exact: true })
              .count(),
            0,
          );
          assert.equal(
            await outsiderPage.locator(".post-attachments").count(),
            0,
          );
          assert.equal(attachmentReads, 0);
          assert.equal((await outsider.request.get(delivery)).status(), 403);
        }
        await outsider.close();
      },
    );
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
