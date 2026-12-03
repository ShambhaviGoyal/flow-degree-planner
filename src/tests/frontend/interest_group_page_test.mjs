import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";

globalThis.window = {
  dispatchEvent: () => true,
  location: {
    href: "http://localhost:5173/",
    hash: "#/interest-group?group_id=42",
  },
};

const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(async () => vite.close());
const { GroupCard } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/StudentInterestGroups.jsx",
);
const {
  default: StudentInterestGroup,
  MembersDirectory,
  RoleConfirmationDialog,
  canChangeMemberRole,
  parseInterestGroupRouteId,
  saveInterestGroupMemberRole,
  validateInterestGroupPostBody,
} = await vite.ssrLoadModule(
  "/pages/student-interest-groups/StudentInterestGroup.jsx",
);

test("group ID comes from the hash route and rejects invalid values", () => {
  assert.equal(parseInterestGroupRouteId("#/interest-group?group_id=42"), 42);
  for (const hash of [
    "#/interest-group",
    "#/interest-group?group_id=",
    "#/interest-group?group_id=0",
    "#/interest-group?group_id=abc",
    "#/interest-group?group_id=2147483648",
  ]) {
    assert.equal(parseInterestGroupRouteId(hash), null);
  }
});

test("group card has a dedicated link and independent membership button", () => {
  const group = {
    group_id: 42,
    visibility: "Public",
    group_name: "Data People",
    interest_name: "Data Science",
    member_count: 2,
    is_member: false,
    matches_interests: true,
  };
  const markup = renderToStaticMarkup(
    React.createElement(GroupCard, {
      group,
      view: "all",
      pending: false,
      error: "",
      onMembership: () => {},
    }),
  );
  assert.match(markup, /href="#\/interest-group\?group_id=42"/);
  assert.match(markup, /<a[^>]*>Data People<\/a>/);
  assert.match(markup, /<button[^>]*>Join Group<\/button>/);
  assert.doesNotMatch(markup, /<a[^>]*>[^<]*<button/);
  const memberMarkup = renderToStaticMarkup(
    React.createElement(GroupCard, {
      group: { ...group, is_member: true },
      view: "mine",
      pending: false,
      error: "",
      onMembership: () => {},
    }),
  );
  assert.match(memberMarkup, /<button[^>]*>Leave Group<\/button>/);
});

test("post validation rejects blank and overlong text before the API call", () => {
  assert.match(validateInterestGroupPostBody("  ").error, /Write a post/);
  assert.match(validateInterestGroupPostBody("\n\t").error, /Write a post/);
  assert.match(validateInterestGroupPostBody("a".repeat(2001)).error, /2000/);
  assert.deepEqual(validateInterestGroupPostBody("  Hello!  "), {
    body: "Hello!",
    error: "",
  });
  assert.equal(validateInterestGroupPostBody("é".repeat(2000)).error, "");
});

test("invalid detail links show a useful error before fetching", () => {
  window.location.hash = "#/interest-group?group_id=bad";
  const markup = renderToStaticMarkup(
    React.createElement(StudentInterestGroup),
  );
  assert.match(markup, /Invalid group link/);
  assert.match(markup, /Back to Interest Groups/);
});

test("valid detail links start in a loading state", () => {
  window.location.hash = "#/interest-group?group_id=42";
  const markup = renderToStaticMarkup(
    React.createElement(StudentInterestGroup),
  );
  assert.match(markup, /Loading group/);
  assert.match(markup, /Back to Interest Groups/);
});

test("members directory renders names, count, initials, and supported role badges without email", () => {
  const markup = renderToStaticMarkup(
    React.createElement(MembersDirectory, {
      members: [
        {
          student_id: 1,
          full_name: "Alice Doe",
          role: "admin",
          email: "alice@buffalo.edu",
        },
        { student_id: 2, full_name: "Bob Smith", role: "member" },
      ],
      loading: false,
      error: "",
      onRetry: () => {},
    }),
  );
  assert.match(markup, /2 members/);
  assert.match(markup, /Alice Doe/);
  assert.match(markup, /Bob Smith/);
  assert.match(markup, />AD<\/span>/);
  assert.match(markup, />Admin<\/span>/);
  assert.match(markup, />Member<\/span>/);
  assert.doesNotMatch(markup, /alice@buffalo\.edu/);
  assert.doesNotMatch(markup, /Make Admin|Remove Admin/);
});

test("members directory has loading, empty, and retry states", () => {
  const render = (props) =>
    renderToStaticMarkup(
      React.createElement(MembersDirectory, {
        members: null,
        loading: false,
        error: "",
        onRetry: () => {},
        ...props,
      }),
    );
  assert.match(render({ loading: true }), /Loading members/);
  assert.match(render({ members: [] }), /0 members/);
  assert.match(render({ members: [] }), /No members to show yet/);
  const error = render({ error: "Directory unavailable." });
  assert.match(error, /Directory unavailable/);
  assert.match(error, /Try again/);
});

test("admin controls follow current roles and never offer self-demotion", () => {
  const members = [
    { student_id: 1, full_name: "Alice Doe", role: "admin" },
    { student_id: 2, full_name: "Bob Smith", role: "member" },
  ];
  const render = (isAdmin, list = members, currentStudentId = 1) =>
    renderToStaticMarkup(
      React.createElement(MembersDirectory, {
        members: list,
        loading: false,
        error: "",
        onRetry: () => {},
        onRoleChange: () => {},
        isAdmin,
        currentStudentId,
      }),
    );
  assert.match(render(true), /Make Admin for Bob Smith/);
  assert.doesNotMatch(render(true), /Remove Admin from Alice Doe/);
  assert.doesNotMatch(render(false), /Make Admin|Remove Admin/);
  assert.equal(canChangeMemberRole(members[0], true, 1, 1), false);
  assert.equal(canChangeMemberRole(members[1], false, 1, 1), false);
  const promoted = [members[0], { ...members[1], role: "admin" }];
  assert.match(render(true, promoted), /Remove Admin from Bob Smith/);
  assert.doesNotMatch(render(true, promoted), /Remove Admin from Alice Doe/);
  assert.match(render(true, promoted, 2), /Remove Admin from Alice Doe/);
  assert.doesNotMatch(render(true, promoted, 2), /Remove Admin from Bob Smith/);
  assert.doesNotMatch(render(true, promoted, null), /Make Admin|Remove Admin/);
  assert.doesNotMatch(render(true, promoted, 0), /Make Admin|Remove Admin/);
  assert.match(render(true, promoted), /Admin<\/span>/);
  assert.match(render(true, members), /Member<\/span>/);
});

test("role dialog explains promotion or demotion and has cancel and confirm controls", () => {
  const render = (role, pending = false) =>
    renderToStaticMarkup(
      React.createElement(RoleConfirmationDialog, {
        member: { student_id: 2, full_name: "Bob Smith", role },
        pending,
        onCancel: () => {},
        onConfirm: () => {},
      }),
    );
  assert.match(render("member"), /role="dialog"/);
  assert.match(
    render("member"),
    /Bob Smith will be able to manage member roles/,
  );
  assert.match(render("member"), /Cancel/);
  assert.match(render("member"), /Make Admin/);
  assert.match(render("admin"), /Remove Admin/);
  assert.match(render("admin", true), /Updating\.\.\./);
  assert.match(render("admin", true), /disabled=""/);
});

test("role API sends authenticated CSRF request and accepts persisted role responses", async () => {
  const originalFetch = globalThis.fetch;
  const calls = [];
  globalThis.fetch = async (url, options) => {
    calls.push({ url: String(url), options });
    const { student_id, role } = JSON.parse(options.body);
    return new Response(
      JSON.stringify({
        success: true,
        member: { student_id, full_name: "Bob Smith", role },
      }),
      { status: 200, headers: { "Content-Type": "application/json" } },
    );
  };
  try {
    assert.equal(
      (await saveInterestGroupMemberRole(42, 2, "admin", "csrf-token")).role,
      "admin",
    );
    assert.equal(
      (await saveInterestGroupMemberRole(42, 2, "member", "csrf-token")).role,
      "member",
    );
    assert.equal(calls.length, 2);
    for (const call of calls) {
      assert.match(
        call.url,
        /backend\/controllers\/interest-groups\/member-roles\.php$/,
      );
      assert.equal(call.options.method, "POST");
      assert.equal(call.options.credentials, "same-origin");
      assert.equal(call.options.headers["X-CSRF-Token"], "csrf-token");
      assert.equal(call.options.headers["Content-Type"], "application/json");
      assert.equal(JSON.parse(call.options.body).group_id, 42);
    }
  } finally {
    globalThis.fetch = originalFetch;
  }
});

test("role API preserves backend errors for permission, stale data, and conflicts", async () => {
  const originalFetch = globalThis.fetch;
  try {
    for (const status of [401, 403, 404, 409]) {
      globalThis.fetch = async () =>
        new Response(
          JSON.stringify({ success: false, message: `HTTP ${status}` }),
          {
            status,
            headers: { "Content-Type": "application/json" },
          },
        );
      await assert.rejects(
        saveInterestGroupMemberRole(42, 2, "admin", "csrf-token"),
        (error) =>
          error.status === status && error.message === `HTTP ${status}`,
      );
    }
    globalThis.fetch = async () =>
      new Response(
        JSON.stringify({
          success: true,
          member: { student_id: 2, full_name: "Bob Smith", role: "member" },
        }),
        { status: 200, headers: { "Content-Type": "application/json" } },
      );
    await assert.rejects(
      saveInterestGroupMemberRole(42, 2, "admin", "csrf-token"),
      /updated member response is incomplete/,
    );
  } finally {
    globalThis.fetch = originalFetch;
  }
});
