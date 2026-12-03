import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
import {
  formatMeetupTime,
  easternLocalToUtc,
  utcToEasternInput,
  validateProposedSlot,
} from "../../frontend/pages/student-interest-groups/meetupTime.js";
globalThis.window = { location: { href: "http://127.0.0.1:5175/" } };
const { sortPostsNewest, reconcilePostRefresh } =
  await import("../../frontend/pages/student-interest-groups/postInteractions.js");
const { createAttendanceStore, validAttendance } =
  await import("../../frontend/pages/student-interest-groups/attendanceStore.js");
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(() => vite.close());
const {
  default: Fields,
  quarterHourTimes,
  wallClockLabel,
} = await vite.ssrLoadModule(
  "/pages/student-interest-groups/EventDateTimeFields.jsx",
);
const { supportsRequestDenial } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/MembershipRequests.jsx",
);
const { default: Comment } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/CommentItem.jsx",
);
const { validateMeetupDraft } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/meetupManagement.js",
);
const reply = (count, attending = false) => ({
  success: true,
  rsvp: {
    group_id: 1,
    meetup_id: 2,
    count,
    attending,
    attendees: count ? [{ student_id: 101, full_name: "Alice" }] : [],
  },
});
const deferred = () => {
  let resolve, reject;
  const promise = new Promise((a, b) => {
    resolve = a;
    reject = b;
  });
  return { promise, resolve, reject };
};
test("compact Eastern schedule handles periods, dates, offsets and exact old minutes/seconds independently of browser zone", () => {
  assert.equal(
    formatMeetupTime("2026-11-19T01:47:00Z", "2026-11-19T03:47:00Z"),
    "Wed, Nov 18, 2026 8:47 - 10:47 PM EST",
  );
  assert.equal(
    formatMeetupTime("2026-11-18T16:30:00Z", "2026-11-18T18:00:00Z"),
    "Wed, Nov 18, 2026 11:30 AM - 1:00 PM EST",
  );
  assert.equal(
    formatMeetupTime("2026-11-19T04:30:00Z", "2026-11-19T06:30:00Z"),
    "Wed, Nov 18, 2026 11:30 PM EST - Thu, Nov 19, 2026 1:30 AM EST",
  );
  assert.match(
    formatMeetupTime("2026-07-18T12:07:19Z", "2026-07-18T13:17:21Z"),
    /8:07:19 - 9:17:21 AM EDT$/,
  );
  const old = process.env.TZ;
  process.env.TZ = "Asia/Tokyo";
  assert.equal(easternLocalToUtc("2026-11-18T20:47"), "2026-11-19T01:47:00Z");
  process.env.TZ = old;
  assert.equal(easternLocalToUtc("2027-03-14T02:15"), null);
  assert.equal(easternLocalToUtc("2027-11-07T01:15"), null);
});
test("time selects expose all quarter hours and preserve saved non-quarter-hour seconds and original ambiguous instant", () => {
  assert.equal(quarterHourTimes.length, 96);
  assert.ok(quarterHourTimes.includes("08:45"));
  const html = renderToStaticMarkup(
    React.createElement(Fields, {
      id: "start",
      label: "Start",
      value: "2099-01-15T10:07:19",
      onChange: () => {},
    }),
  );
  assert.match(html, /type="date"/);
  assert.match(html, />Start time \(ET\)</);
  assert.match(html, /value="10:07:19" selected=""/);
  assert.match(html, /10:07:19 AM \(saved time\)/);
  assert.doesNotMatch(html, /datetime-local/);
  const base = {
    title: "Event",
    location: "Room",
    starts_at: "2027-11-07T05:15:00Z",
    ends_at: "2027-11-07T07:15:00Z",
  };
  assert.equal(
    validateMeetupDraft(
      {
        title: "Event",
        location: "Room",
        start: utcToEasternInput(base.starts_at),
        end: utcToEasternInput(base.ends_at),
      },
      base,
    ).starts_at,
    base.starts_at,
  );
});
test("every quarter-hour value retains its minutes with or without saved zero seconds", () => {
  assert.equal(new Set(quarterHourTimes).size, 96);
  for (const time of quarterHourTimes) {
    for (const suffix of ["", ":00"]) {
      const html = renderToStaticMarkup(
        React.createElement(Fields, {
          id: "time",
          label: "Start",
          value: `2099-01-15T${time}${suffix}`,
          onChange() {},
        }),
      );
      assert.ok(html.includes(`value="${time}" selected=""`), time + suffix);
      assert.doesNotMatch(html, /undefined|saved time/);
    }
  }
  for (const [time, label] of [
    ["00:00", "12:00 AM"],
    ["12:00", "12:00 PM"],
    ["13:00", "1:00 PM"],
    ["13:15", "1:15 PM"],
    ["13:30", "1:30 PM"],
    ["13:45", "1:45 PM"],
  ])
    assert.equal(wallClockLabel(time), label);
});
test("exact-hour Eastern conversion preserves midnight/noon/PM", () => {
  for (const [time, winter, summer] of [
    ["00:00", "05:00", "04:00"],
    ["12:00", "17:00", "16:00"],
    ["13:00", "18:00", "17:00"],
  ]) {
    assert.equal(
      easternLocalToUtc(`2099-01-15T${time}`),
      `2099-01-15T${winter}:00Z`,
    );
    assert.equal(
      easternLocalToUtc(`2099-07-15T${time}`),
      `2099-07-15T${summer}:00Z`,
    );
  }
});
test("exact-hour proposal validation still rejects past starts and invalid DST times", () => {
  assert.match(
    validateProposedSlot("2015-01-15T12:00", "2015-01-15T13:00").error,
    /future/,
  );
  assert.equal(
    validateProposedSlot("2099-01-15T12:00", "2099-01-15T13:00").startsAt,
    "2099-01-15T17:00:00Z",
  );
  assert.match(
    validateProposedSlot("2027-03-14T02:00", "2027-03-14T03:00").error,
    /daylight saving/,
  );
  assert.match(
    validateProposedSlot("2027-11-07T01:00", "2027-11-07T02:00").error,
    /daylight saving/,
  );
});
test("newest ordering survives stale refresh and equal timestamps without moving edits", () => {
  const a = { post_id: 1, created_at: "2026-01-01 10:00:00" },
    b = { post_id: 2, created_at: a.created_at },
    c = { post_id: 3, created_at: "2026-01-02 10:00:00" };
  assert.deepEqual(
    sortPostsNewest([a, b, c]).map((p) => p.post_id),
    [3, 2, 1],
  );
  assert.deepEqual(
    reconcilePostRefresh([c, a, b], [a, b], new Set([3]), new Set()).map(
      (p) => p.post_id,
    ),
    [3, 2, 1],
  );
});
test("comment and reply controls are accessible icon buttons, preserve permissions and deleted placeholders", () => {
  const c = {
    comment_id: 1,
    body: "Hello",
    author_name: "Alice",
    created_at: "2026-01-01 10:00:00",
    can_manage: true,
    can_like: true,
    liked_by_me: true,
    like_count: 1,
    parent_comment_id: null,
  };
  const html = renderToStaticMarkup(
    React.createElement(Comment, {
      comment: c,
      replies: [{ ...c, comment_id: 2, parent_comment_id: 1 }],
      store: {},
      busy: false,
      formatDate: (x) => x,
    }),
  );
  for (const label of [
    "Reply",
    "Edit comment",
    "Delete comment",
    "Unlike comment (1)",
  ])
    assert.ok(html.includes(`aria-label="${label}"`));
  assert.equal((html.match(/aria-label="Reply"/g) || []).length, 1);
  assert.equal((html.match(/aria-label="Edit comment"/g) || []).length, 2);
  assert.doesNotMatch(html, />Reply<|>Edit comment<|>Delete comment</);
  assert.match(html, /aria-pressed="true"/);
  const deleted = renderToStaticMarkup(
    React.createElement(Comment, {
      comment: { ...c, is_deleted: true },
      store: {},
      formatDate: (x) => x,
    }),
  );
  assert.match(deleted, /Comment deleted/);
  assert.doesNotMatch(deleted, /<button/);
});
test("shared RSVP store sends CSRF/session-scoped fields, locks duplicates, accepts server counts and cancels", async () => {
  const wait = deferred(),
    calls = [];
  let block = false;
  const store = createAttendanceStore(
    1,
    () => "csrf",
    async (path, options) => {
      calls.push({ path, options });
      return block ? wait.promise : reply(0);
    },
  );
  await store.refresh(2);
  block = true;
  const save = store.respond(2, true);
  await store.respond(2, true);
  assert.equal(calls.length, 2);
  assert.equal(store.snapshot(2).data.count, 0);
  assert.equal(store.snapshot(2).pending, true);
  assert.deepEqual(calls[1].options.json, { group_id: 1, meetup_id: 2 });
  assert.equal(calls[1].options.headers["X-CSRF-Token"], "csrf");
  wait.resolve(reply(1, true));
  await save;
  assert.equal(store.snapshot(2).data.count, 1);
  assert.equal(store.snapshot(2).data.attending, true);
  block = false;
  await store.respond(2, false);
  assert.equal(calls.at(-1).options.method, "DELETE");
  assert.equal(store.snapshot(2).data.count, 0);
  store.dispose();
});
test("late reads cannot overwrite mutation; failed mutation retains saved state; disposal ignores obsolete replies", async () => {
  const stale = deferred();
  let n = 0;
  const store = createAttendanceStore(
    1,
    () => "csrf",
    async () => (++n === 1 ? stale.promise : reply(1, true)),
  );
  const read = store.refresh(2);
  await store.respond(2, true);
  stale.resolve(reply(0));
  await read;
  assert.equal(store.snapshot(2).data.count, 1);
  store.dispose();
  const pending = deferred();
  let fail = false;
  const other = createAttendanceStore(
    1,
    () => "csrf",
    async () => {
      if (fail) return pending.promise;
      return reply(0);
    },
  );
  await other.refresh(2);
  fail = true;
  const op = other.respond(2, true);
  pending.reject(new Error("Network unavailable"));
  await op;
  assert.equal(other.snapshot(2).data.count, 0);
  assert.match(other.snapshot(2).error, /Network/);
  other.dispose();
  const obsolete = deferred(),
    last = createAttendanceStore(
      1,
      () => "csrf",
      () => obsolete.promise,
    );
  const inFlight = last.refresh(2);
  last.dispose();
  obsolete.resolve(reply(1, true));
  await inFlight;
  assert.equal(last.snapshot(2).data, null);
  assert.equal(validAttendance({ ...reply(1).rsvp, count: 2 }, 1, 2), false);
});

test("Deny is supported only when the server explicitly declares it", () => {
  assert.equal(supportsRequestDenial({ requests: [] }), false);
  assert.equal(supportsRequestDenial({ actions: "deny" }), false);
  assert.equal(supportsRequestDenial({ actions: ["approve"] }), false);
  assert.equal(supportsRequestDenial({ actions: ["approve", "deny"] }), true);
});
