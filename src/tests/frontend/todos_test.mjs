import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
import {
  assignTask,
  createTask,
  deleteTask,
  doneTodos,
  dueState,
  dueText,
  loadTodos,
  openTodos,
  removeAssignedTask,
  setTaskDone,
  todosEndpoint,
  updateTask,
} from "../../frontend/lib/todos.js";
import { routeAccess } from "../../frontend/lib/routeAccess.js";

globalThis.window = {
  location: { href: "http://localhost:5173/", hash: "#/home" },
};
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(async () => vite.close());
const { TaskItem, TaskForm } = await vite.ssrLoadModule(
  "/pages/planner/Planner.jsx",
);

const today = "2026-11-12";
const task = (extra = {}) => ({
  id: 1,
  title: "Meet registrar",
  notes: "",
  dueDate: "2026-11-20",
  done: false,
  fromAdvisor: false,
  ...extra,
});
const render = (props) =>
  renderToStaticMarkup(
    React.createElement(TaskItem, {
      task: task(),
      today,
      busy: false,
      onToggle() {},
      onEdit() {},
      onDelete() {},
      ...props,
    }),
  );

test("due dates read as plain calendar dates and a missing date says so", () => {
  assert.equal(dueText("2026-11-18"), "Due Wed, Nov 18, 2026");
  assert.equal(dueText("2026-01-01"), "Due Thu, Jan 1, 2026");
  assert.equal(dueText(null), "No due date");
  assert.equal(dueText("garbage"), "No due date");
});

test("a task is overdue, due today, due tomorrow, later, undated or done", () => {
  assert.equal(dueState(task({ dueDate: "2026-11-11" }), today), "overdue");
  assert.equal(dueState(task({ dueDate: "2026-11-12" }), today), "today");
  assert.equal(dueState(task({ dueDate: "2026-11-13" }), today), "soon");
  assert.equal(dueState(task({ dueDate: "2026-11-14" }), today), "later");
  assert.equal(dueState(task({ dueDate: null }), today), "none");
  assert.equal(dueState(task({ dueDate: "bad" }), today), "none");
  assert.equal(
    dueState(task({ dueDate: "2026-11-01", done: true }), today),
    "done",
  );
  assert.equal(
    dueState(task({ dueDate: "2026-12-31" }), "2026-12-31"),
    "today",
  );
  assert.equal(dueState(task({ dueDate: "2027-01-01" }), "2026-12-31"), "soon");
});

test("open and done tasks are split without changing order", () => {
  const list = [task({ id: 1 }), task({ id: 2, done: true }), task({ id: 3 })];
  assert.deepEqual(
    openTodos(list).map((t) => t.id),
    [1, 3],
  );
  assert.deepEqual(
    doneTodos(list).map((t) => t.id),
    [2],
  );
});

test("each request goes to the to-do endpoint with the CSRF token and the right action", async () => {
  const calls = [];
  const api = async (path, options) => {
    calls.push([path, options]);
    return { success: true };
  };
  await loadTodos(api);
  await createTask(api, "tok", {
    title: "A",
    notes: "n",
    dueDate: "2026-11-20",
  });
  await updateTask(api, "tok", 5, { title: "B" });
  await setTaskDone(api, "tok", 5, true);
  await setTaskDone(api, "tok", 5, false);
  await deleteTask(api, "tok", 5);
  await assignTask(api, "tok", "9", { title: "C", dueDate: "2026-11-21" });
  await removeAssignedTask(api, "tok", 7);
  assert.ok(calls.every(([path]) => path === todosEndpoint));
  assert.equal(calls[0][1].method, undefined);
  assert.deepEqual(
    calls
      .slice(1)
      .map(([, o]) => [o.method, o.headers["X-CSRF-Token"], o.fields.action]),
    [
      ["POST", "tok", "create"],
      ["POST", "tok", "update"],
      ["POST", "tok", "done"],
      ["POST", "tok", "reopen"],
      ["POST", "tok", "delete"],
      ["POST", "tok", "assign"],
      ["POST", "tok", "remove"],
    ],
  );
  assert.deepEqual(calls[1][1].fields, {
    action: "create",
    title: "A",
    notes: "n",
    dueDate: "2026-11-20",
  });
  assert.deepEqual(calls[2][1].fields, {
    action: "update",
    todoId: 5,
    title: "B",
    notes: "",
    dueDate: "",
  });
  assert.equal(calls[6][1].fields.studentId, "9");
});

test("a change without a CSRF token is refused before anything is sent", async () => {
  let sent = false;
  const api = async () => {
    sent = true;
  };
  await assert.rejects(createTask(api, "", { title: "A" }), /Reload the page/);
  await assert.rejects(setTaskDone(api, "", 1, true), /Reload the page/);
  assert.equal(sent, false);
});

test("a student's own task can be finished, edited and deleted", () => {
  const html = render();
  assert.match(html, /Mark done: Meet registrar/);
  assert.match(html, /Edit: Meet registrar/);
  assert.match(html, /Delete: Meet registrar/);
  assert.doesNotMatch(html, /From your advisor/);
});

test("a task from the advisor can only be marked done, and says who it is from", () => {
  const html = render({ task: task({ fromAdvisor: true }) });
  assert.match(html, /From your advisor/);
  assert.match(html, /Mark done: Meet registrar/);
  assert.doesNotMatch(html, /Edit: /);
  assert.doesNotMatch(html, /Delete: /);
});

test("a finished task offers Reopen and is marked Done", () => {
  const html = render({ task: task({ done: true }) });
  assert.match(html, /Reopen: Meet registrar/);
  assert.match(html, />Done</);
});

test("overdue, today and tomorrow tasks get a label", () => {
  assert.match(render({ task: task({ dueDate: "2026-11-01" }) }), />Overdue</);
  assert.match(render({ task: task({ dueDate: today }) }), />Due today</);
  assert.match(
    render({ task: task({ dueDate: "2026-11-13" }) }),
    />Due tomorrow</,
  );
  assert.doesNotMatch(render(), /planner-state/);
});

test("text from other people is escaped and cannot become HTML", () => {
  const html = render({
    task: task({
      title: '<img src=x onerror="alert(1)">',
      notes: "<script>alert(2)</script>",
    }),
  });
  assert.doesNotMatch(html, /<img/);
  assert.doesNotMatch(html, /<script/);
  assert.match(html, /&lt;img/);
});

test("a task with no notes shows no empty notes paragraph", () => {
  assert.doesNotMatch(render(), /planner-notes/);
  assert.match(render({ task: task({ notes: "Bring forms" }) }), /Bring forms/);
});

test("buttons are disabled while a change is being saved", () => {
  assert.equal((render({ busy: true }).match(/disabled/g) || []).length, 3);
  assert.equal((render({ busy: false }).match(/disabled/g) || []).length, 0);
});

test("the task form limits the title and notes, and the due date cannot be in the past", () => {
  const html = renderToStaticMarkup(
    React.createElement(TaskForm, {
      today,
      submitLabel: "Add task",
      busy: false,
      onSubmit() {},
    }),
  );
  assert.match(html, /data-flow-limit="150"/);
  assert.match(html, /data-flow-limit="1000"/);
  assert.match(html, /type="date"/);
  assert.match(html, /min="2026-11-12"/);
  assert.match(html, />Add task</);
});

test("the planner page is open to students and advisors only", () => {
  const ready = (role) => ({ routeVersion: 0, status: "ready", role });
  assert.equal(routeAccess("planner", ready("student"), 0), "allowed");
  assert.equal(routeAccess("planner", ready("advisor"), 0), "allowed");
  assert.equal(routeAccess("planner", ready("admin"), 0), "denied");
  assert.equal(routeAccess("planner", ready("guest"), 0), "denied");
  assert.equal(
    routeAccess("planner", { routeVersion: -1, status: "checking" }, 0),
    "checking",
  );
});
