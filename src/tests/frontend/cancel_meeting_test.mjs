import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
import {
  cancelMeeting,
  cancelMeetingFields,
  cancelReasonLimit,
  cancelledText,
  needsNewTime,
  rescheduleMeeting,
} from "../../frontend/lib/meetingCancel.js";

globalThis.window = { location: { href: "http://localhost:5173/" } };
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(async () => vite.close());
const { default: CancelMeeting } = await vite.ssrLoadModule(
  "/components/CancelMeeting.jsx",
);

const apiError = (message, status) =>
  Object.assign(new Error(message), { status });

test("the request sends action=cancel, the id and a trimmed reason with the CSRF header", async () => {
  const calls = [];
  const result = await cancelMeeting(
    async (path, options) => {
      calls.push({ path, ...options });
      return { success: true, message: "Meeting cancelled." };
    },
    "controllers/appointments/student-appointments.php",
    "token-1",
    12,
    "  Class conflict  ",
  );
  assert.equal(result.message, "Meeting cancelled.");
  assert.equal(calls.length, 1);
  assert.equal(
    calls[0].path,
    "controllers/appointments/student-appointments.php",
  );
  assert.equal(calls[0].method, "POST");
  assert.equal(calls[0].headers["X-CSRF-Token"], "token-1");
  assert.deepEqual(calls[0].fields, {
    action: "cancel",
    appointmentId: 12,
    reason: "Class conflict",
  });
});

test("without a CSRF token nothing is sent and the user is told to reload", async () => {
  let sent = false;
  for (const token of [null, undefined, ""]) {
    await assert.rejects(
      cancelMeeting(async () => (sent = true), "x", token, 1, ""),
      { message: "Reload the page and try again." },
    );
  }
  assert.equal(sent, false);
});

test("server errors reach the caller with their status", async () => {
  const failing = async () => {
    throw apiError("This meeting has already changed.", 409);
  };
  await assert.rejects(cancelMeeting(failing, "x", "t", 1, ""), {
    message: "This meeting has already changed.",
    status: 409,
  });
});

test("a missing or odd reason becomes an empty string, never undefined", () => {
  assert.equal(cancelMeetingFields(1, undefined).reason, "");
  assert.equal(cancelMeetingFields(1, null).reason, "");
  assert.equal(cancelMeetingFields(1, "   ").reason, "");
  assert.equal(cancelReasonLimit, 500);
});

test("cancelled text says who cancelled, from each side, and keeps the reason as plain text", () => {
  assert.equal(
    cancelledText({ cancelledBy: "student", cancelReason: null }, "student"),
    "Cancelled by you.",
  );
  assert.equal(
    cancelledText(
      { cancelledBy: "advisor", cancelReason: "Out sick" },
      "student",
    ),
    "Cancelled by your advisor. Reason: Out sick",
  );
  assert.equal(
    cancelledText({ cancelledBy: "student", cancelReason: "Exam" }, "advisor"),
    "Cancelled by the student. Reason: Exam",
  );
  assert.equal(cancelledText({}, "student"), "Cancelled.");
  const attack = "<script>alert(1)</script>";
  assert.ok(
    cancelledText(
      { cancelledBy: "advisor", cancelReason: attack },
      "student",
    ).endsWith(attack),
  );
});

test("the cancel button is shown first, with no form until it is clicked", () => {
  const html = renderToStaticMarkup(
    React.createElement(CancelMeeting, { who: "Jordan", onCancel() {} }),
  );
  assert.match(
    html,
    /<button[^>]*class="cancel-meeting-button"[^>]*aria-expanded="false"[^>]*>Cancel meeting<\/button>/,
  );
  assert.doesNotMatch(html, /<form|<textarea/);
});

test("reason text is escaped when a cancelled meeting is shown", () => {
  const text = cancelledText(
    { cancelledBy: "advisor", cancelReason: "<img src=x onerror=alert(1)>" },
    "student",
  );
  const html = renderToStaticMarkup(
    React.createElement("p", { className: "appointment-record-hint" }, text),
  );
  assert.doesNotMatch(html, /<img/);
  assert.match(html, /&lt;img src=x onerror=alert\(1\)&gt;/);
});

test("an advisor can ask the student to reschedule: the same request with action=reschedule", async () => {
  const calls = [];
  await cancelMeeting(
    async (path, options) => calls.push(options),
    "x",
    "tok",
    7,
    " Out sick ",
    true,
  );
  assert.deepEqual(calls[0].fields, {
    action: "reschedule",
    appointmentId: 7,
    reason: "Out sick",
  });
  assert.equal(cancelMeetingFields(7, "", false).action, "cancel");
  assert.equal(cancelMeetingFields(7, "").action, "cancel");
});

test("a student reschedule sends the meeting, the new time and the CSRF header", async () => {
  const calls = [];
  const result = await rescheduleMeeting(
    async (path, options) => {
      calls.push({ path, ...options });
      return { success: true, message: "Your meeting was rescheduled." };
    },
    "controllers/appointments/student-appointments.php",
    "tok-2",
    5,
    "1:2026-11-12:6",
    "  Exam  ",
  );
  assert.equal(result.message, "Your meeting was rescheduled.");
  assert.equal(calls[0].method, "POST");
  assert.equal(calls[0].headers["X-CSRF-Token"], "tok-2");
  assert.deepEqual(calls[0].fields, {
    action: "reschedule",
    appointmentId: 5,
    slotId: "1:2026-11-12:6",
    reason: "Exam",
  });
});

test("rescheduling needs a CSRF token and a chosen time before anything is sent", async () => {
  let sent = false;
  const api = async () => (sent = true);
  await assert.rejects(rescheduleMeeting(api, "x", "", 1, "1:2026-11-12:6"), {
    message: "Reload the page and try again.",
  });
  for (const slot of [null, undefined, ""]) {
    await assert.rejects(rescheduleMeeting(api, "x", "tok", 1, slot), {
      message: "Choose a new time.",
    });
  }
  assert.equal(sent, false);
});

test("a reschedule conflict keeps its status so the page can refresh", async () => {
  const failing = async () => {
    throw apiError(
      "This time is no longer available. Choose another time.",
      409,
    );
  };
  await assert.rejects(
    rescheduleMeeting(failing, "x", "t", 1, "1:2026-11-12:6"),
    {
      status: 409,
    },
  );
});

test("a meeting the advisor cancelled to reschedule says so to the student", () => {
  assert.equal(
    cancelledText(
      { cancelledBy: "advisor", rescheduleRequested: true, cancelReason: null },
      "student",
    ),
    "Cancelled by your advisor, who asked you to choose a new time.",
  );
  assert.equal(
    cancelledText(
      {
        cancelledBy: "advisor",
        rescheduleRequested: true,
        cancelReason: "Out sick",
      },
      "student",
    ),
    "Cancelled by your advisor, who asked you to choose a new time. Reason: Out sick",
  );
  assert.equal(
    cancelledText(
      { cancelledBy: "advisor", rescheduleRequested: false },
      "student",
    ),
    "Cancelled by your advisor.",
  );
  assert.equal(
    cancelledText(
      { cancelledBy: "student", rescheduleRequested: true },
      "student",
    ),
    "Cancelled by you.",
  );
});

test("a meeting the advisor cancelled to reschedule needs action until a replacement exists", () => {
  const now = new Date("2026-11-10T12:00:00Z");
  const asked = {
    id: 3,
    advisorId: 1,
    status: "Cancelled",
    rescheduleRequested: true,
    startsAt: "2026-11-12T15:00:00Z",
  };
  const active = (id, advisorId, status, startsAt) => ({
    id,
    advisorId,
    status,
    startsAt,
  });
  assert.equal(needsNewTime(asked, [asked], now), true);
  assert.equal(
    needsNewTime(
      asked,
      [asked, active(4, 2, "Scheduled", "2026-11-13T15:00:00Z")],
      now,
    ),
    true,
    "another advisor's meeting does not replace it",
  );
  assert.equal(
    needsNewTime(
      asked,
      [asked, active(5, 1, "Requested", "2026-11-13T15:00:00Z")],
      now,
    ),
    false,
    "a new pending request with the same advisor replaces it",
  );
  assert.equal(
    needsNewTime(
      asked,
      [asked, active(6, 1, "Scheduled", "2026-11-13T15:00:00Z")],
      now,
    ),
    false,
  );
  assert.equal(
    needsNewTime(
      asked,
      [asked, active(7, 1, "Cancelled", "2026-11-13T15:00:00Z")],
      now,
    ),
    true,
    "a cancelled meeting is not a replacement",
  );
  assert.equal(
    needsNewTime(
      asked,
      [asked, active(8, 1, "Scheduled", "2026-11-09T15:00:00Z")],
      now,
    ),
    true,
    "a past meeting is not a replacement",
  );
  assert.equal(
    needsNewTime({ ...asked, rescheduleRequested: false }, [], now),
    false,
    "an ordinary cancel needs no action",
  );
  assert.equal(
    needsNewTime({ ...asked, startsAt: "2026-11-09T15:00:00Z" }, [], now),
    false,
    "a meeting in the past needs no action",
  );
  assert.equal(needsNewTime({ ...asked, status: "Scheduled" }, [], now), false);
});
