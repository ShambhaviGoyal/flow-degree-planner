import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
import {
  allRead,
  badgeText,
  bellLabel,
  dismissNotification,
  loadNotifications,
  loadUnreadCount,
  markAllRead,
  markRead,
  notificationsEndpoint,
  safeLink,
  timeAgo,
  unreadIn,
  withRead,
  withoutNotification,
} from "../../frontend/lib/notifications.js";
import { routeAccess } from "../../frontend/lib/routeAccess.js";

globalThis.window = {
  location: { href: "http://localhost:5173/", hash: "#/home" },
};
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(async () => vite.close());
const { NotificationItem } = await vite.ssrLoadModule(
  "/pages/notifications/Notifications.jsx",
);

const item = (extra = {}) => ({
  id: 1,
  type: "meeting-accepted",
  title: "Meeting confirmed",
  body: "Your meeting with jordan is confirmed.",
  link: "#/student-appointments?view=meetings",
  createdAt: "2026-11-10T15:00:00Z",
  read: false,
  ...extra,
});
const render = (props) =>
  renderToStaticMarkup(
    React.createElement(NotificationItem, {
      item: item(),
      now: new Date("2026-11-10T15:05:00Z"),
      onOpen() {},
      onRead() {},
      onDismiss() {},
      ...props,
    }),
  );

test("the badge caps at 99+ and the bell label says how many are unread", () => {
  assert.equal(badgeText(3), "3");
  assert.equal(badgeText(99), "99");
  assert.equal(badgeText(100), "99+");
  assert.equal(bellLabel(0), "Notifications");
  assert.equal(bellLabel(1), "Notifications, 1 unread");
  assert.equal(bellLabel(12), "Notifications, 12 unread");
});

test("only links inside the app are used", () => {
  for (const good of [
    "#/student-appointments?view=meetings",
    "#/advisor-profile",
    "#/interest-group?group_id=42",
  ])
    assert.equal(safeLink(good), good);
  for (const bad of [
    "javascript:alert(1)",
    "https://evil.example/",
    "//evil.example",
    '#/ok" onclick="x',
    "#/a b",
    "#/" + "a".repeat(300),
    "#",
    "",
    null,
    undefined,
    42,
    ["#/x"],
  ])
    assert.equal(safeLink(bad), null, String(bad));
});

test("times are shown in plain words, and a bad date shows nothing", () => {
  const now = new Date("2026-11-10T15:00:00Z");
  const ago = (ms) => timeAgo(new Date(now - ms).toISOString(), now);
  assert.equal(ago(10 * 1000), "Just now");
  assert.equal(ago(5 * 60 * 1000), "5 min ago");
  assert.equal(ago(60 * 60 * 1000), "1 hour ago");
  assert.equal(ago(3 * 3600 * 1000), "3 hours ago");
  assert.equal(ago(86400 * 1000), "1 day ago");
  assert.equal(ago(3 * 86400 * 1000), "3 days ago");
  assert.equal(ago(30 * 86400 * 1000), "Oct 11");
  assert.equal(timeAgo("not a date", now), "");
  assert.equal(
    timeAgo("2026-11-11T15:00:00Z", now),
    "Just now",
    "a time slightly ahead is not negative",
  );
});

test("list changes keep other notifications as they were", () => {
  const list = [item({ id: 1 }), item({ id: 2, read: true }), item({ id: 3 })];
  assert.equal(unreadIn(list), 2);
  assert.deepEqual(
    withRead(list, 1).map((n) => n.read),
    [true, true, false],
  );
  assert.deepEqual(
    withoutNotification(list, 2).map((n) => n.id),
    [1, 3],
  );
  assert.deepEqual(
    allRead(list).map((n) => n.read),
    [true, true, true],
  );
  assert.equal(list[0].read, false, "the original list is not changed");
});

test("requests use the right endpoint, action, id and CSRF header", async () => {
  const calls = [];
  const api = async (path, options = {}) => {
    calls.push({ path, ...options });
    return { success: true };
  };
  await loadUnreadCount(api);
  await loadNotifications(api);
  await markRead(api, "tok", 7);
  await dismissNotification(api, "tok", 8);
  await markAllRead(api, "tok");
  assert.equal(calls[0].path, `${notificationsEndpoint}?count=1`);
  assert.equal(calls[1].path, notificationsEndpoint);
  assert.deepEqual(calls[2].fields, { action: "mark-read", notificationId: 7 });
  assert.deepEqual(calls[3].fields, { action: "dismiss", notificationId: 8 });
  assert.deepEqual(calls[4].fields, { action: "mark-all-read" });
  for (const call of calls.slice(2)) {
    assert.equal(call.method, "POST");
    assert.equal(call.headers["X-CSRF-Token"], "tok");
  }
});

test("without a CSRF token nothing is sent", async () => {
  let sent = false;
  const api = async () => (sent = true);
  for (const token of ["", null, undefined])
    for (const send of [markRead, dismissNotification])
      await assert.rejects(send(api, token, 1), {
        message: "Reload the page and try again.",
      });
  await assert.rejects(markAllRead(api, ""), {
    message: "Reload the page and try again.",
  });
  assert.equal(sent, false);
});

test("an unread notification shows its dot, text, time and all three buttons", () => {
  const html = render({});
  assert.match(html, /class="notification-item unread"/);
  assert.match(html, /Meeting confirmed/);
  assert.match(html, /Your meeting with jordan is confirmed\./);
  assert.match(html, /5 min ago/);
  assert.match(
    html,
    /<a href="#\/student-appointments\?view=meetings"[^>]*>Open<\/a>/,
  );
  assert.match(html, />Mark as read</);
  assert.match(html, /aria-label="Dismiss: Meeting confirmed"/);
  assert.match(html, /\(unread\)/);
});

test("a read notification has no Mark as read button and no unread styling", () => {
  const html = render({ item: item({ read: true }) });
  assert.doesNotMatch(html, /unread/);
  assert.doesNotMatch(html, /Mark as read/);
  assert.match(html, />Dismiss</);
});

test("text from other people is escaped and cannot become HTML", () => {
  const html = render({
    item: item({
      title: "<img src=x onerror=alert(1)>",
      body: "<script>alert(1)</script> '; DROP TABLE notifications; --",
    }),
  });
  assert.doesNotMatch(html, /<img|<script/);
  assert.match(html, /&lt;img src=x onerror=alert\(1\)&gt;/);
  assert.match(html, /&lt;script&gt;alert\(1\)&lt;\/script&gt;/);
});

test("an unsafe link is never rendered as a link", () => {
  for (const link of ["javascript:alert(1)", "https://evil.example/", null]) {
    const html = render({ item: item({ link }) });
    assert.doesNotMatch(html, />Open</);
    assert.doesNotMatch(html, /javascript:|evil\.example/);
  }
});

test("a notification with no body shows no empty paragraph", () => {
  assert.doesNotMatch(
    render({ item: item({ body: "" }) }),
    /notification-body/,
  );
});

test("the page is open to students, advisors and admins, and only when logged in", () => {
  const ready = (role) => ({ routeVersion: 0, status: "ready", role });
  for (const role of ["student", "advisor", "admin"])
    assert.equal(routeAccess("notifications", ready(role), 0), "allowed", role);
  assert.equal(routeAccess("notifications", ready("guest"), 0), "denied");
  assert.equal(
    routeAccess("notifications", { routeVersion: -1, status: "checking" }, 0),
    "checking",
  );
});
