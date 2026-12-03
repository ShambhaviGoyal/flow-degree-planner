import test from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";

test("Course Catalog mounts the shared student navbar with Courses active", async () => {
  const previousWindow = globalThis.window;
  globalThis.window = { location: { href: "http://localhost:5173/#/student-courses", hash: "#/student-courses" } };
  const server = await createServer({
    server: { middlewareMode: true, hmr: false },
    appType: "custom",
  });
  try {
    const { default: StudentCourseCatalog } = await server.ssrLoadModule(
      "/pages/student-courses/StudentCourseCatalog.jsx",
    );
    const markup = renderToStaticMarkup(React.createElement(StudentCourseCatalog));
    assert.equal((markup.match(/class="app-navbar app-navbar-student"/g) || []).length, 1);
    assert.match(markup, /aria-label="Student navigation"/);
    assert.match(markup, /href="#\/student-courses" class="active" aria-current="page"/);
    assert.match(markup, /class="student-catalog"/);
  } finally {
    await server.close();
    globalThis.window = previousWindow;
  }
});

test("advisor meeting header omits student-only back navigation", async () => {
  const previousWindow = globalThis.window;
  globalThis.window = { location: { href: "http://localhost:5173/#/advisor-meeting-summary", hash: "#/advisor-meeting-summary" } };
  const server = await createServer({
    server: { middlewareMode: true, hmr: false },
    appType: "custom",
  });
  try {
    const { default: MeetingRecords } = await server.ssrLoadModule(
      "/pages/meeting-records/MeetingRecords.jsx",
    );
    const advisor = renderToStaticMarkup(React.createElement(MeetingRecords, { role: "advisor" }));
    const student = renderToStaticMarkup(React.createElement(MeetingRecords, { role: "student" }));
    assert.doesNotMatch(advisor, /class="meeting-back"|ADVISOR WORKSPACE/);
    assert.doesNotMatch(advisor, /Manage availability/);
    for (const label of ["Availability", "My meetings", "Summaries", "Private notes"])
      assert.match(advisor, new RegExp(`>${label}`));
    for (const label of ["Schedule", "My meetings", "Summaries", "Private notes"])
      assert.match(student, new RegExp(`>${label}`));
    assert.match(student, /STUDENT ADVISING/);
  } finally {
    await server.close();
    globalThis.window = previousWindow;
  }
});
