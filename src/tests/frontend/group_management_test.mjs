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
  appType: "custom",
});
after(() => vite.close());
const {
  createGroupActions,
  validateGroupDraft,
  validManagedGroup,
  reconcileGroupMetadata,
  clearGroupCommentDrafts,
} = await vite.ssrLoadModule(
  "/pages/student-interest-groups/groupManagement.js",
);
const { default: Controls } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/GroupManagement.jsx",
);
const { commentDraftStorage } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/postInteractions.js",
);
const { requestApi } = await vite.ssrLoadModule("/lib/api.js");
const group = {
  group_id: 42,
  version: 1,
  visibility: "Public",
  current_student_id: 101,
  group_name: "Data People",
  interest_name: "Data Science",
  member_count: 3,
  is_member: true,
  is_admin: true,
  matches_interests: true,
  created_at: "2026-11-09 12:00:00",
};
const saved = (patch = {}) => ({
  success: true,
  group: { ...group, version: 2, ...patch },
});
const rejected = (status, code, message = "Request failed") =>
  Object.assign(new Error(message), { status, code });
function harness(request) {
  let current = group,
    deleted = null,
    unavailable = false,
    calls = [];
  const context = () => ({
    group: current,
    csrfToken: "token",
    onSaved: (g) => {
      current = g;
      store.setContext(context());
    },
    onDeleted: (r) => {
      deleted = r;
    },
    onUnavailable: () => {
      unavailable = true;
    },
  });
  const store = createGroupActions(context(), async (...args) => {
    calls.push(args);
    return request(...args);
  });
  return {
    store,
    calls,
    get current() {
      return current;
    },
    get deleted() {
      return deleted;
    },
    get unavailable() {
      return unavailable;
    },
    update(patch) {
      current = { ...current, ...patch };
      store.setContext(context());
    },
  };
}
const deferred = () => {
  let resolve, reject;
  const promise = new Promise((a, b) => {
    resolve = a;
    reject = b;
  });
  return { promise, resolve, reject };
};

test("only strict server admin capability exposes group management controls", () => {
  for (const is_admin of [true, false, undefined, 1, "true"]) {
    const html = renderToStaticMarkup(
      React.createElement(Controls, {
        group: { ...group, is_admin },
        csrfToken: "token",
      }),
    );
    assert.equal(html.includes('aria-label="Edit group"'), is_admin === true);
    assert.equal(html.includes('aria-label="Delete group"'), is_admin === true);
  }
});
test("draft validation trims PHP whitespace, rejects blanks/types/surrogates and counts Unicode code points", () => {
  for (const group_name of [
    "",
    " \n\t",
    "\u0085\u00a0",
    "😀".repeat(151),
    "\ud800",
    [],
    null,
  ])
    assert.ok(validateGroupDraft({ group_name, interest_name: "Topic" }).error);
  for (const interest_name of ["", "\u0085", "é".repeat(101)])
    assert.ok(validateGroupDraft({ group_name: "Name", interest_name }).error);
  assert.equal(
    validateGroupDraft({
      group_name: "😀".repeat(150),
      interest_name: "é".repeat(100),
      visibility: "Public",
    }).error,
    "",
  );
  assert.deepEqual(
    validateGroupDraft({
      group_name: "\u0085 Name \u00a0",
      interest_name: " Topic ",
      visibility: "Public",
    }),
    {
      group_name: "Name",
      interest_name: "Topic",
      visibility: "Public",
      error: "",
    },
  );
  assert.equal(
    validateGroupDraft({
      group_name: "\uFEFF",
      interest_name: "Topic",
      visibility: "Public",
    }).group_name,
    "\uFEFF",
  );
});
test("edit prefills separate draft/base, Cancel discards it and sends no mutation", () => {
  const h = harness(() => saved());
  h.store.edit();
  assert.equal(h.store.getSnapshot().draft.group_name, group.group_name);
  h.store.change("group_name", "Draft");
  assert.equal(h.current.group_name, group.group_name);
  h.store.cancel();
  assert.equal(h.store.getSnapshot().draft, null);
  assert.equal(h.calls.length, 0);
});
test("Save uses exact PATCH contract and returned metadata; unchanged text succeeds", async () => {
  const h = harness(() => saved());
  h.store.edit();
  await h.store.submit();
  assert.deepEqual(h.calls, [
    [
      "controllers/interest-groups/groups.php",
      {
        method: "PATCH",
        json: {
          group_id: 42,
          version: 1,
          group_name: group.group_name,
          interest_name: group.interest_name,
          visibility: "Public",
        },
        headers: { "X-CSRF-Token": "token" },
      },
    ],
  ]);
  assert.equal(h.current.version, 2);
  assert.equal(h.store.getSnapshot().mode, "view");
});
test("invalid drafts never send requests", async () => {
  const h = harness(() => saved());
  for (const text of ["", " \n", "😀".repeat(151)]) {
    h.store.edit();
    h.store.change("group_name", text);
    await h.store.submit();
    assert.ok(h.store.getSnapshot().error);
  }
  assert.equal(h.calls.length, 0);
});
test("invalid success responses retain saved group and draft", async () => {
  for (const result of [
    { ...saved(), success: false },
    saved({ group_id: 99 }),
    saved({ version: 1 }),
    saved({ version: 3 }),
    saved({ current_student_id: 102 }),
    saved({ created_at: "changed" }),
    saved({ group_name: "Wrong" }),
    saved({ is_admin: 1 }),
    saved({ member_count: -1 }),
  ]) {
    const h = harness(() => result);
    h.store.edit();
    await h.store.submit();
    assert.equal(h.current, group);
    assert.equal(h.store.getSnapshot().draft.group_name, group.group_name);
    assert.ok(h.store.getSnapshot().error);
  }
});
test("duplicate conflict keeps draft editable and retryable", async () => {
  let attempt = 0;
  const h = harness(() => {
    if (!attempt++) throw rejected(409, "duplicate_group");
    return saved({ group_name: "New" });
  });
  h.store.edit();
  await h.store.submit();
  assert.match(h.store.getSnapshot().error, /combination already exists/);
  assert.equal(h.store.getSnapshot().conflict, false);
  h.store.change("group_name", "New");
  await h.store.submit();
  assert.equal(h.current.group_name, "New");
});
test("stale conflict requires separate refresh and explicit review; refresh preserves draft/base", async () => {
  let attempt = 0;
  const h = harness((path) => {
    if (path.includes("?"))
      return { ...saved({ group_name: "Other admin" }), csrfToken: "fresh" };
    if (!attempt++) throw rejected(409, "stale_version");
    return saved({ group_name: "My draft", version: 3 });
  });
  h.store.edit();
  h.store.change("group_name", "My draft");
  await h.store.submit();
  await h.store.submit();
  assert.equal(h.calls.length, 1);
  await h.store.refresh();
  assert.equal(h.store.getSnapshot().base.version, 1);
  assert.equal(h.store.getSnapshot().draft.group_name, "My draft");
  await h.store.submit();
  assert.equal(h.calls.length, 2);
  h.store.reviewLatest();
  await h.store.submit();
  assert.equal(h.current.version, 3);
  assert.equal(h.calls.at(-1)[1].json.version, 2);
});
test("newer metadata never silently rebases a draft or deletion", async () => {
  for (const deleting of [false, true]) {
    const h = harness(() => saved());
    deleting ? h.store.askDelete() : h.store.edit();
    h.update({ version: 2 });
    await h.store.submit(deleting);
    assert.equal(h.calls.length, 0);
    assert.equal(h.store.getSnapshot().conflict, true);
    assert.equal(h.store.getSnapshot().base.version, 1);
  }
});
test("failed saves preserve drafts; refresh supports permission loss and missing-resource recovery", async () => {
  for (const status of [403, 404, 500]) {
    const h = harness(() => {
      throw rejected(status, undefined, "Offline or unavailable");
    });
    h.store.edit();
    h.store.change("group_name", "Keep me");
    await h.store.submit();
    assert.equal(h.store.getSnapshot().draft.group_name, "Keep me");
    assert.equal(h.current, group);
    await h.store.refresh();
    assert.equal(h.unavailable, status === 404);
  }
  const h = harness(() => ({
    ...saved({ is_admin: false, version: 1 }),
    csrfToken: "fresh",
  }));
  h.store.edit();
  await h.store.refresh();
  await h.store.submit();
  assert.equal(h.calls.length, 1);
  assert.ok(h.store.getSnapshot().draft);
});
test("confirmation Cancel sends nothing; delete requires matching validated acknowledgement", async () => {
  const h = harness(() => ({ success: true, group_id: 42 }));
  h.store.askDelete();
  h.store.cancel();
  assert.equal(h.calls.length, 0);
  h.store.askDelete();
  await h.store.submit(true);
  assert.deepEqual(h.calls[0][1], {
    method: "DELETE",
    json: { group_id: 42, version: 1 },
    headers: { "X-CSRF-Token": "token" },
  });
  assert.equal(h.deleted.group_id, 42);
  for (const result of [
    { success: true, group_id: 43 },
    { success: false, group_id: 42 },
    { success: true, group_id: "42" },
  ]) {
    const bad = harness(() => result);
    bad.store.askDelete();
    await bad.store.submit(true);
    assert.equal(bad.deleted, null);
    assert.equal(bad.store.getSnapshot().mode, "delete");
    assert.ok(bad.store.getSnapshot().error);
  }
});
test("failed/stale deletion retains group and requires review for stale retry", async () => {
  for (const status of [403, 404, 500, 409]) {
    const h = harness(() => {
      throw rejected(status, status === 409 ? "stale_version" : undefined);
    });
    h.store.askDelete();
    await h.store.submit(true);
    assert.equal(h.deleted, null);
    assert.equal(h.current, group);
    assert.equal(h.store.getSnapshot().mode, "delete");
    assert.equal(h.store.getSnapshot().conflict, status === 409);
  }
});
test("synchronous lock prevents repeated saves/deletes and overlapping refresh/cancel", async () => {
  for (const deleting of [false, true]) {
    const d = deferred(),
      h = harness(() => d.promise);
    deleting ? h.store.askDelete() : h.store.edit();
    const first = h.store.submit(deleting);
    h.store.submit(deleting);
    h.store.refresh();
    h.store.cancel();
    assert.equal(h.calls.length, 1);
    assert.equal(h.store.getSnapshot().pending, true);
    assert.equal(h.store.getSnapshot().mode, deleting ? "delete" : "edit");
    d.resolve(deleting ? { success: true, group_id: 42 } : saved());
    await first;
    assert.equal(h.store.getSnapshot().pending, false);
  }
});
test("stale metadata cannot overwrite saved detail or restore a deleted group", () => {
  const current = saved().group;
  assert.equal(reconcileGroupMetadata(current, group), current);
  assert.equal(reconcileGroupMetadata(current, current, true), null);
  assert.equal(validManagedGroup(group, 42, 101), true);
  assert.equal(validManagedGroup(group, 42, 102), false);
});
test("stored draft cleanup is scoped to viewer/group, with loaded legacy post fallback", () => {
  const data = new Map();
  globalThis.sessionStorage = {
    get length() {
      return data.size;
    },
    key: (i) => [...data.keys()][i],
    getItem: (key) => data.get(key),
    setItem: (key, value) => data.set(key, value),
    removeItem: (key) => data.delete(key),
  };
  commentDraftStorage(101, 7, 42).write({ draft: "Target" });
  commentDraftStorage(101, 8, 43).write({ draft: "Other" });
  commentDraftStorage(102, 9, 42).write({ draft: "Other viewer" });
  commentDraftStorage(101, 10).write({ draft: "Legacy target" });
  clearGroupCommentDrafts(101, 42, new Set([7, 10]));
  assert.deepEqual(
    [...data.keys()],
    ["flow-comment-draft:101:8", "flow-comment-draft:102:9"],
  );
  assert.equal(JSON.parse(data.get("flow-comment-draft:101:8")).draft, "Other");
  delete globalThis.sessionStorage;
  Object.defineProperty(globalThis, "sessionStorage", {
    configurable: true,
    get() {
      throw new Error("Storage unavailable");
    },
  });
  try {
    assert.doesNotThrow(() => clearGroupCommentDrafts(101, 42, new Set()));
  } finally {
    delete globalThis.sessionStorage;
  }
});
test("API helper exposes string error code while retaining status/message, ignores malformed code", async () => {
  const original = globalThis.fetch;
  try {
    for (const code of ["duplicate_group", "stale_version", null, {}]) {
      globalThis.fetch = async () => ({
        ok: false,
        status: 409,
        json: async () => ({ success: false, message: "Conflict", code }),
      });
      await assert.rejects(
        requestApi("test"),
        (e) =>
          e.status === 409 &&
          e.message === "Conflict" &&
          e.code === (typeof code === "string" ? code : undefined),
      );
    }
    globalThis.fetch = async () => ({
      ok: true,
      status: 200,
      json: async () => ({ success: true, value: 7 }),
    });
    assert.equal((await requestApi("test")).value, 7);
  } finally {
    globalThis.fetch = original;
  }
});

test("visibility updates persist only on matching success; cancel and failure retain saved visibility", async () => {
  const h = harness(() => saved({ visibility: "Private" }));
  h.store.edit();
  h.store.change("visibility", "Private");
  assert.equal(h.current.visibility, "Public");
  h.store.cancel();
  assert.equal(h.current.visibility, "Public");
  assert.equal(h.calls.length, 0);
  h.store.edit();
  h.store.change("visibility", "Private");
  await h.store.submit();
  assert.equal(h.calls[0][1].json.visibility, "Private");
  assert.equal(h.current.visibility, "Private");
  const bad = harness(() => saved());
  bad.store.edit();
  bad.store.change("visibility", "Private");
  await bad.store.submit();
  assert.equal(bad.current.visibility, "Public");
  assert.equal(bad.store.getSnapshot().draft.visibility, "Private");
  assert.match(bad.store.getSnapshot().error, /incomplete/);
  const offline = harness(() => {
    throw new Error("Offline");
  });
  offline.store.edit();
  offline.store.change("visibility", "Private");
  await offline.store.submit();
  assert.equal(offline.current.visibility, "Public");
  assert.equal(offline.store.getSnapshot().draft.visibility, "Private");
});

test("invalid visibility sends no update and ordinary members cannot enter editing", async () => {
  for (const visibility of [undefined, null, "public", "", "unsupported"]) {
    const h = harness(() => saved());
    h.store.edit();
    h.store.change("visibility", visibility);
    await h.store.submit();
    assert.equal(h.calls.length, 0);
    assert.match(h.store.getSnapshot().error, /Visibility/);
  }
  const h = harness(() => saved());
  h.update({ is_admin: false });
  h.store.edit();
  await h.store.submit();
  assert.equal(h.store.getSnapshot().mode, "view");
  assert.equal(h.calls.length, 0);
});
