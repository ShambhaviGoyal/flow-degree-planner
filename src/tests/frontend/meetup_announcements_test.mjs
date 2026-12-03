import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
import {
  parseGroupPostTarget,
  validMeetupAnnouncement,
  groupPostTargetStatus,
} from "../../frontend/pages/student-interest-groups/meetupAnnouncements.js";

globalThis.window = {
  location: { href: "http://localhost:5173/" },
  dispatchEvent: () => true,
};
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(() => vite.close());
const { default: Post, submitPostAction } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/InterestGroupPost.jsx",
);
const { publishGroupMeetup } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/GroupEvents.jsx",
);
const announcement = {
  title: "Robot workshop",
  location: "Capen 101",
  starts_at: "2026-11-19T01:47:00Z",
  ends_at: "2026-11-19T03:47:00Z",
  post_id: 12,
  group_id: 42,
  meetup_id: 3,
  source_slot_id: 9,
  state: "published",
  link: "#/interest-group?group_id=42&post_id=12",
};
const post = {
  post_id: 12,
  group_id: 42,
  author_student_id: 101,
  author_name: "Alice",
  created_at: "2026-11-17 12:00:00",
  body: "Official meetup: Workshop\nWhen: Jan 15, 2099 10 AM EST\nLocation: Room",
  can_manage: false,
  can_like: true,
  can_comment: true,
  like_count: 0,
  comment_count: 1,
  liked_by_me: false,
  meetup_announcement: announcement,
  attachments: [],
};
test("target parsing distinguishes no target, valid BIGINT-safe targets and malformed/duplicate IDs", () => {
  assert.deepEqual(parseGroupPostTarget("#/interest-group?group_id=42"), {
    postId: null,
    invalid: false,
  });
  for (const id of ["12", "2147483648", "9007199254740991"])
    assert.deepEqual(
      parseGroupPostTarget("#/interest-group?group_id=42&post_id=" + id),
      { postId: Number(id), invalid: false },
    );
  for (const query of [
    "post_id=",
    "post_id=0",
    "post_id=-1",
    "post_id=1.2",
    "post_id=01",
    "post_id=1e2",
    "post_id=9007199254740992",
    "post_id=abc",
    "post_id=12&post_id=13",
  ])
    assert.equal(
      parseGroupPostTarget("#/interest-group?group_id=42&" + query).invalid,
      true,
    );
});
test("association validation preserves ordinary/legacy posts but rejects wrong resource/state/destination", () => {
  assert.ok(validMeetupAnnouncement(null, post));
  assert.ok(validMeetupAnnouncement(undefined, post));
  assert.ok(validMeetupAnnouncement(announcement, post));
  assert.ok(
    validMeetupAnnouncement(
      { ...announcement, state: "cancelled", meetup_id: null },
      post,
    ),
  );
  for (const patch of [
    { post_id: 13 },
    { group_id: 99 },
    { post_id: "12" },
    { source_slot_id: 0 },
    { meetup_id: null },
    { state: "cancelled" },
    { state: "other" },
    { link: "https://evil.example/" },
    { link: "#/interest-group?group_id=42&post_id=99" },
  ])
    assert.equal(
      validMeetupAnnouncement({ ...announcement, ...patch }, post),
      false,
    );
});
test("target waits for loading, never selects another post, and denies stale member-only content", () => {
  const target = { postId: 12, invalid: false },
    ctx = {
      loading: false,
      error: "",
      group: { is_member: true },
      posts: [post],
    };
  assert.equal(groupPostTargetStatus(target, ctx), "ready");
  assert.equal(
    groupPostTargetStatus(target, { ...ctx, loading: true, posts: [] }),
    "loading",
  );
  assert.equal(
    groupPostTargetStatus(target, { ...ctx, error: "Failed", posts: [] }),
    "error",
  );
  assert.equal(
    groupPostTargetStatus(target, {
      ...ctx,
      posts: [{ ...post, post_id: 99 }],
    }),
    "unavailable",
  );
  assert.equal(
    groupPostTargetStatus(target, { ...ctx, group: { is_member: false } }),
    "unavailable",
  );
  assert.equal(
    groupPostTargetStatus({ postId: null, invalid: true }, ctx),
    "invalid",
  );
  assert.equal(
    groupPostTargetStatus({ postId: null, invalid: false }, ctx),
    "none",
  );
  const many = Array.from({ length: 150 }, (_, i) => ({
    ...post,
    post_id: i + 1,
  }));
  assert.equal(
    groupPostTargetStatus(
      { postId: 150, invalid: false },
      { ...ctx, posts: many },
    ),
    "ready",
  );
});
test("official and cancelled announcements expose labels, target focus and interactions without independent controls", () => {
  for (const cancelled of [false, true]) {
    const markup = renderToStaticMarkup(
      React.createElement(Post, {
        post: {
          ...post,
          can_manage: true,
          meetup_announcement: {
            ...announcement,
            ...(cancelled ? { state: "cancelled", meetup_id: null } : {}),
          },
        },
        targeted: true,
        formatDate: (x) => x,
        validate: (x) => ({ body: x }),
      }),
    );
    assert.match(markup, /Robot workshop/);
    assert.match(markup, /Wed, Nov 18, 2026 8:47 - 10:47 PM EST/);
    assert.doesNotMatch(markup, /Official meetup:|America\/New_York/);
    assert.match(markup, cancelled ? /Cancelled/ : />Event</);
    assert.match(markup, /id="group-post-12"/);
    assert.match(markup, /tabindex="-1"/);
    assert.match(markup, /interest-group-post-target/);
    assert.match(markup, /Show comments/);
    assert.doesNotMatch(markup, /Edit post by|Delete post by/);
  }
  const ordinary = renderToStaticMarkup(
    React.createElement(Post, {
      post: { ...post, can_manage: true, meetup_announcement: null },
      formatDate: (x) => x,
      validate: (x) => ({ body: x }),
    }),
  );
  assert.match(ordinary, /Edit post by Alice/);
  assert.match(ordinary, /Delete post by Alice/);
  assert.doesNotMatch(ordinary, /Official meetup announcement/);
});
test("managed-post guard prevents imperative independent mutation", async () => {
  let calls = 0;
  await submitPostAction({
    post: { ...post, can_manage: true },
    lock: { current: false },
    dispatch: () => calls++,
    validate: () => {
      calls++;
      return { body: "Changed" };
    },
  });
  assert.equal(calls, 0);
});
test("publication accepts first creation and replay, keeps endpoint/CSRF unchanged, and surfaces failures", async () => {
  const original = globalThis.fetch;
  let calls = [];
  const meetup = {
    meetup_id: 3,
    group_id: 42,
    slot_id: 9,
    version: 1,
    source_times_match: true,
    title: "Workshop",
    location: "Room",
    starts_at: "2099-01-15T15:00:00Z",
    ends_at: "2099-01-15T16:00:00Z",
    announcement,
  };
  const result = {
    success: true,
    meetup,
    source_slot_id: 9,
    source_slot_state: "consumed",
    display_timezone: "America/New_York",
  };
  try {
    for (const [status, replayed] of [
      [201, false],
      [200, true],
    ]) {
      globalThis.fetch = async (url, options) => {
        calls.push([String(url), options]);
        return new Response(JSON.stringify({ ...result, replayed }), {
          status,
          headers: { "Content-Type": "application/json" },
        });
      };
      assert.equal(
        (await publishGroupMeetup(42, 9, "Workshop", "Room", "token"))
          .announcement.post_id,
        12,
      );
    }
    assert.equal(calls.length, 2);
    for (const [url, o] of calls) {
      assert.match(url, /interest-groups\/meetups.php$/);
      assert.equal(o.method, "POST");
      assert.equal(o.headers["X-CSRF-Token"], "token");
      assert.deepEqual(JSON.parse(o.body), {
        group_id: 42,
        slot_id: 9,
        title: "Workshop",
        location: "Room",
      });
    }
    for (const patch of [
      { meetup: { ...meetup, announcement: null } },
      { replayed: "true" },
      { meetup: { ...meetup, announcement: { ...announcement, post_id: -1 } } },
    ]) {
      globalThis.fetch = async () =>
        new Response(JSON.stringify({ ...result, replayed: false, ...patch }), {
          headers: { "Content-Type": "application/json" },
        });
      await assert.rejects(
        publishGroupMeetup(42, 9, "Workshop", "Room", "token"),
        /incomplete/,
      );
    }
    globalThis.fetch = async () =>
      new Response(
        JSON.stringify({
          success: false,
          message: "Apply migration 055 before publishing meetups.",
        }),
        { status: 503, headers: { "Content-Type": "application/json" } },
      );
    await assert.rejects(
      publishGroupMeetup(42, 9, "Workshop", "Room", "token"),
      /migration 055/,
    );
  } finally {
    globalThis.fetch = original;
  }
});
