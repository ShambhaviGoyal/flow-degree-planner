import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";

const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(async () => vite.close());
const {
  default: FlowAiChat,
  FlowAiContext,
  suggestedQuestions,
} = await vite.ssrLoadModule("/pages/flow-ai/FlowAiChat.jsx");

const welcome = { id: 0, role: "assistant", text: "Hi!" };
const render = (messages, calls = [], waiting = false) => {
  const state = {
    messages,
    draft: "",
    waiting,
    open: true,
    validation: "",
  };
  const store = {
    subscribe: () => () => {},
    getSnapshot: () => state,
    send: () => calls.push("send"),
    reset: () => calls.push("reset"),
  };
  return renderToStaticMarkup(
    React.createElement(
      FlowAiContext.Provider,
      { value: store },
      React.createElement(FlowAiChat),
    ),
  );
};

test("a chat with only the greeting has no New chat button", () => {
  assert.doesNotMatch(render([welcome]), /New chat/);
});

test("once there is a conversation the New chat button is offered", () => {
  const html = render([
    welcome,
    { id: 1, role: "user", text: "What next?" },
    { id: 2, role: "assistant", text: "Take MGA 301." },
  ]);
  assert.match(
    html,
    /<button type="button" class="flow-ai-new-chat">New chat<\/button>/,
  );
  assert.match(html, /Flow AI can make mistakes/);
});

test("a chat that only has a failed question can also start over", () => {
  const html = render([
    welcome,
    { id: 1, role: "user", text: "What next?" },
    { id: 2, role: "error", text: "Flow AI is busy right now." },
  ]);
  assert.match(html, /New chat/);
});

const answered = [
  welcome,
  { id: 1, role: "user", text: "What next?" },
  { id: 2, role: "assistant", text: "Take MGA 301." },
];

test("a new chat offers four suggested questions, including the to-do one", () => {
  const html = render([welcome]);
  assert.equal(suggestedQuestions.length, 4);
  assert.match(html, /aria-label="Suggested questions"/);
  for (const question of suggestedQuestions) assert.ok(html.includes(question));
  assert.match(html, /What do I need to do this week\?/);
  assert.match(html, /What should I take next semester\?/);
});

test("the suggestions are gone once the first question has been answered", () => {
  assert.doesNotMatch(render(answered), /Suggested questions/);
  assert.doesNotMatch(render(answered), /What do I need to do this week/);
});

test("the suggestions are hidden while the first question is being answered", () => {
  const sent = [welcome, { id: 1, role: "user", text: "What next?" }];
  assert.doesNotMatch(render(sent, [], true), /Suggested questions/);
});

test("a first question that failed brings the suggestions back for a retry", () => {
  const failed = [
    welcome,
    { id: 1, role: "user", text: "What next?" },
    { id: 2, role: "error", text: "Flow AI is busy right now." },
  ];
  assert.match(render(failed), /Suggested questions/);
});

test("the suggestion buttons are plain buttons that are not disabled", () => {
  const html = render([welcome]);
  const buttons = html.match(/<button type="button">[^<]*\?<\/button>/g) || [];
  assert.equal(buttons.length, 4);
});
