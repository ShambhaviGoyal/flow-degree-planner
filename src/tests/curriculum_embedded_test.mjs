import test from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";

test("embedded curriculum uses the flowsheet context without a second navigation, main landmark or program selector", async () => {
  const previousWindow = globalThis.window;
  globalThis.window = { location: { href: "http://localhost/app/#/flowsheet" } };
  const server = await createServer({ server: { middlewareMode: true, hmr: false }, appType: "custom", optimizeDeps: { noDiscovery: true, include: [] } });
  try {
    const { default: Curriculum } = await server.ssrLoadModule("/pages/curriculum/Curriculum.jsx");
    const compact = renderToStaticMarkup(React.createElement(Curriculum, { embedded: true, programId: 42, courseCode: "CSE 250" }));
    assert.doesNotMatch(compact, /<main|<nav|<select|Explore your curriculum/);
    assert.match(compact, /curriculum-embedded/);
    assert.match(compact, /current published curriculum/);
    assert.match(compact, /Loading curriculum/);
    const expanded = renderToStaticMarkup(React.createElement(Curriculum, { embedded: true, programId: 42, courseCode: "CSE 250", expanded: true }));
    assert.match(expanded, /is-expanded/);
  } finally {
    await server.close();
    globalThis.window = previousWindow;
  }
});
