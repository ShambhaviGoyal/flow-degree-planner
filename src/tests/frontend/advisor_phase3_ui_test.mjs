import test from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";

test("advisor dashboard keeps schedule navigation and degree actions have the requested order", async () => {
  const originalWindow = globalThis.window;
  globalThis.window = {
    location: { href: "http://localhost:5173/app/", hash: "#/degree-programs" },
  };
  const server = await createServer({
    server: { middlewareMode: true, hmr: false },
    appType: "custom",
  });
  try {
    const { default: AdvisorDashboard } = await server.ssrLoadModule(
      "/pages/advisor-dashboard/AdvisorDashboard.jsx",
    );
    const dashboard = renderToStaticMarkup(
      React.createElement(AdvisorDashboard),
    );
    assert.match(dashboard, /View Schedule/);
    assert.match(dashboard, /href="#\/advisor-profile"/);
    assert.doesNotMatch(dashboard, /Meeting notes &amp; summaries/);

    const { default: DegreePrograms } = await server.ssrLoadModule(
      "/pages/degree-programs/DegreePrograms.jsx",
    );
    const programs = renderToStaticMarkup(
      React.createElement(DegreePrograms, { mode: "list" }),
    );
    assert.ok(
      programs.indexOf("+ Create Degree Program") <
        programs.indexOf("Import CSV"),
    );
  } finally {
    await server.close();
    globalThis.window = originalWindow;
  }
});
