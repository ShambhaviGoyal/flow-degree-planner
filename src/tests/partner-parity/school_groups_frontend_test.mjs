import test from "node:test";
import assert from "node:assert/strict";
import { schoolClient, schools } from "./school_client_fixture.mjs";

for (const school of schools) {
  test(`${school}: shared group cards preserve membership and local navigation`, async () => {
    const client = await schoolClient(
      school,
      `
      export { GroupCard } from './src/frontend/pages/student-interest-groups/StudentInterestGroups.jsx';
      export { createElement } from 'react';
      export { renderToStaticMarkup } from 'react-dom/server';
    `,
    );
    const group = {
      group_id: 42,
      group_name: `${school} Mathematics`,
      interest_name: "Mathematics",
      visibility: "Public",
      member_count: 1,
      is_member: true,
    };
    const html = client.renderToStaticMarkup(
      client.createElement(client.GroupCard, { group, view: "all" }),
    );
    assert.ok(html.includes(group.group_name));
    assert.ok(html.includes("Joined"));
    assert.ok(html.includes("#/interest-group?group_id=42"));
    assert.ok(!html.includes('href="http'));
  });
  test(`${school}: group creation and membership writes preserve school URL and CSRF`, async () => {
    const client = await schoolClient(school, "", () => ({
      body: { success: true },
    }));
    await client.requestApi("controllers/interest-groups/groups.php");
    assert.equal(
      client.calls.at(-1).url,
      client.backend + "controllers/interest-groups/groups.php",
    );
    await client.requestApi("controllers/interest-groups/groups.php", {
      method: "POST",
      headers: { "X-CSRF-Token": "group-token" },
      json: {
        group_name: `${school} Mathematics`,
        interest_name: "Mathematics",
        visibility: "Public",
      },
    });
    const creation = client.calls.at(-1);
    assert.equal(JSON.parse(creation.body).group_name, `${school} Mathematics`);
    assert.equal(creation.headers["X-CSRF-Token"], "group-token");
    assert.equal(creation.credentials, "same-origin");
    await client.requestApi("controllers/interest-groups/memberships.php", {
      method: "POST",
      headers: { "X-CSRF-Token": "group-token" },
      json: { action: "join", group_id: 42 },
    });
    assert.equal(
      client.calls.at(-1).url,
      client.backend + "controllers/interest-groups/memberships.php",
    );
    assert.equal(JSON.parse(client.calls.at(-1).body).group_id, 42);
  });
}
