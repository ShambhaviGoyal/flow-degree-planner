import test from "node:test";
import assert from "node:assert/strict";
import {
  profileDraft,
  photoError,
  linesToList,
  saveProfile,
} from "../frontend/pages/student-profile/profileEditor.js";
test("profile edit draft preserves saved state on cancel and cleans list inputs", () => {
  const original = {
    firstName: "Alex",
    programs: [{ id: 11, name: "Accounting BS" }],
  };
  const draft = profileDraft(original);
  draft.firstName = "Other";
  draft.programs[0].name = "Other";
  assert.equal(original.firstName, "Alex");
  assert.equal(original.programs[0].name, "Accounting BS");
  assert.deepEqual(linesToList(" Research\n\nresearch\nAnalytics "), [
    "research",
    "Analytics",
  ]);
});
test("photo picker rejects unsupported, empty and oversized files", () => {
  assert(photoError({ type: "image/svg+xml", size: 10 }));
  assert(photoError({ type: "image/png", size: 0 }));
  assert(photoError({ type: "image/png", size: 2097153 }));
  assert.equal(photoError({ type: "image/jpeg", size: 2097152 }), "");
});
test("save uses multipart photo, session token and server error status", async () => {
  const oldFetch = globalThis.fetch,
    oldWindow = globalThis.window;
  globalThis.window = {
    location: { href: "https://example.test/team/app/#/profile" },
  };
  let options;
  globalThis.fetch = async (url, opts) => {
    options = opts;
    assert.equal(
      String(url),
      "https://example.test/team/backend/controllers/student-profile/student-profile.php",
    );
    return { ok: true, json: async () => ({ studentName: "Alex" }) };
  };
  try {
    await saveProfile({ revision: 1 }, new Blob(["picture"]), false, "token");
    assert.equal(options.headers["X-CSRF-Token"], "token");
    assert.equal(options.credentials, "same-origin");
    assert(options.body instanceof FormData);
    assert.equal(options.body.get("removePhoto"), "0");
    assert.equal(await options.body.get("photo").text(), "picture");
    globalThis.fetch = async () => ({
      ok: false,
      status: 409,
      json: async () => ({ error: "Reload profile" }),
    });
    await assert.rejects(
      saveProfile({}, null, false, "token"),
      (e) => e.status === 409 && e.message === "Reload profile",
    );
  } finally {
    globalThis.fetch = oldFetch;
    globalThis.window = oldWindow;
  }
});
