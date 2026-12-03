import test from "node:test";
import assert from "node:assert/strict";
import {
  summaryDate,
  advisorSlotsInRange,
  meetingsInRange,
  countOpenBlocks,
} from "../../frontend/components/availability-summary/summaryData.js";
const fixtures = [
  { id: 1, startsAt: "2026-10-20T03:30:00Z", status: "Requested" },
  { id: 2, startsAt: "2026-10-20T13:00:00Z", status: "Scheduled" },
  { id: 3, startsAt: "2026-10-21T03:59:00Z", status: "Requested" },
  { id: 4, startsAt: "2026-10-21T04:00:00Z", status: "Denied" },
];
test("date ranges use Eastern dates, not the browser or UTC date", () => {
  assert.equal(summaryDate(fixtures[0].startsAt), "2026-10-19");
  assert.deepEqual(
    meetingsInRange(fixtures, "2026-10-20", "2026-10-20").map((m) => m.id),
    [2, 3],
  );
});
test("selected endpoints are inclusive and a missing endpoint means a single day", () => {
  assert.equal(meetingsInRange(fixtures, "2026-10-19", "2026-10-21").length, 4);
  assert.deepEqual(
    meetingsInRange(fixtures, "2026-10-20", null).map((m) => m.id),
    [2, 3],
  );
  assert.equal(meetingsInRange(fixtures, "2026-10-22", "2026-10-25").length, 0);
});
test("pending and confirmed counts exclude denied requests", () => {
  const range = meetingsInRange(fixtures, "2026-10-19", "2026-10-21");
  assert.equal(range.filter((m) => m.status === "Requested").length, 2);
  assert.equal(range.filter((m) => m.status === "Scheduled").length, 1);
});
test("daylight saving transitions retain their Eastern calendar day", () => {
  assert.equal(summaryDate("2026-11-01T05:30:00Z"), "2026-11-01");
  assert.equal(summaryDate("2026-11-01T06:30:00Z"), "2026-11-01");
});
test("advisor response timestamps and student response timestamps give the same range", () => {
  const advisor = fixtures.map((m) => ({
    ...m,
    starts_at: m.startsAt.replace("T", " ").replace("Z", ""),
  }));
  assert.deepEqual(
    meetingsInRange(advisor, "2026-10-20", "2026-10-20", "starts_at").map(
      (m) => m.id,
    ),
    [2, 3],
  );
});
test("open counts exclude every half hour of a reserved meeting and keep its ending slot open", () => {
  const published = new Set([
    "2026-10-20:4",
    "2026-10-20:5",
    "2026-10-20:6",
    "2026-10-21:4",
  ]);
  const requests = [
    {
      status: "Scheduled",
      starts_at: "2026-10-20 13:00:00",
      ends_at: "2026-10-20 14:00:00",
    },
  ];
  assert.equal(
    countOpenBlocks(published, requests, "2026-10-20", "2026-10-20"),
    1,
  );
  assert.equal(
    countOpenBlocks(published, requests, "2026-10-20", "2026-10-21"),
    2,
  );
});
test("pending reservations close slots, denied meetings do not, duplicates count once", () => {
  const published = new Set(["2026-10-20:4", "2026-10-20:4"]);
  const request = {
    starts_at: "2026-10-20 13:00:00",
    ends_at: "2026-10-20 13:30:00",
  };
  assert.equal(
    countOpenBlocks(
      published,
      [{ ...request, status: "Requested" }],
      "2026-10-20",
      null,
    ),
    0,
  );
  assert.equal(
    countOpenBlocks(
      published,
      [{ ...request, status: "Denied" }],
      "2026-10-20",
      null,
    ),
    1,
  );
  assert.equal(countOpenBlocks(published, [], "2026-10-21", "2026-10-22"), 0);
});

test("advisor summary selection uses all returned slots independently of calendar filtering", () => {
  const slots = [
    { id: "a", advisorId: 2, startsAt: "2026-10-20T13:00:00Z" },
    { id: "b", advisorId: 4, startsAt: "2026-10-20T13:30:00Z" },
    { id: "c", advisorId: 4, startsAt: "2026-10-21T13:30:00Z" },
    { id: "d", advisorId: 9, startsAt: "2026-10-20T14:00:00Z" },
  ];
  assert.deepEqual(
    advisorSlotsInRange(slots, "4", "2026-10-20", "2026-10-20").map(
      (s) => s.id,
    ),
    ["b"],
  );
  assert.equal(
    advisorSlotsInRange(slots, "9", "2026-10-20", "2026-10-20").length,
    1,
  );
  assert.equal(
    advisorSlotsInRange(slots, "99", "2026-10-20", "2026-10-20").length,
    0,
  );
});
