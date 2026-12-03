import test from "node:test";
import assert from "node:assert/strict";
import { schoolClient, schools } from "./school_client_fixture.mjs";

for (const school of schools) {
  test(`${school}: shared meeting tabs preserve role-specific local routes`, async () => {
    const client = await schoolClient(
      school,
      `
      export { default as Tabs } from './src/frontend/components/MeetingsTabs.jsx';
      export { createElement } from 'react';
      export { renderToStaticMarkup } from 'react-dom/server';
    `,
    );
    for (const role of ["student", "advisor"]) {
      const html = client.renderToStaticMarkup(
        client.createElement(client.Tabs, {
          role,
          current: "notes",
          meetingId: 101,
        }),
      );
      for (const label of ["My meetings", "Summaries", "Private notes"])
        assert.ok(html.includes(label));
      assert.ok(html.includes(`#/${role}-meeting-notes?id=101`));
      assert.ok(html.includes(`#/${role}-meeting-summary?id=101`));
      assert.ok(!html.includes('href="http'));
      assert.ok(
        !html.includes(
          `/${role === "advisor" ? "student" : "advisor"}-meeting-notes`,
        ),
      );
    }
  });
  test(`${school}: meeting reads and private-note writes use the school backend`, async () => {
    const client = await schoolClient(school, "", () => ({
      body: { success: true },
    }));
    for (const path of [
      "controllers/appointments/student-appointments.php",
      "controllers/appointments/advisor-availability.php",
      "controllers/meeting-records/records.php",
      "controllers/meeting-records/advisor.php",
    ]) {
      await client.requestApi(path);
      assert.equal(client.calls.at(-1).url, client.backend + path);
      assert.equal(client.calls.at(-1).credentials, "same-origin");
    }
    await client.requestApi("controllers/meeting-records/records.php", {
      method: "POST",
      headers: { "X-CSRF-Token": "school-note-token" },
      fields: {
        action: "note",
        meetingId: 101,
        revision: 0,
        body: "Private note",
      },
    });
    const call = client.calls.at(-1);
    assert.equal(
      call.url,
      client.backend + "controllers/meeting-records/records.php",
    );
    assert.equal(call.headers["X-CSRF-Token"], "school-note-token");
    assert.equal(call.body.get("body"), "Private note");
    assert.equal(call.body.get("meetingId"), "101");
  });
}
