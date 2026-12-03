import test from "node:test";
import assert from "node:assert/strict";
test("logout clears session through POST and redirects home; failed logout does not pretend success", async () => {
  const before = {
    window: globalThis.window,
    fetch: globalThis.fetch,
    sessionStorage: globalThis.sessionStorage,
    localStorage: globalThis.localStorage,
  };
  const events = [];
  const stored = new Map();
  globalThis.window = {
    location: {
      href: "https://example.test/team/app/#/profile",
      hash: "/profile",
    },
    dispatchEvent: (e) => events.push(e.type),
  };
  globalThis.sessionStorage = { setItem: (k, v) => stored.set(k, v) };
  globalThis.localStorage = { setItem: (k, v) => stored.set(k, v) };
  try {
    const api = await import("../frontend/lib/api.js?profile-logout-test");
    let request;
    globalThis.fetch = async (url, options) => {
      request = { url: String(url), ...options };
      return {
        ok: true,
        status: 200,
        json: async () => ({ success: true, message: "Logged out" }),
      };
    };
    await api.logOut();
    assert.equal(request.method, "POST");
    assert.match(request.url, /controllers\/auth\/logout.php$/);
    assert.equal(window.location.hash, "/home");
    assert(events.includes("flow:session-expired"));
    assert(stored.has("flow-logged-out"));
    window.location.hash = "/profile";
    globalThis.fetch = async () => ({
      ok: false,
      status: 503,
      json: async () => ({ success: false, message: "Try again" }),
    });
    await assert.rejects(api.logOut(), /Try again/);
    assert.equal(window.location.hash, "/profile");
    globalThis.fetch = async () => ({
      ok: false,
      status: 401,
      json: async () => ({ message: "Not logged in" }),
    });
    const count = events.length;
    await assert.rejects(api.requestApi("protected.php"));
    assert.equal(events.length, count + 1);
    assert.equal(events.at(-1), "flow:session-expired");
  } finally {
    Object.assign(globalThis, before);
  }
});
