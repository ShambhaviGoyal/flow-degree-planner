import test from "node:test";
import assert from "node:assert/strict";
import { schoolClient, schools } from "./school_client_fixture.mjs";

for (const school of schools) {
  test(`${school}: actual AI client obtains a token and sends questions locally`, async () => {
    const client = await schoolClient(
      school,
      `export { createFlowAiClient } from './src/frontend/pages/flow-ai/flowAiChat.js';`,
      (call) => ({
        body:
          call.method === "POST"
            ? { success: true, answer: "Fixture answer" }
            : { success: true, csrfToken: `${school}-ai-token` },
      }),
    );
    const answer = await client
      .createFlowAiClient(client.requestApi)
      .ask("Summarize my saved plan.");
    assert.equal(answer, "Fixture answer");
    assert.equal(client.calls.length, 2);
    for (const call of client.calls) {
      assert.equal(call.url, client.backend + "controllers/flow-ai/chat.php");
      assert.equal(call.credentials, "same-origin");
    }
    assert.equal(client.calls[1].headers["X-CSRF-Token"], `${school}-ai-token`);
    assert.equal(
      client.calls[1].body.get("question"),
      "Summarize my saved plan.",
    );
  });
  test(`${school}: notification reads and individual read mutations stay local`, async () => {
    const client = await schoolClient(
      school,
      `export { loadNotifications, markRead, safeLink } from './src/frontend/lib/notifications.js';`,
      () => ({
        body: {
          success: true,
          csrfToken: "notification-token",
          notifications: [],
        },
      }),
    );
    await client.loadNotifications(client.requestApi);
    await client.markRead(client.requestApi, "notification-token", 7);
    for (const call of client.calls)
      assert.equal(
        call.url,
        client.backend + "controllers/notifications/notifications.php",
      );
    const call = client.calls[1];
    assert.equal(call.headers["X-CSRF-Token"], "notification-token");
    assert.equal(call.body.get("action"), "mark-read");
    assert.equal(call.body.get("notificationId"), "7");
    assert.equal(client.safeLink("#/planner"), "#/planner");
    assert.equal(client.safeLink("https://other.example/app/"), null);
  });
  test(`${school}: expired sessions surface an error and dispatch expiry`, async () => {
    const client = await schoolClient(school, "", () => ({
      status: 401,
      body: { success: false, message: "Sign in again" },
    }));
    await assert.rejects(
      client.requestApi("controllers/notifications/notifications.php"),
      (error) => error.status === 401,
    );
    assert.deepEqual(client.events, ["flow:session-expired"]);
  });
}
