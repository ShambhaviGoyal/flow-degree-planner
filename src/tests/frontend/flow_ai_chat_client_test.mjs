import test from "node:test";
import assert from "node:assert/strict";
import {
  createFlowAiClient,
  flowAiHistory,
  flowAiHistoryLimit,
  friendlyFlowAiError,
} from "../../frontend/pages/flow-ai/flowAiChat.js";

const apiError = (message, status) =>
  Object.assign(new Error(message), { status });

test("the first question loads a token, then posts the question with it", async () => {
  const calls = [];
  const client = createFlowAiClient(async (path, options = {}) => {
    calls.push({ path, ...options });
    return options.method === "POST"
      ? { success: true, answer: "Take MGA 301." }
      : { success: true, csrfToken: "tok-1" };
  });
  assert.equal(await client.ask("What next?"), "Take MGA 301.");
  assert.equal(calls.length, 2);
  assert.equal(calls[0].method, undefined);
  assert.equal(calls[1].method, "POST");
  assert.equal(calls[1].headers["X-CSRF-Token"], "tok-1");
  assert.deepEqual(calls[1].fields, { question: "What next?" });
  assert.equal(calls[1].path, "controllers/flow-ai/chat.php");
});

test("the token is reused for later questions", async () => {
  let tokenLoads = 0;
  const client = createFlowAiClient(async (path, options = {}) => {
    if (options.method !== "POST") {
      tokenLoads++;
      return { csrfToken: "t" };
    }
    return { answer: "ok" };
  });
  await client.ask("one");
  await client.ask("two");
  assert.equal(tokenLoads, 1);
});

test("an expired token is refreshed once and the question is retried", async () => {
  let posts = 0;
  let tokenLoads = 0;
  const client = createFlowAiClient(async (path, options = {}) => {
    if (options.method !== "POST") {
      tokenLoads++;
      return { csrfToken: "fresh-" + tokenLoads };
    }
    posts++;
    if (options.headers["X-CSRF-Token"] === "fresh-1") {
      throw apiError("Reload the page and try again.", 403);
    }
    return { answer: "worked" };
  });
  assert.equal(await client.ask("hi"), "worked");
  assert.equal(posts, 2);
  assert.equal(tokenLoads, 2);
});

test("other errors are passed through without a retry", async () => {
  let posts = 0;
  const client = createFlowAiClient(async (path, options = {}) => {
    if (options.method !== "POST") return { csrfToken: "t" };
    posts++;
    throw apiError("Student access required.", 403);
  });
  await assert.rejects(client.ask("hi"), /Student access required/);
  assert.equal(posts, 1);
});

test("a missing token or an empty answer is an error", async () => {
  await assert.rejects(
    createFlowAiClient(async () => ({ success: true })).ask("hi"),
    /could not start/,
  );
  const empty = createFlowAiClient(async (path, options = {}) =>
    options.method === "POST" ? { answer: "   " } : { csrfToken: "t" },
  );
  await assert.rejects(empty.ask("hi"), /empty answer/);
});

test("friendly messages: login prompt, server text, and a fallback", () => {
  assert.match(
    friendlyFlowAiError(apiError("Authentication required.", 401)),
    /log in/,
  );
  assert.equal(
    friendlyFlowAiError(
      apiError("Flow AI is busy right now. Please try again in a minute.", 429),
    ),
    "Flow AI is busy right now. Please try again in a minute.",
  );
  assert.match(friendlyFlowAiError(undefined), /could not answer/);
});

test("earlier messages are sent as a JSON list only when there are some", async () => {
  const posts = [];
  const client = createFlowAiClient(async (path, options = {}) => {
    if (options.method !== "POST") return { csrfToken: "t" };
    posts.push(options.fields);
    return { answer: "ok" };
  });
  const history = [
    { role: "user", content: "What next?" },
    { role: "assistant", content: "1. MGA 301" },
  ];
  await client.ask("One?");
  await client.ask("Two?", undefined, []);
  await client.ask("Three?", undefined, history);
  assert.deepEqual(posts[0], { question: "One?" });
  assert.deepEqual(posts[1], { question: "Two?" });
  assert.deepEqual(Object.keys(posts[2]), ["question", "history"]);
  assert.deepEqual(JSON.parse(posts[2].history), history);
});

test("a retry after an expired token still sends the earlier messages", async () => {
  const posts = [];
  const client = createFlowAiClient(async (path, options = {}) => {
    if (options.method !== "POST") return { csrfToken: "t" + posts.length };
    posts.push(options.fields);
    if (posts.length === 1)
      throw apiError("Reload the page and try again.", 403);
    return { answer: "ok" };
  });
  const history = [
    { role: "user", content: "a" },
    { role: "assistant", content: "b" },
  ];
  await client.ask("c", undefined, history);
  assert.equal(posts.length, 2);
  assert.equal(posts[1].history, JSON.stringify(history));
});

const say = (id, role, text) => ({ id, role, text });
const welcome = say(0, "assistant", "Hi!");

test("history is the answered questions, oldest first, without the greeting", () => {
  assert.deepEqual(flowAiHistory([]), []);
  assert.deepEqual(flowAiHistory([welcome]), []);
  assert.deepEqual(
    flowAiHistory([
      welcome,
      say(1, "user", "Q1"),
      say(2, "assistant", "A1"),
      say(3, "user", "Q2"),
      say(4, "assistant", "A2"),
    ]),
    [
      { role: "user", content: "Q1" },
      { role: "assistant", content: "A1" },
      { role: "user", content: "Q2" },
      { role: "assistant", content: "A2" },
    ],
  );
});

test("failed and unanswered questions are not part of the history", () => {
  assert.deepEqual(
    flowAiHistory([
      welcome,
      say(1, "user", "Failed"),
      say(2, "error", "Flow AI is busy right now."),
      say(3, "user", "Q2"),
      say(4, "assistant", "A2"),
      say(5, "user", "Still waiting"),
    ]),
    [
      { role: "user", content: "Q2" },
      { role: "assistant", content: "A2" },
    ],
  );
});

test("only the last 6 messages are sent, never a half pair", () => {
  const messages = [welcome];
  for (let i = 1; i <= 5; i++) {
    messages.push(
      say(i * 2 - 1, "user", "Q" + i),
      say(i * 2, "assistant", "A" + i),
    );
  }
  const history = flowAiHistory(messages);
  assert.equal(flowAiHistoryLimit, 6);
  assert.equal(history.length, 6);
  assert.deepEqual(history[0], { role: "user", content: "Q3" });
  assert.deepEqual(history.at(-1), { role: "assistant", content: "A5" });
});
