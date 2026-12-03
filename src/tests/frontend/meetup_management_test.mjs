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
  createMeetupActions,
  meetupDraft,
  validateMeetupDraft,
  reconcileEvents,
  consumeProposal,
  eventsEmptyState,
} = await vite.ssrLoadModule(
  "/pages/student-interest-groups/meetupManagement.js",
);
const { utcToEasternInput, easternLocalToUtc } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/meetupTime.js",
);
const { createNoticeTimer } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/EventsNotice.jsx",
);
const { default: Card } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/ManagedMeetupCard.jsx",
);
const meetup = {
  meetup_id: 4,
  group_id: 42,
  slot_id: 8,
  version: 1,
  title: "Study",
  location: "Library",
  starts_at: "2099-01-15T15:00:01Z",
  ends_at: "2099-01-15T16:00:01Z",
  source_times_match: true,
};
const success = (extra) => ({
  success: true,
  display_timezone: "America/New_York",
  ...extra,
});
const saved = (extra = {}) =>
  success({ meetup: { ...meetup, version: 2, ...extra } });
const removed = () =>
  success({
    meetup_id: 4,
    group_id: 42,
    source_slot_id: 8,
    source_slot_state: "consumed",
  });
function harness(request, isAdmin = true) {
  let current = meetup,
    deleted = false,
    busy = 0;
  const context = () => ({
    meetup: current,
    isAdmin,
    csrfToken: "token",
    onSaved: (m) => {
      current = m;
    },
    onDeleted: () => {
      deleted = true;
    },
    onBusy: (b) => (busy += b ? 1 : -1),
  });
  const store = createMeetupActions(context(), request);
  return {
    store,
    get current() {
      return current;
    },
    get deleted() {
      return deleted;
    },
    get busy() {
      return busy;
    },
    update: (m) => {
      current = m;
      store.setContext(context());
    },
  };
}
const deferred = () => {
  let resolve;
  const promise = new Promise((r) => (resolve = r));
  return { promise, resolve };
};

test("admin-only controls are independent of original publisher", () => {
  for (const isAdmin of [false, true]) {
    const html = renderToStaticMarkup(
      React.createElement(Card, { meetup, isAdmin, csrfToken: "token" }),
    );
    assert.equal(html.includes("Edit meetup Study"), isAdmin);
    assert.equal(html.includes("Delete meetup Study"), isAdmin);
  }
});
test("UTC prefill preserves ET standard/daylight time and seconds, independent of browser zone", () => {
  assert.equal(utcToEasternInput(meetup.starts_at), "2099-01-15T10:00:01");
  assert.equal(
    utcToEasternInput("2099-07-15T14:00:00Z"),
    "2099-07-15T10:00:00",
  );
  assert.equal(easternLocalToUtc("2099-01-15T10:00:01"), meetup.starts_at);
  assert.equal(easternLocalToUtc("2027-03-14T02:30"), null);
  assert.equal(easternLocalToUtc("2027-11-07T01:30"), null);
});
test("validation handles limits, DST, past corrections, unchanged saves and new past schedules", () => {
  const draft = meetupDraft(meetup);
  for (const patch of [
    { title: " " },
    { location: " " },
    { title: "é".repeat(151) },
    { location: "😀".repeat(201) },
    { start: "bad" },
    { end: draft.start },
    { start: "2027-03-14T02:30" },
  ])
    assert.ok(validateMeetupDraft({ ...draft, ...patch }, meetup).error);
  assert.equal(
    validateMeetupDraft(
      { ...draft, title: "😀".repeat(150), location: "é".repeat(200) },
      meetup,
    ).error,
    "",
  );
  const past = {
    ...meetup,
    starts_at: "2020-01-01T15:00:00Z",
    ends_at: "2020-01-01T16:00:00Z",
  };
  assert.equal(
    validateMeetupDraft({ ...meetupDraft(past), title: "Correction" }, past)
      .error,
    "",
  );
  assert.ok(
    validateMeetupDraft(
      { ...draft, start: "2020-01-01T10:00", end: "2020-01-01T11:00" },
      meetup,
    ).error,
  );
});
test("Save uses exact PATCH with captured version and returned meetup; Cancel sends nothing", async () => {
  const calls = [];
  const h = harness(async (p, o) => {
    calls.push({ p, o });
    return saved({ title: "Saved title" });
  });
  h.store.edit();
  assert.deepEqual(h.store.getSnapshot().draft, meetupDraft(meetup));
  h.store.change("title", "Cancelled");
  h.store.cancel();
  assert.equal(calls.length, 0);
  assert.equal(h.current.title, "Study");
  h.store.edit();
  h.store.change("title", " Saved title ");
  await h.store.submit();
  assert.deepEqual(calls[0].o.json, {
    group_id: 42,
    meetup_id: 4,
    version: 1,
    title: "Saved title",
    location: "Library",
    starts_at: meetup.starts_at,
    ends_at: meetup.ends_at,
  });
  assert.equal(calls[0].o.method, "PATCH");
  assert.equal(calls[0].o.headers["X-CSRF-Token"], "token");
  assert.equal(h.current.version, 2);
  assert.equal(h.current.title, "Saved title");
  assert.equal(h.store.getSnapshot().mode, "view");
});
test("deletion Cancel preserves meetup; only validated DELETE identity removes target", async () => {
  const calls = [];
  const h = harness(async (p, o) => {
    calls.push(o);
    return removed();
  });
  h.store.askDelete();
  h.store.cancel();
  assert.equal(calls.length, 0);
  assert.equal(h.deleted, false);
  h.store.askDelete();
  await h.store.submit(true);
  assert.equal(calls[0].method, "DELETE");
  assert.deepEqual(calls[0].json, { group_id: 42, meetup_id: 4, version: 1 });
  assert.equal(h.deleted, true);
});
test("per-meetup synchronous locks block repeated saves/deletes and cancellation while pending", async () => {
  for (const deleting of [false, true]) {
    const wait = deferred();
    let calls = 0;
    const h = harness(async () => {
      calls++;
      return wait.promise;
    });
    deleting ? h.store.askDelete() : h.store.edit();
    const pending = h.store.submit(deleting);
    assert.equal(h.busy, 1);
    h.store.cancel();
    await h.store.submit(deleting);
    assert.equal(calls, 1);
    assert.equal(h.store.getSnapshot().pending, true);
    wait.resolve(deleting ? removed() : saved());
    await pending;
    assert.equal(h.busy, 0);
  }
});
test("failed requests retain drafts and meetup for retry without optimistic success", async () => {
  let fail = true;
  const h = harness(async () => {
    if (fail) {
      fail = false;
      throw new Error("Offline");
    }
    return saved();
  });
  h.store.edit();
  h.store.change("title", "Keep draft");
  await h.store.submit();
  assert.equal(h.store.getSnapshot().draft.title, "Keep draft");
  assert.equal(h.current.version, 1);
  assert.equal(h.store.getSnapshot().error, "Offline");
  await h.store.submit();
  assert.equal(h.current.version, 2);
  const d = harness(async () => {
    throw new Error("Cannot delete");
  });
  d.store.askDelete();
  await d.store.submit(true);
  assert.equal(d.deleted, false);
  assert.equal(d.store.getSnapshot().mode, "delete");
});
test("409 keeps draft/base version, refresh does not adopt newer version until explicit review", async () => {
  const calls = [];
  let conflict = true;
  const h = harness(async (p, o) => {
    calls.push(o.json);
    if (conflict) throw Object.assign(new Error("Changed"), { status: 409 });
    return saved({ version: 3 });
  });
  h.store.edit();
  h.store.change("title", "Local draft");
  await h.store.submit();
  assert.equal(h.store.getSnapshot().conflict, true);
  h.update({ ...meetup, version: 2, title: "Another admin" });
  await h.store.submit();
  assert.equal(calls.length, 1);
  assert.equal(h.store.getSnapshot().base.version, 1);
  assert.equal(h.store.getSnapshot().draft.title, "Local draft");
  h.store.reviewLatest();
  conflict = false;
  await h.store.submit();
  assert.equal(calls[1].version, 2);
  assert.equal(h.current.version, 3);
});
test("malformed/wrong resource responses keep draft or target and show errors", async () => {
  for (const response of [
    saved({ meetup_id: 99 }),
    saved({ slot_id: 99 }),
    saved({ version: 8 }),
    saved({ version: undefined }),
    { success: true },
  ]) {
    const h = harness(async () => response);
    h.store.edit();
    await h.store.submit();
    assert.equal(h.current.version, 1);
    assert.equal(h.store.getSnapshot().mode, "edit");
    assert.ok(h.store.getSnapshot().error);
  }
  const h = harness(async () => ({ ...removed(), meetup_id: 99 }));
  h.store.askDelete();
  await h.store.submit(true);
  assert.equal(h.deleted, false);
});
test("permission loss and disposed state block new requests and late callbacks", async () => {
  let calls = 0;
  const member = harness(async () => {
    calls++;
  }, false);
  member.store.edit();
  member.store.askDelete();
  await member.store.submit();
  assert.equal(calls, 0);
  const wait = deferred();
  const h = harness(() => wait.promise);
  h.store.edit();
  const pending = h.store.submit();
  h.store.dispose();
  wait.resolve(saved());
  await pending;
  assert.equal(h.current.version, 1);
  assert.equal(h.busy, 0);
});
test("publication immediately consumes only its source, preserves unrelated state and prevents stale resurrection after deletion", () => {
  const slot = { slot_id: 8 },
    other = { slot_id: 9 };
  const consumed = new Set(),
    deleted = new Set();
  let data = { slots: [slot, other], reviews: [slot, other], meetups: [] };
  data = consumeProposal(data, meetup, consumed);
  assert.deepEqual(data.slots, [other]);
  assert.deepEqual(data.reviews, [other]);
  assert.deepEqual(data.meetups, [meetup]);
  deleted.add(4);
  const result = reconcileEvents(
    { ...data, meetups: [] },
    { slots: [slot, other], reviews: [slot, other], meetups: [meetup] },
    consumed,
    deleted,
  );
  assert.deepEqual(result, { slots: [other], reviews: [other], meetups: [] });
  const newer = { ...meetup, version: 3 };
  assert.equal(
    reconcileEvents(
      { meetups: [newer] },
      { slots: [], reviews: [], meetups: [meetup] },
      consumed,
      new Set(),
    ).meetups[0].version,
    3,
  );
});
test("one overall empty state or a useful scoped empty state, never three messages", () => {
  assert.equal(eventsEmptyState({ slots: [], meetups: [] }), "all");
  assert.equal(eventsEmptyState({ slots: [{}], meetups: [] }), "meetups");
  assert.equal(eventsEmptyState({ slots: [], meetups: [{}] }), "proposals");
  assert.equal(eventsEmptyState({ slots: [{}], meetups: [{}] }), null);
});
function fakeClock() {
  let now = 0,
    next = 0;
  const tasks = new Map();
  return {
    options: {
      now: () => now,
      schedule: (fn, ms) => {
        const id = ++next;
        tasks.set(id, { fn, at: now + ms });
        return id;
      },
      cancel: (id) => tasks.delete(id),
    },
    advance(ms) {
      now += ms;
      for (const [id, t] of [...tasks])
        if (t.at <= now) {
          tasks.delete(id);
          t.fn();
        }
    },
    get size() {
      return tasks.size;
    },
  };
}
test("success notice expires at six seconds and pauses remaining duration for keyboard focus", () => {
  const clock = fakeClock();
  let dismissed = 0;
  const timer = createNoticeTimer(() => dismissed++, clock.options);
  timer.start();
  clock.advance(2000);
  timer.pause();
  clock.advance(10000);
  assert.equal(dismissed, 0);
  timer.resume();
  clock.advance(3999);
  assert.equal(dismissed, 0);
  clock.advance(1);
  assert.equal(dismissed, 1);
});
test("manual dismissal/unmount disposes timers; replacement gets a fresh timer; errors have no timer", () => {
  const clock = fakeClock();
  let old = 0,
    next = 0;
  const a = createNoticeTimer(() => old++, clock.options);
  a.start();
  clock.advance(1000);
  a.dispose();
  const b = createNoticeTimer(() => next++, clock.options);
  b.start();
  clock.advance(5999);
  assert.equal(old, 0);
  assert.equal(next, 0);
  clock.advance(1);
  assert.equal(next, 1);
  b.dispose();
  assert.equal(clock.size, 0);
});

test("delete conflicts require explicit latest-version review and independent cards retain their drafts", async () => {
  let stale = true;
  const calls = [];
  const h = harness(async (_p, o) => {
    calls.push(o.json);
    if (stale) throw Object.assign(new Error("stale"), { status: 409 });
    return removed();
  });
  h.store.askDelete();
  await h.store.submit(true);
  h.update({ ...meetup, version: 2 });
  await h.store.submit(true);
  assert.equal(calls.length, 1);
  h.store.reviewLatest();
  stale = false;
  await h.store.submit(true);
  assert.equal(calls[1].version, 2);
  assert.equal(h.deleted, true);
  const a = harness(async () => {
      throw new Error("Failed");
    }),
    b = harness(async () => saved());
  a.store.edit();
  b.store.edit();
  a.store.change("title", "First draft");
  b.store.change("title", "Second draft");
  await a.store.submit();
  assert.equal(b.store.getSnapshot().draft.title, "Second draft");
  assert.equal(b.store.getSnapshot().error, "");
});

test("publication rejects missing or mismatched consumed-source response fields", async () => {
  const { publishGroupMeetup } = await vite.ssrLoadModule(
    "/pages/student-interest-groups/GroupEvents.jsx",
  );
  const original = globalThis.fetch;
  try {
    for (const extra of [
      { source_slot_id: 99, source_slot_state: "consumed" },
      { source_slot_id: 8, source_slot_state: "proposed" },
      {},
    ]) {
      globalThis.fetch = async () =>
        new Response(JSON.stringify(success({ meetup, ...extra })), {
          status: 201,
          headers: { "Content-Type": "application/json" },
        });
      await assert.rejects(
        publishGroupMeetup(42, 8, "Study", "Library", "token"),
        /incomplete/,
      );
    }
  } finally {
    globalThis.fetch = original;
  }
});

test("saved meetups remain chronological without duplicates; deletion reconciliation preserves unrelated meetups", async () => {
  const { upsertMeetup } = await vite.ssrLoadModule(
    "/pages/student-interest-groups/meetupManagement.js",
  );
  const other = {
    ...meetup,
    meetup_id: 5,
    slot_id: 9,
    starts_at: "2099-02-15T15:00:00Z",
    ends_at: "2099-02-15T16:00:00Z",
  };
  let data = { slots: [], reviews: [], meetups: [meetup, other] };
  const moved = {
    ...meetup,
    version: 2,
    starts_at: "2099-03-15T15:00:00Z",
    ends_at: "2099-03-15T16:00:00Z",
  };
  data = upsertMeetup(data, moved);
  assert.deepEqual(
    data.meetups.map((m) => m.meetup_id),
    [5, 4],
  );
  assert.equal(data.meetups.length, 2);
  const refreshed = reconcileEvents(
    data,
    { slots: [], reviews: [], meetups: [meetup, other] },
    new Set(),
    new Set([4]),
  );
  assert.deepEqual(refreshed.meetups, [other]);
});
