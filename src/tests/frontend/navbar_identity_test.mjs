import test from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";

test("role navigation omits redundant entries and keeps profile/dashboard destinations", async () => {
  const previous = globalThis.window;
  globalThis.window = {
    location: { href: "http://localhost:5173/", hash: "#/profile" },
  };
  const server = await createServer({
    server: { middlewareMode: true, hmr: false },
    appType: "custom",
    optimizeDeps: { noDiscovery: true, include: [] },
  });
  try {
    const { default: Navbar } = await server.ssrLoadModule(
      "/components/AppNavbar.jsx",
    );
    for (const role of ["student", "advisor"]) {
      const profile = role === "student" ? "#/profile" : "#/advisor-account";
      const home = role === "student" ? "#/dashboard" : "#/advisor-dashboard";
      const html = renderToStaticMarkup(
        React.createElement(Navbar, {
          role,
          displayName: "Demo Name",
          active: profile,
        }),
      );
      const nav = html.match(/<nav[\s\S]*?<\/nav>/)[0];
      assert.doesNotMatch(nav, />Dashboard<|>Flow AI<|>Profile</);
      assert.match(html, new RegExp(`href="${home}" class="app-logo"`));
      assert.match(html, new RegExp(`class="app-identity" href="${profile}"`));
      assert.match(html, /aria-label="Open Demo Name&#x27;s profile"/);
      assert.match(html, /aria-current="page"/);
      if (role === "advisor")
        assert.match(nav, /href="#\/advisor-profile"[\s\S]*?>Meetings</);
      else assert.match(nav, />Interest Groups</);
    }
    const html = renderToStaticMarkup(
      React.createElement(Navbar, {
        role: "student",
        workspace: {
          home: "#/school-workspace",
          label: "School navigation",
          links: [
            { label: "Profile", href: "#/school-workspace?section=Profile" },
            { label: "Courses", href: "#/school-workspace?section=Courses" },
            { label: "Degree audit", href: "#/school-workspace?section=Audit" },
          ],
        },
      }),
    );
    assert.match(
      html,
      /class="app-identity" href="#\/school-workspace\?section=Profile"/,
    );
    assert.match(html, /aria-label="Open your profile"/);
    assert.match(html, />Courses<|>Degree audit</);
    assert.doesNotMatch(html.match(/<nav[\s\S]*?<\/nav>/)[0], />Profile</);
    const previousSchool = renderToStaticMarkup(
      React.createElement(Navbar, {
        role: "advisor",
        workspace: {
          home: "#/school-workspace",
          label: "Previous school workspace",
          links: [],
        },
      }),
    );
    assert.match(
      previousSchool,
      /class="app-identity" href="#\/school-workspace"/,
    );
  } finally {
    await server.close();
    globalThis.window = previous;
  }
});
