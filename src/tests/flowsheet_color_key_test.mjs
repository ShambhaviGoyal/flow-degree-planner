import test from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { transformWithEsbuild } from "vite";
import { readFile } from "node:fs/promises";
const filename = new URL(
  "../frontend/pages/student-flowsheet/FlowsheetColorKey.jsx",
  import.meta.url,
);
const source = (await readFile(filename, "utf8"))
  .replace('import "./flowsheet-status.css";', "")
  .replace('import "./flowsheet-color-key.css";', "")
  .replace(
    'from "react"',
    `from ${JSON.stringify(import.meta.resolve("react"))}`,
  );
const { code } = await transformWithEsbuild(source, filename.pathname, {
  jsx: "transform",
});
const { default: Key } = await import(
  `data:text/javascript;base64,${Buffer.from(code).toString("base64")}`
);
const html = renderToStaticMarkup(React.createElement(Key));
test("one named key and five explanatory groups", () => {
  assert.equal((html.match(/<h2/g) || []).length, 1);
  assert.match(html, /aria-labelledby="flow-color-key-title"/);
  assert.equal((html.match(/<li>/g) || []).length, 5);
  for (const label of [
    "Completed",
    "In progress / Enrolled",
    "Planned in Flow (not registered)",
    "Unmet requirement / No credit earned",
    "Not verified",
  ])
    assert.ok(html.includes(label));
});
test("decorative symbols are hidden and swatches use existing status classes", () => {
  assert.equal((html.match(/aria-hidden="true"/g) || []).length, 5);
  for (const group of [
    "completed",
    "in-progress",
    "planned",
    "missing",
    "required",
  ])
    assert.ok(html.includes(`flow-visual-key--${group}`));
});
test("key renders without any course data", () =>
  assert.equal(renderToStaticMarkup(React.createElement(Key)), html));

test("key loads the shared course status palette directly", async () => {
  const component = await readFile(filename, "utf8");
  assert.ok(component.includes('import "./flowsheet-status.css";'));
  assert.ok(!component.includes("schoolRuntime"));
});
