import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
import {
  clampSize,
  draggedSize,
  keyStep,
  minSize,
  steppedSize,
} from "../../frontend/pages/flow-ai/flowAiWidgetSize.js";
import { createFlowAiStore } from "../../frontend/pages/flow-ai/flowAiStore.js";

const desktop = { width: 1280, height: 900 };

test("a size is kept between the smallest and the largest the screen allows", () => {
  assert.deepEqual(clampSize({ width: 100, height: 100 }, desktop), minSize);
  assert.deepEqual(clampSize({ width: 5000, height: 5000 }, desktop), {
    width: 900,
    height: 750,
  });
  assert.deepEqual(clampSize({ width: 500, height: 600 }, desktop), {
    width: 500,
    height: 600,
  });
});

test("on a small screen the panel never grows past the screen", () => {
  const small = { width: 600, height: 500 };
  assert.deepEqual(clampSize({ width: 5000, height: 5000 }, small), {
    width: 568,
    height: 350,
  });
  const tiny = { width: 300, height: 400 };
  const size = clampSize({ width: 5000, height: 5000 }, tiny);
  assert.ok(size.width <= 268 && size.height <= 250);
  assert.ok(size.width > 0 && size.height > 0);
});

test("dragging the top left corner up and left makes the panel larger, down and right smaller", () => {
  const start = { width: 400, height: 500 };
  assert.deepEqual(draggedSize(start, -100, -50, desktop), {
    width: 500,
    height: 550,
  });
  assert.deepEqual(draggedSize(start, 40, 30, desktop), {
    width: 360,
    height: 470,
  });
  assert.deepEqual(draggedSize(start, 0, 0, desktop), start);
});

test("a drag cannot make the panel smaller than the minimum or larger than the screen", () => {
  const start = { width: 400, height: 500 };
  assert.deepEqual(draggedSize(start, 900, 900, desktop), minSize);
  assert.deepEqual(draggedSize(start, -2000, -2000, desktop), {
    width: 900,
    height: 750,
  });
});

test("arrow keys: left and up enlarge, right and down shrink, other keys do nothing", () => {
  const start = { width: 400, height: 500 };
  assert.deepEqual(steppedSize(start, "ArrowLeft", desktop), {
    width: 400 + keyStep,
    height: 500,
  });
  assert.deepEqual(steppedSize(start, "ArrowUp", desktop), {
    width: 400,
    height: 500 + keyStep,
  });
  assert.deepEqual(steppedSize(start, "ArrowRight", desktop), {
    width: 400 - keyStep,
    height: 500,
  });
  assert.deepEqual(steppedSize(start, "ArrowDown", desktop), {
    width: 400,
    height: 500 - keyStep,
  });
  assert.equal(steppedSize(start, "Enter", desktop), null);
  assert.equal(steppedSize(start, "Tab", desktop), null);
  assert.deepEqual(
    steppedSize(minSize, "ArrowRight", desktop),
    minSize,
    "cannot shrink below the minimum",
  );
});

const makeStore = () =>
  createFlowAiStore(async (_, o = {}) =>
    o.method === "POST" ? { answer: "Answer" } : { csrfToken: "t" },
  );

test("the size starts as the default and is kept when the panel is closed, reopened or a new chat starts", async () => {
  const store = makeStore();
  store.setIdentity("a");
  assert.equal(store.getSnapshot().size, null);
  store.setOpen(true);
  store.setSize({ width: 500, height: 600 });
  store.setOpen(false);
  store.setOpen(true);
  assert.deepEqual(store.getSnapshot().size, { width: 500, height: 600 });
  await store.send("Hello?");
  store.reset();
  assert.deepEqual(store.getSnapshot().size, { width: 500, height: 600 });
});

test("resetting the size goes back to the default", () => {
  const store = makeStore();
  store.setSize({ width: 500, height: 600 });
  store.resetSize();
  assert.equal(store.getSnapshot().size, null);
});

test("logging out or switching account clears the size", () => {
  const store = makeStore();
  store.setIdentity("a");
  store.setSize({ width: 500, height: 600 });
  store.setIdentity("b");
  assert.equal(store.getSnapshot().size, null);
  store.setSize({ width: 450, height: 500 });
  store.clear();
  assert.equal(store.getSnapshot().size, null);
});

const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(async () => vite.close());
const { default: FlowAiWidget } = await vite.ssrLoadModule(
  "/pages/flow-ai/FlowAiWidget.jsx",
);
const { FlowAiContext } = await vite.ssrLoadModule(
  "/pages/flow-ai/FlowAiChat.jsx",
);
const render = (patch) => {
  const state = {
    messages: [{ id: 0, role: "assistant", text: "Hi!" }],
    draft: "",
    waiting: false,
    open: true,
    validation: "",
    size: null,
    ...patch,
  };
  const store = { subscribe: () => () => {}, getSnapshot: () => state };
  return renderToStaticMarkup(
    React.createElement(
      FlowAiContext.Provider,
      { value: store },
      React.createElement(FlowAiWidget),
    ),
  );
};

test("the open panel has a labelled resize handle and no custom size by default", () => {
  const html = render({});
  assert.match(html, /class="flow-ai-resize"/);
  assert.match(html, /aria-label="Resize chat window"/);
  assert.match(html, /Double-click to reset/);
  assert.doesNotMatch(html, /is-resized/);
  assert.doesNotMatch(html, /--flow-ai-w/);
});

test("a chosen size is applied to the panel", () => {
  const html = render({ size: { width: 520, height: 640 } });
  assert.match(html, /flow-ai-widget-panel is-resized/);
  assert.match(html, /--flow-ai-w:520px/);
  assert.match(html, /--flow-ai-h:640px/);
});

test("a closed panel has no handle", () => {
  const html = render({ open: false, size: { width: 520, height: 640 } });
  assert.doesNotMatch(html, /flow-ai-resize/);
});

test("the compact launcher retains the accessible open and close action names", () => {
  for (const open of [false, true]) {
    const html = render({ open });
    assert.match(
      html,
      new RegExp(`aria-label="${open ? "Close" : "Ask"} Flow AI"`),
    );
    assert.match(
      html,
      /class="flow-ai-launcher-symbol" aria-hidden="true">\?<\/span>/,
    );
    assert.match(html, /class="flow-ai-launcher-text" aria-hidden="true"/);
    assert.match(html, new RegExp(`aria-expanded="${open}"`));
  }
});
