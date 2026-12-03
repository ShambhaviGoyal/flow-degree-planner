// Helpers for the to-do planner. The server limits every request to the logged-in user.
export const todosEndpoint = "controllers/todos/todos.php";

const dayMs = 24 * 60 * 60 * 1000;
const dayNumber = (date) => Date.parse(`${date}T00:00:00Z`) / dayMs;

// "Wed, Nov 18, 2026" for a plain calendar date; no time zone shifts it.
export function dueText(date) {
  if (!date || Number.isNaN(dayNumber(date))) return "No due date";
  return (
    "Due " +
    new Intl.DateTimeFormat("en-US", {
      timeZone: "UTC",
      weekday: "short",
      month: "short",
      day: "numeric",
      year: "numeric",
    }).format(new Date(`${date}T00:00:00Z`))
  );
}

// "done", "overdue", "today", "soon" (tomorrow), "later" or "none", using the server's Eastern "today".
export function dueState(todo, today) {
  if (todo.done) return "done";
  if (!todo.dueDate || Number.isNaN(dayNumber(todo.dueDate))) return "none";
  const days = dayNumber(todo.dueDate) - dayNumber(today);
  if (days < 0) return "overdue";
  if (days === 0) return "today";
  return days === 1 ? "soon" : "later";
}

export const stateLabel = {
  done: "Done",
  overdue: "Overdue",
  today: "Due today",
  soon: "Due tomorrow",
  later: "",
  none: "",
};

export const openTodos = (list) => list.filter((t) => !t.done);
export const doneTodos = (list) => list.filter((t) => t.done);

export function loadTodos(requestApi, signal) {
  return requestApi(todosEndpoint, { signal });
}

function change(requestApi, csrfToken, fields) {
  if (!csrfToken)
    return Promise.reject(new Error("Reload the page and try again."));
  return requestApi(todosEndpoint, {
    method: "POST",
    headers: { "X-CSRF-Token": csrfToken },
    fields,
  });
}

const taskFields = ({ title, notes, dueDate }) => ({
  title,
  notes: notes || "",
  dueDate: dueDate || "",
});

export const createTask = (requestApi, csrf, task) =>
  change(requestApi, csrf, { action: "create", ...taskFields(task) });
export const updateTask = (requestApi, csrf, id, task) =>
  change(requestApi, csrf, {
    action: "update",
    todoId: id,
    ...taskFields(task),
  });
export const setTaskDone = (requestApi, csrf, id, done) =>
  change(requestApi, csrf, { action: done ? "done" : "reopen", todoId: id });
export const deleteTask = (requestApi, csrf, id) =>
  change(requestApi, csrf, { action: "delete", todoId: id });
export const assignTask = (requestApi, csrf, studentId, task) =>
  change(requestApi, csrf, {
    action: "assign",
    studentId,
    ...taskFields(task),
  });
export const removeAssignedTask = (requestApi, csrf, id) =>
  change(requestApi, csrf, { action: "remove", todoId: id });
