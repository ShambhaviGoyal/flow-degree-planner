import test from "node:test";
import assert from "node:assert/strict";
import {
  createMessagingApi,
  validateMessage,
  orderedMessages,
  messageTime,
} from "../../frontend/pages/advising-messages/messages.js";
import { routeAccess } from "../../frontend/lib/routeAccess.js";
test("rejects whitespace and messages above the limit; accepts boundaries and Unicode characters", () => {
  for (const text of ["", " \n\t", "a".repeat(2001)])
    assert.ok(validateMessage(text));
  for (const text of [
    "Hi",
    "a".repeat(2000),
    "🙂".repeat(2000),
    "  Hello\nthere  ",
  ])
    assert.equal(validateMessage(text), "");
});
test("sends only the selected thread, trimmed text, CSRF token and stable retry key", async () => {
  const calls = [];
  const api = createMessagingApi(async (...args) => {
    calls.push(args);
    return { success: true };
  });
  const controller = new AbortController();
  await api.threads(controller.signal);
  await api.messages("a&b", controller.signal);
  await api.send(7, "  Hello\nworld  ", "csrf", "retry-key");
  assert.equal(calls[0][1].signal, controller.signal);
  assert.equal(
    calls[1][0],
    "controllers/advising-messages/messages.php?thread_id=a%26b",
  );
  assert.deepEqual(calls[2][1].json, {
    thread_id: 7,
    body: "Hello\nworld",
    request_key: "retry-key",
  });
  assert.deepEqual(calls[2][1].headers, { "X-CSRF-Token": "csrf" });
});
test("deduplicates by server ID and orders same-time messages by ID without mutating input", () => {
  const messages = [
    { id: 10, created_at: "2026-11-19T12:01:00Z" },
    { id: 2, created_at: "2026-11-19T12:00:00Z" },
    { id: 1, created_at: "2026-11-19T12:00:00Z" },
    { id: "2", created_at: "2026-11-19T12:00:00Z", body: "confirmed" },
  ];
  const sorted = orderedMessages(messages);
  assert.deepEqual(
    sorted.map((item) => item.id),
    [1, "2", 10],
  );
  assert.equal(sorted[1].body, "confirmed");
  assert.equal(messages.length, 4);
});
test("role routes deny another role and require a verified session", () => {
  const ready = (role) => ({ status: "ready", role, routeVersion: 1 });
  assert.equal(routeAccess("student-messages", ready("student"), 1), "allowed");
  assert.equal(routeAccess("advisor-messages", ready("advisor"), 1), "allowed");
  assert.equal(routeAccess("student-messages", ready("advisor"), 1), "denied");
  assert.equal(routeAccess("advisor-messages", ready("student"), 1), "denied");
  assert.equal(
    routeAccess("advisor-messages", ready("advisor"), 2),
    "checking",
  );
});
test("bad timestamps are readable rather than crashing history", () => {
  assert.equal(messageTime("bad"), "Time unavailable");
  assert.ok(messageTime("2026-11-19T12:00:00Z").includes("Nov"));
});

test("edits target a message in its thread with a CSRF token and retry key", async () => {
  let call;
  const api = createMessagingApi(async (...args) => {
    call = args;
    return { success: true };
  });
  await api.edit(7, 12, "  Updated\nmessage  ", "csrf-edit", "stable-edit-key");
  assert.equal(call[0], "controllers/advising-messages/messages.php");
  assert.equal(call[1].method, "PUT");
  assert.deepEqual(call[1].json, {
    thread_id: 7,
    message_id: 12,
    body: "Updated\nmessage",
    request_key: "stable-edit-key",
  });
  assert.equal(call[1].headers["X-CSRF-Token"], "csrf-edit");
});
