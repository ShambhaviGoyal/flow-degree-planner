import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";

globalThis.window = {
  dispatchEvent: () => true,
  location: { href: "http://localhost:5173/" },
};
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(async () => vite.close());
const {
  default: GroupEvents,
  formatMeetupTime,
  easternLocalToUtc,
  validateProposedSlot,
  loadGroupEvents,
  saveMeetupAvailability,
  createMeetupSlot,
  publishGroupMeetup,
} = await vite.ssrLoadModule("/pages/student-interest-groups/GroupEvents.jsx");

const slot = {
  slot_id: 9,
  group_id: 42,
  starts_at: "2027-01-15T15:00:00Z",
  ends_at: "2027-01-15T16:00:00Z",
  availability: "maybe",
};
const meetup = {
  meetup_id: 3,
  version: 1,
  source_times_match: true,
  group_id: 42,
  slot_id: 9,
  title: "Coffee chat",
  location: "Student Union",
  starts_at: slot.starts_at,
  ends_at: slot.ends_at,
};
const json = (value, status = 200) =>
  new Response(JSON.stringify(value), {
    status,
    headers: { "Content-Type": "application/json" },
  });

test("Events panel starts with an accessible loading state", () => {
  const markup = renderToStaticMarkup(
    React.createElement(GroupEvents, {
      groupId: 42,
      isAdmin: false,
      csrfToken: "token",
      onAccessError: () => {},
      onRefreshGroup: () => {},
    }),
  );
  assert.match(markup, /id="group-events-panel"/);
  assert.match(markup, /aria-labelledby="group-events-tab"/);
  assert.match(markup, /Loading events/);
  assert.match(markup, /Eastern Time \(ET\)/);
});

test("Eastern display and input conversion follow daylight saving time", () => {
  assert.match(
    formatMeetupTime(slot.starts_at, slot.ends_at),
    /Fri, Jan 15, 2027 10:00 - 11:00 AM EST/,
  );
  assert.match(
    formatMeetupTime("2027-01-16T04:00:00Z", "2027-01-16T06:00:00Z"),
    /Fri, Jan 15, 2027 11:00 PM EST - Sat, Jan 16, 2027 1:00 AM EST/,
  );
  assert.equal(easternLocalToUtc("2027-01-15T10:00"), slot.starts_at);
  assert.equal(easternLocalToUtc("2027-07-15T10:00"), "2027-07-15T14:00:00Z");
  assert.equal(easternLocalToUtc("2027-03-14T02:30"), null);
  assert.equal(easternLocalToUtc("2027-11-07T01:30"), null);
  assert.equal(easternLocalToUtc("2027-02-30T10:00"), null);
  assert.equal(validateProposedSlot("", "").error.includes("both"), true);
  assert.match(
    validateProposedSlot("2027-01-15T11:00", "2027-01-15T10:00").error,
    /after/,
  );
  assert.deepEqual(
    validateProposedSlot("2027-01-15T10:00", "2027-01-15T11:00"),
    {
      startsAt: slot.starts_at,
      endsAt: slot.ends_at,
      error: "",
    },
  );
});

test("member load gets only own slot status and upcoming meetups, scoped by group", async () => {
  const originalFetch = globalThis.fetch;
  const calls = [];
  globalThis.fetch = async (url, options) => {
    calls.push({ url: String(url), options });
    return String(url).includes("meetup-slots.php")
      ? json({
          success: true,
          slots: [slot],
          display_timezone: "America/New_York",
        })
      : json({
          success: true,
          meetups: [meetup],
          display_timezone: "America/New_York",
        });
  };
  try {
    const result = await loadGroupEvents(42, false);
    assert.deepEqual(result.slots, [slot]);
    assert.deepEqual(result.meetups, [meetup]);
    assert.deepEqual(result.reviews, []);
    assert.equal(calls.length, 2);
    assert(calls.every((call) => call.url.endsWith("group_id=42")));
    assert(calls.every((call) => call.options.credentials === "same-origin"));
    assert(
      calls.every((call) => !call.url.includes("meetup-availability.php")),
    );
    await assert.rejects(
      loadGroupEvents(43, false),
      /events response is incomplete/,
    );
  } finally {
    globalThis.fetch = originalFetch;
  }
});

test("admin load requests counts and member responses", async () => {
  const originalFetch = globalThis.fetch;
  const calls = [];
  globalThis.fetch = async (url) => {
    calls.push(String(url));
    if (String(url).includes("meetup-availability.php"))
      return json({
        success: true,
        slots: [
          {
            ...slot,
            counts: { available: 1, maybe: 1, unavailable: 0 },
            responses: [
              { student_id: 2, full_name: "Bob Smith", status: "maybe" },
            ],
          },
        ],
        display_timezone: "America/New_York",
      });
    if (String(url).includes("meetup-slots.php"))
      return json({
        success: true,
        slots: [slot],
        display_timezone: "America/New_York",
      });
    return json({
      success: true,
      meetups: [meetup],
      display_timezone: "America/New_York",
    });
  };
  try {
    const result = await loadGroupEvents(42, true);
    assert.equal(calls.length, 3);
    assert.equal(result.reviews[0].counts.available, 1);
    assert.equal(result.reviews[0].responses[0].full_name, "Bob Smith");
  } finally {
    globalThis.fetch = originalFetch;
  }
});

test("availability can be saved and updated with PUT and CSRF", async () => {
  const originalFetch = globalThis.fetch;
  const calls = [];
  globalThis.fetch = async (url, options) => {
    calls.push({ url: String(url), options });
    const body = JSON.parse(options.body);
    return json({
      success: true,
      availability: {
        slot_id: body.slot_id,
        group_id: body.group_id,
        status: body.status,
      },
    });
  };
  try {
    assert.equal(
      (await saveMeetupAvailability(42, 9, "available", "token")).status,
      "available",
    );
    assert.equal(
      (await saveMeetupAvailability(42, 9, "unavailable", "token")).status,
      "unavailable",
    );
    assert.equal(calls.length, 2);
    assert(
      calls.every(
        ({ url, options }) =>
          url.endsWith("meetup-availability.php") &&
          options.method === "PUT" &&
          options.headers["X-CSRF-Token"] === "token" &&
          options.credentials === "same-origin",
      ),
    );
  } finally {
    globalThis.fetch = originalFetch;
  }
});

test("admin proposals and publishing use the Task #143 POST contracts", async () => {
  const originalFetch = globalThis.fetch;
  const calls = [];
  globalThis.fetch = async (url, options) => {
    calls.push({ url: String(url), options });
    return String(url).includes("meetup-slots.php")
      ? json({ success: true, slot })
      : json({
          success: true,
          meetup: {
            ...meetup,
            announcement: {
              post_id: 12,
              group_id: 42,
              meetup_id: 3,
              source_slot_id: 9,
              state: "published",
              link: "#/interest-group?group_id=42&post_id=12",
            },
          },
          replayed: false,
          source_slot_id: 9,
          source_slot_state: "consumed",
          display_timezone: "America/New_York",
        });
  };
  try {
    await createMeetupSlot(42, slot.starts_at, slot.ends_at, "token");
    await publishGroupMeetup(42, 9, "Coffee chat", "Student Union", "token");
    assert.deepEqual(JSON.parse(calls[0].options.body), {
      group_id: 42,
      starts_at: slot.starts_at,
      ends_at: slot.ends_at,
    });
    assert.deepEqual(JSON.parse(calls[1].options.body), {
      group_id: 42,
      slot_id: 9,
      title: "Coffee chat",
      location: "Student Union",
    });
    assert(
      calls.every(
        ({ options }) =>
          options.method === "POST" &&
          options.headers["X-CSRF-Token"] === "token",
      ),
    );
  } finally {
    globalThis.fetch = originalFetch;
  }
});

test("API failures retain status for recoverable UI errors", async () => {
  const originalFetch = globalThis.fetch;
  try {
    for (const status of [401, 403, 404, 409, 422]) {
      globalThis.fetch = async () =>
        json({ success: false, message: `HTTP ${status}` }, status);
      await assert.rejects(
        saveMeetupAvailability(42, 9, "maybe", "token"),
        (error) => error.status === status,
      );
    }
  } finally {
    globalThis.fetch = originalFetch;
  }
});
