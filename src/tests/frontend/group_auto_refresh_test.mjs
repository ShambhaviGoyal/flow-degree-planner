import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
globalThis.window = {
  location: { href: "http://localhost:5173/" },
  dispatchEvent: () => true,
};
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  optimizeDeps: { noDiscovery: true, include: [] },
  appType: "custom",
});
after(() => vite.close());
const { startAutoRefresh } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/autoRefresh.js",
);
const { createPostInteractions } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/postInteractions.js",
);
const { default: Interactions } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/PostInteractions.jsx",
);
const post = {
  post_id: 1,
  group_id: 2,
  author_name: "Alice",
  comment_count: 0,
  like_count: 0,
  liked_by_me: false,
  can_like: true,
  can_comment: true,
};
const summary = (extra = {}) => ({
  success: true,
  group_id: 2,
  post_id: 1,
  ...post,
  csrfToken: "token",
  ...extra,
});
function harness(read) {
  const page = new EventTarget();
  page.visibilityState = "visible";
  const events = new EventTarget();
  const timers = new Map();
  let id = 0;
  const stop = startAutoRefresh(read, {
    page,
    events,
    schedule: (fn, ms) => {
      assert.equal(ms, 30000);
      timers.set(++id, fn);
      return id;
    },
    cancel: (key) => timers.delete(key),
  });
  return {
    page,
    events,
    timers,
    stop,
    tick: async () => {
      const [key, fn] = timers.entries().next().value;
      timers.delete(key);
      await fn();
    },
  };
}
test("automatic reads repeat every 30 seconds and stop on cleanup", async () => {
  let calls = 0;
  const h = harness(() => calls++);
  assert.equal(calls, 0);
  await h.tick();
  await h.tick();
  assert.equal(calls, 2);
  h.stop();
  assert.equal(h.timers.size, 0);
  h.events.dispatchEvent(new Event("focus"));
  assert.equal(calls, 2);
});
test("hidden pages pause; returning, focus and reconnect refresh without overlapping reads", async () => {
  let calls = 0,
    finish;
  const h = harness(() => {
    calls++;
    return new Promise((r) => (finish = r));
  });
  h.page.visibilityState = "hidden";
  h.page.dispatchEvent(new Event("visibilitychange"));
  assert.equal(h.timers.size, 0);
  h.events.dispatchEvent(new Event("online"));
  assert.equal(calls, 0);
  h.page.visibilityState = "visible";
  h.page.dispatchEvent(new Event("visibilitychange"));
  assert.equal(calls, 1);
  h.events.dispatchEvent(new Event("focus"));
  h.events.dispatchEvent(new Event("online"));
  assert.equal(calls, 1);
  h.stop();
  finish();
  await Promise.resolve();
  await Promise.resolve();
  assert.equal(h.timers.size, 0);
});
test("failed automatic reads schedule another attempt without unhandled rejection", async () => {
  const h = harness(() => Promise.reject(new Error("offline")));
  await h.tick();
  assert.equal(h.timers.size, 1);
  h.stop();
});
test("background refresh preserves draft and validation error without disabling the heart", async () => {
  let resolve;
  const store = createPostInteractions(
    post,
    () => "token",
    () => new Promise((r) => (resolve = r)),
  );
  store.setDraft("   ");
  await store.submitComment();
  const error = store.getSnapshot().commentError;
  const reading = store.refresh({ background: true });
  assert.equal(store.getSnapshot().likePending, false);
  assert.equal(store.getSnapshot().draft, "   ");
  resolve(summary({ like_count: 4 }));
  await reading;
  assert.equal(store.getSnapshot().summary.like_count, 4);
  assert.equal(store.getSnapshot().draft, "   ");
  assert.equal(store.getSnapshot().commentError, error);
});
test("a late background read cannot revert a newer like mutation", async () => {
  let resolve;
  const store = createPostInteractions(
    post,
    () => "token",
    (_url, options) =>
      options?.method
        ? Promise.resolve(summary({ like_count: 1, liked_by_me: true }))
        : new Promise((r) => (resolve = r)),
  );
  const reading = store.refresh({ background: true });
  await store.toggleLike();
  resolve(summary());
  await reading;
  assert.equal(store.getSnapshot().summary.liked_by_me, true);
  assert.equal(store.getSnapshot().summary.like_count, 1);
});
test("interaction icons retain accessible labels, counts and selected state without refresh buttons", () => {
  for (const liked_by_me of [false, true]) {
    const value = { ...post, liked_by_me, like_count: 3 };
    const html = renderToStaticMarkup(
      React.createElement(Interactions, {
        post: value,
        store: createPostInteractions(value),
        formatDate: (d) => d,
      }),
    );
    assert.match(
      html,
      new RegExp(`aria-label="${liked_by_me ? "Unlike" : "Like"} \\(3\\)"`),
    );
    assert.match(html, /aria-label="Show comments \(0\)"/);
    assert.match(html, new RegExp(`aria-pressed="${liked_by_me}"`));
    assert.match(html, /<svg/);
    assert.doesNotMatch(html, /Refresh interactions/);
  }
});
