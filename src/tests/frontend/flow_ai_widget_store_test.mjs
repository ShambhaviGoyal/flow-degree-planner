import test from "node:test";
import assert from "node:assert/strict";
import { createFlowAiStore } from "../../frontend/pages/flow-ai/flowAiStore.js";
const deferred = () => {
  let resolve;
  const promise = new Promise((r) => (resolve = r));
  return { promise, resolve };
};
test("transcript/draft survive panel changes; a follow-up carries the earlier answered messages", async () => {
  const calls = [];
  const store = createFlowAiStore(async (_, o = {}) => {
    calls.push(o);
    return o.method === "POST" ? { answer: "Answer" } : { csrfToken: "token" };
  });
  store.setIdentity("student-a");
  store.setOpen(true);
  store.setDraft(" First? ");
  await store.send();
  store.setDraft("unsent");
  store.setOpen(false);
  store.setOpen(true);
  assert.equal(store.getSnapshot().draft, "unsent");
  await store.send("Second?");
  const posts = calls.filter((c) => c.method === "POST").map((c) => c.fields);
  assert.deepEqual(posts[0], { question: "First?" });
  assert.equal(posts[1].question, "Second?");
  assert.deepEqual(JSON.parse(posts[1].history), [
    { role: "user", content: "First?" },
    { role: "assistant", content: "Answer" },
  ]);
  assert.equal(store.getSnapshot().messages.length, 5);
});
test("a synchronous lock prevents duplicate sends and closing does not abort", async () => {
  const wait = deferred();
  let posts = 0,
    signal;
  const store = createFlowAiStore(async (_, o = {}) => {
    if (o.method !== "POST") return { csrfToken: "t" };
    posts++;
    signal = o.signal;
    return wait.promise;
  });
  store.setIdentity("a");
  store.setDraft("Question");
  const pending = store.send();
  await store.send("Duplicate");
  await new Promise((r) => setImmediate(r));
  store.setOpen(false);
  assert.equal(posts, 1);
  assert.equal(signal.aborted, false);
  store.setIdentity("a");
  wait.resolve({ answer: "Done" });
  await pending;
  assert.equal(store.getSnapshot().messages.at(-1).text, "Done");
});
test("account change and logout abort and ignore even an uncancellable old response", async () => {
  const wait = deferred();
  let signal;
  const store = createFlowAiStore(async (_, o = {}) => {
    if (o.method !== "POST") return { csrfToken: "t" };
    signal = o.signal;
    return wait.promise;
  });
  store.setIdentity("a");
  const pending = store.send("Private question");
  await new Promise((r) => setImmediate(r));
  store.setIdentity("b");
  assert.equal(signal.aborted, true);
  store.setDraft("new account");
  wait.resolve({ answer: "Old answer" });
  await pending;
  assert.equal(store.getSnapshot().messages.length, 1);
  assert.equal(store.getSnapshot().draft, "new account");
  store.clear();
  assert.equal(store.getSnapshot().draft, "");
  assert.equal(store.getSnapshot().waiting, false);
});
test("invalid input makes no request; failures release lock and keep a visible error", async () => {
  let calls = 0;
  const store = createFlowAiStore(async (_, o = {}) => {
    calls++;
    if (o.method !== "POST") return { csrfToken: "t" };
    throw new Error("Unavailable");
  });
  store.setIdentity("a");
  await store.send(" ");
  await store.send("x".repeat(501));
  assert.equal(calls, 0);
  await store.send("Valid");
  assert.equal(store.getSnapshot().waiting, false);
  assert.equal(store.getSnapshot().messages.at(-1).role, "error");
  store.setDraft("retry");
  store.setOpen(false);
  assert.equal(store.getSnapshot().draft, "retry");
});

const answering = (posts) =>
  createFlowAiStore(async (_, o = {}) => {
    if (o.method !== "POST") return { csrfToken: "t" };
    posts.push(o);
    return { answer: "Answer " + posts.length };
  });
const sentHistory = (post) =>
  post.fields.history ? JSON.parse(post.fields.history) : [];

test("a question that failed is not sent as history with the next question", async () => {
  const posts = [];
  let fail = true;
  const store = createFlowAiStore(async (_, o = {}) => {
    if (o.method !== "POST") return { csrfToken: "t" };
    posts.push(o);
    if (fail) throw new Error("Unavailable");
    return { answer: "Fine" };
  });
  store.setIdentity("a");
  await store.send("Failed one");
  fail = false;
  await store.send("Second");
  assert.equal(sentHistory(posts[1]).length, 0);
  await store.send("Third");
  assert.deepEqual(
    sentHistory(posts[2]).map((m) => m.content),
    ["Second", "Fine"],
  );
});

test("a long chat sends only the last 6 messages", async () => {
  const posts = [];
  const store = answering(posts);
  store.setIdentity("a");
  for (let i = 1; i <= 6; i++) await store.send("Q" + i);
  assert.equal(store.getSnapshot().messages.length, 13);
  assert.deepEqual(
    sentHistory(posts[5]).map((m) => m.content),
    ["Q3", "Answer 3", "Q4", "Answer 4", "Q5", "Answer 5"],
  );
});

test("a new chat forgets the earlier messages but keeps the account and the open panel", async () => {
  const posts = [];
  const store = answering(posts);
  store.setIdentity("a");
  store.setOpen(true);
  await store.send("Before");
  store.setDraft("half typed");
  store.reset();
  const state = store.getSnapshot();
  assert.equal(state.messages.length, 1);
  assert.equal(state.draft, "");
  assert.equal(state.open, true);
  assert.equal(state.waiting, false);
  await store.send("After");
  assert.equal(sentHistory(posts[1]).length, 0);
  assert.equal(store.getSnapshot().messages.length, 3);
});

test("a new chat while waiting ignores the old answer even if it arrives during the next question", async () => {
  const oldWait = deferred();
  const newWait = deferred();
  const posts = [];
  let oldSignal;
  const store = createFlowAiStore(async (_, o = {}) => {
    if (o.method !== "POST") return { csrfToken: "t" };
    posts.push(o);
    if (posts.length === 1) {
      oldSignal = o.signal;
      return oldWait.promise;
    }
    return newWait.promise;
  });
  store.setIdentity("a");
  const oldSend = store.send("Old question");
  await new Promise((r) => setImmediate(r));
  store.reset();
  assert.equal(oldSignal.aborted, true);
  assert.equal(store.getSnapshot().waiting, false);
  const newSend = store.send("New question");
  await new Promise((r) => setImmediate(r));
  oldWait.resolve({ answer: "Old answer" });
  await oldSend;
  assert.equal(store.getSnapshot().waiting, true);
  assert.deepEqual(
    store.getSnapshot().messages.map((m) => m.text),
    [store.getSnapshot().messages[0].text, "New question"],
  );
  newWait.resolve({ answer: "Fresh" });
  await newSend;
  assert.equal(store.getSnapshot().waiting, false);
  assert.deepEqual(
    store
      .getSnapshot()
      .messages.slice(1)
      .map((m) => m.text),
    ["New question", "Fresh"],
  );
  assert.equal(sentHistory(posts[1]).length, 0);
});

test("switching account or logging out leaves no earlier messages to send", async () => {
  const posts = [];
  const store = answering(posts);
  store.setIdentity("a");
  await store.send("Private question");
  store.setIdentity("b");
  await store.send("Other student");
  store.clear();
  store.setIdentity("b");
  await store.send("After logout");
  assert.equal(sentHistory(posts[1]).length, 0);
  assert.equal(sentHistory(posts[2]).length, 0);
});
