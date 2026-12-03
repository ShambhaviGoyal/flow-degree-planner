import test, { after } from "node:test";
import assert from "node:assert/strict";
import { createServer } from "vite";
import {
  attachmentLimits as limits,
  validatePostAttachments as validate,
  postCreationOptions,
  authorizedAttachmentURL,
  validPostAttachment,
} from "../../frontend/pages/student-interest-groups/postAttachments.js";
globalThis.window = {
  location: { href: "http://localhost:5173/" },
  dispatchEvent() {},
};
const file = (name, size) => ({ name, size });
test("approved attachment limits include boundaries, count, total, empty and unsupported files", () => {
  assert.equal(validate([]), "");
  for (const ext of ["jpg", "jpeg", "png", "webp"]) {
    assert.equal(validate([file(`photo.${ext}`, limits.image)]), "");
    assert.match(validate([file(`photo.${ext}`, limits.image + 1)]), /2 MiB/);
  }
  assert.equal(validate([file("guide.pdf", limits.pdf)]), "");
  assert.match(validate([file("guide.pdf", limits.pdf + 1)]), /2 MiB/);
  assert.equal(
    validate([file("a.pdf", limits.pdf), file("b.pdf", limits.pdf)]),
    "",
  );
  assert.equal(limits.total, 6291456);
  assert.equal(validate(Array(3).fill(file("a.pdf", limits.pdf))), "");
  assert.match(validate([file("a.pdf", limits.pdf + 1)]), /2 MiB/);
  assert.match(validate(Array(4).fill(file("a.png", 1))), /at most 3/);
  assert.match(validate([file("a.png", 0)]), /empty/);
  assert.match(validate([file("a.svg", 1)]), /choose JPEG/);
});
test("creation preserves JSON callers and builds repeated multipart fields with CSRF and no boundary header", () => {
  assert.deepEqual(postCreationOptions(7, "Text", [], "token").json, {
    group_id: 7,
    body: "Text",
  });
  const files = [new File(["a"], "a.png"), new File(["pdf"], "b.pdf")];
  const options = postCreationOptions(7, "Text", files, "token");
  assert.deepEqual(options.headers, { "X-CSRF-Token": "token" });
  assert.equal(options.formData.get("group_id"), "7");
  assert.equal(options.formData.get("body"), "Text");
  assert.deepEqual(
    options.formData.getAll("attachments[]").map((f) => f.name),
    ["a.png", "b.pdf"],
  );
});
const attachment = {
  attachment_id: 1,
  filename: "a.png",
  mime_type: "image/png",
  size_bytes: 10,
  kind: "image",
  width: 1,
  height: 1,
  url: "../backend/controllers/interest-groups/attachments.php?attachment_id=1",
};
test("rendered metadata must use the authorized sibling controller, matching ID and valid MIME/dimensions", () => {
  assert.ok(validPostAttachment(attachment));
  for (const change of [
    { url: "https://example.test/file.png" },
    { url: "/uploads/a.png" },
    { attachment_id: 2 },
    { mime_type: "text/html" },
    { width: 4097 },
  ])
    assert.equal(validPostAttachment({ ...attachment, ...change }), false);
  assert.equal(
    authorizedAttachmentURL(
      attachment,
      "https://example.test/team/app/#/group",
    ),
    "https://example.test/team/backend/controllers/interest-groups/attachments.php?attachment_id=1",
  );
});
test("legacy PDF metadata remains readable without allowing new oversized selection", () => {
  const old = {
    ...attachment,
    kind: "document",
    mime_type: "application/pdf",
    filename: "legacy.pdf",
    width: null,
    height: null,
    size_bytes: 5242880,
  };
  assert.ok(validPostAttachment(old));
  assert.equal(validPostAttachment({ ...old, size_bytes: 5242881 }), false);
  assert.match(validate([file(old.filename, old.size_bytes)]), /2 MiB/);
});
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(() => vite.close());
const { requestApi } = await vite.ssrLoadModule("/lib/api.js");
test("shared API client passes native FormData through and leaves Content-Type to the browser", async () => {
  const old = globalThis.fetch;
  try {
    globalThis.fetch = async (_url, options) => {
      assert.ok(options.body instanceof FormData);
      assert.equal(options.headers["Content-Type"], undefined);
      assert.equal(options.headers["X-CSRF-Token"], "token");
      assert.equal(options.credentials, "same-origin");
      return { ok: true, status: 201, json: async () => ({ success: true }) };
    };
    await requestApi(
      "controllers/interest-groups/posts.php",
      postCreationOptions(7, "Text", [new File(["x"], "a.png")], "token"),
    );
  } finally {
    globalThis.fetch = old;
  }
});
