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
const { canJoinGroup, canViewGroupContent, validGroupVisibility } =
  await vite.ssrLoadModule("/pages/student-interest-groups/groupVisibility.js");
const { GroupCard } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/StudentInterestGroups.jsx",
);
const { PrivateGroupAccess } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/StudentInterestGroup.jsx",
);
const { createPostInteractions } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/postInteractions.js",
);
test("visibility capabilities fail closed and private membership is required", () => {
  for (const visibility of ["Public", "Private"])
    for (const is_member of [true, false]) {
      const group = { visibility, is_member };
      assert.equal(canJoinGroup(group), visibility === "Public" && !is_member);
      assert.equal(
        canViewGroupContent(group),
        visibility === "Public" || is_member,
      );
    }
  for (const visibility of [undefined, "public", "", null]) {
    assert.equal(validGroupVisibility(visibility), false);
    assert.equal(canJoinGroup({ visibility, is_member: false }), false);
    assert.equal(canViewGroupContent({ visibility, is_member: false }), false);
  }
  assert.equal(
    canViewGroupContent({
      visibility: "Private",
      is_member: true,
      can_view_content: false,
    }),
    false,
  );
});
test("private cards remain linked but offer neither immediate join nor a false membership request", () => {
  const html = renderToStaticMarkup(
    React.createElement(GroupCard, {
      group: {
        group_id: 42,
        group_name: "Private Lab",
        interest_name: "Testing",
        member_count: 1,
        is_member: false,
        visibility: "Private",
      },
      view: "all",
    }),
  );
  assert.match(html, /href="#\/interest-group\?group_id=42"/);
  assert.match(html, /Private/);
  assert.match(html, /admin approval/);

  assert.doesNotMatch(html, /<button|Request sent|Pending/);
  const limited = renderToStaticMarkup(React.createElement(PrivateGroupAccess));
  assert.match(limited, /admin approval/);
  assert.doesNotMatch(limited, /<form|post-body|post-comments|Join Group/);
});
test("dismissal is scoped to the latest success and never clears validation or recovery notices", async () => {
  let id = 0;
  const post = {
    group_id: 42,
    post_id: 7,
    comment_count: 0,
    like_count: 0,
    liked_by_me: false,
    can_comment: true,
    can_like: true,
  };
  const store = createPostInteractions(
    post,
    () => "token",
    async (_path, options) => ({
      success: true,
      ...post,
      comment_count: ++id,
      replayed: false,
      comment: {
        comment_id: id,
        post_id: 7,
        author_student_id: 101,
        author_name: "Alice",
        created_at: "2026-11-11 12:00:00",
        body: options.json.body,
      },
    }),
    () => `key-${id}`,
  );
  store.setDraft("First");
  await store.submitComment();
  const first = store.getSnapshot().savedNoticeVersion;
  store.setDraft("Second");
  await store.submitComment();
  const second = store.getSnapshot().savedNoticeVersion;
  assert.ok(second > first);
  store.dismissSavedNotice(first);
  assert.equal(store.getSnapshot().notice, "Your comment is saved.");
  store.setDraft(" ");
  await store.submitComment();
  const error = store.getSnapshot().commentError;
  store.dismissSavedNotice(second);
  assert.equal(store.getSnapshot().commentError, error);
  store.startSeparateComment();
  const notice = store.getSnapshot().notice;
  store.dismissSavedNotice(second);
  assert.equal(store.getSnapshot().notice, notice);
});

test("private applicant actions distinguish confirmed pending from nonmember", async () => {
  const { admissionAction, confirmedAdmission } = await vite.ssrLoadModule(
    "/pages/student-interest-groups/groupVisibility.js",
  );
  const group = {
    group_id: 42,
    visibility: "Private",
    is_member: false,
    admission_state: "nonmember",
  };
  assert.equal(admissionAction(group), "request");
  assert.equal(admissionAction({ ...group, admission_state: "pending" }), null);
  const pending = { ...group, admission_state: "pending" };
  assert.equal(
    confirmedAdmission(
      { success: true, group_id: 42, group: pending },
      42,
      "request",
    ),
    pending,
  );
  assert.throws(() =>
    confirmedAdmission({ success: true, group_id: 42, group }, 42, "request"),
  );
  const html = renderToStaticMarkup(
    React.createElement(GroupCard, { group: pending, view: "all" }),
  );
  assert.match(html, /Pending admin approval/);
  assert.doesNotMatch(html, /<button/);
});

test("private discovery suppresses member aggregates even if stale payload supplies a count", () => {
  const group = {
    group_id: 42,
    group_name: "Private Lab",
    interest_name: "Testing",
    visibility: "Private",
    is_member: false,
    admission_state: "nonmember",
    member_count: 12345,
  };
  const html = renderToStaticMarkup(
    React.createElement(GroupCard, { group, view: "all" }),
  );
  assert.match(html, /Private Lab/);
  assert.match(html, /Private/);
  assert.match(html, /Request to Join/);
  assert.doesNotMatch(html, /12345/);
  const publicHtml = renderToStaticMarkup(
    React.createElement(GroupCard, {
      group: { ...group, visibility: "Public" },
      view: "all",
    }),
  );
  assert.match(publicHtml, /12345/);
});

const { default: MembershipRequests, canReviewMembershipRequests } =
  await vite.ssrLoadModule(
    "/pages/student-interest-groups/MembershipRequests.jsx",
  );
const { MembersDirectory } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/StudentInterestGroup.jsx",
);
test("request review requires Private visibility and strict current membership/admin flags", () => {
  for (const visibility of ["Public", "Private"])
    for (const is_admin of [true, false])
      for (const is_member of [true, false]) {
        const group = {
          group_id: 42,
          current_student_id: 101,
          visibility,
          is_admin,
          is_member,
        };
        assert.equal(
          canReviewMembershipRequests(group),
          visibility === "Private" && is_admin && is_member,
        );
        const html = renderToStaticMarkup(
          React.createElement(MembershipRequests, { group }),
        );
        assert.equal(
          html.includes("Membership requests"),
          visibility === "Private" && is_admin && is_member,
        );
        assert.doesNotMatch(html, /Refresh requests/);
      }
});
test("request card is nested after the member directory in the Members tab panel", () => {
  const html = renderToStaticMarkup(
    React.createElement(MembersDirectory, {
      members: [
        { student_id: 101, full_name: "Directory member", role: "admin" },
      ],
      loading: false,
      children: React.createElement(MembershipRequests, {
        group: {
          group_id: 42,
          current_student_id: 101,
          visibility: "Private",
          is_admin: true,
          is_member: true,
        },
      }),
    }),
  );
  assert.match(html, /role="tabpanel"/);
  assert.ok(
    html.indexOf("Directory member") < html.indexOf("Membership requests"),
  );
  assert.match(html, /interest-group-requests/);
});
