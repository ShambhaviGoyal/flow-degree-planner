import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";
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
  stateLabel,
  updateTask,
} from "../../lib/todos.js";

const emptyTask = { title: "", notes: "", dueDate: "" };

// Title, due date and notes. Used to add, edit and assign tasks.
export function TaskForm({
  initial = emptyTask,
  today,
  submitLabel,
  busy,
  onSubmit,
  onCancel,
  children,
}) {
  const [task, setTask] = useState(initial);
  const set = (key) => (e) => setTask({ ...task, [key]: e.target.value });
  return (
    <form
      className="planner-form"
      onSubmit={async (e) => {
        e.preventDefault();
        if (await onSubmit(task)) setTask(emptyTask);
      }}
    >
      {children}
      <label>
        Task
        <ValidatedInput
          type="text"
          value={task.title}
          maxLength={150}
          required
          onChange={set("title")}
        />
      </label>
      <label>
        Due date (optional)
        <ValidatedInput
          type="date"
          value={task.dueDate || ""}
          min={today}
          onChange={set("dueDate")}
        />
      </label>
      <label>
        Notes (optional)
        <ValidatedTextarea
          value={task.notes}
          maxLength={1000}
          rows={2}
          onChange={set("notes")}
        />
      </label>
      <div className="planner-form-buttons">
        <button type="submit" className="planner-primary" disabled={busy}>
          {submitLabel}
        </button>
        {onCancel && (
          <button type="button" onClick={onCancel} disabled={busy}>
            Cancel
          </button>
        )}
      </div>
    </form>
  );
}

// One task. Text is shown as plain text.
export function TaskItem({ task, today, busy, onToggle, onEdit, onDelete }) {
  const state = dueState(task, today);
  return (
    <li className={"planner-item " + state}>
      <div className="planner-item-main">
        <p className="planner-title">
          {task.title}
          {task.fromAdvisor && (
            <span className="planner-badge">From your advisor</span>
          )}
        </p>
        {task.notes && <p className="planner-notes">{task.notes}</p>}
        <p className="planner-due">
          {dueText(task.dueDate)}
          {stateLabel[state] && (
            <span className={"planner-state " + state}>
              {stateLabel[state]}
            </span>
          )}
        </p>
      </div>
      <div className="planner-buttons">
        <button
          type="button"
          disabled={busy}
          aria-label={`${task.done ? "Reopen" : "Mark done"}: ${task.title}`}
          onClick={() => onToggle(task)}
        >
          {task.done ? "Reopen" : "Mark done"}
        </button>
        {!task.fromAdvisor && (
          <>
            <button
              type="button"
              disabled={busy}
              aria-label={`Edit: ${task.title}`}
              onClick={() => onEdit(task)}
            >
              Edit
            </button>
            <button
              type="button"
              disabled={busy}
              aria-label={`Delete: ${task.title}`}
              onClick={() => onDelete(task)}
            >
              Delete
            </button>
          </>
        )}
      </div>
    </li>
  );
}

// Runs a change, reloads the list, and reports the result in plain words.
function usePlanner() {
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);

  async function refresh(signal) {
    const next = await loadTodos(requestApi, signal);
    setData(next);
    return next;
  }

  useEffect(() => {
    const controller = new AbortController();
    refresh(controller.signal)
      .catch((e) => {
        if (e.name !== "AbortError") setError(e.message);
      })
      .finally(() => setLoading(false));
    const onFocus = () => refresh().catch(() => {});
    window.addEventListener("focus", onFocus);
    return () => {
      controller.abort();
      window.removeEventListener("focus", onFocus);
    };
  }, []);

  async function act(send, done) {
    if (busy) return false;
    setBusy(true);
    setError("");
    setMessage("");
    try {
      await send();
      await refresh();
      setMessage(done);
      return true;
    } catch (e) {
      setError(e.message);
      if (e.status === 404) refresh().catch(() => {});
      return false;
    } finally {
      setBusy(false);
    }
  }

  return { data, error, setError, message, busy, loading, act, refresh };
}

function Status({ error, message, onRetry }) {
  return (
    <>
      <p className="visually-hidden" role="status">
        {message}
      </p>
      {error && (
        <div className="planner-error" role="alert">
          <p>{error}</p>
          {onRetry && (
            <button type="button" onClick={onRetry}>
              Try again
            </button>
          )}
        </div>
      )}
    </>
  );
}

export function StudentPlanner() {
  const p = usePlanner();
  const [editing, setEditing] = useState(null);
  const csrf = p.data?.csrfToken || "";
  const today = p.data?.today;
  const todos = p.data?.todos || [];

  const add = (task) =>
    p.act(() => createTask(requestApi, csrf, task), "Task added.");
  const save = async (task) => {
    const ok = await p.act(
      () => updateTask(requestApi, csrf, editing.id, task),
      "Task updated.",
    );
    if (ok) setEditing(null);
    return false;
  };
  const toggle = (task) =>
    p.act(
      () => setTaskDone(requestApi, csrf, task.id, !task.done),
      task.done ? "Task reopened." : "Task marked done.",
    );
  const remove = (task) =>
    p.act(() => deleteTask(requestApi, csrf, task.id), "Task deleted.");

  const list = (items) => (
    <ul className="planner-list">
      {items.map((task) =>
        editing?.id === task.id ? (
          <li key={task.id} className="planner-item">
            <TaskForm
              initial={{
                title: task.title,
                notes: task.notes,
                dueDate: task.dueDate || "",
              }}
              today={today}
              busy={p.busy}
              submitLabel="Save changes"
              onSubmit={save}
              onCancel={() => setEditing(null)}
            />
          </li>
        ) : (
          <TaskItem
            key={task.id}
            task={task}
            today={today}
            busy={p.busy}
            onToggle={toggle}
            onEdit={setEditing}
            onDelete={remove}
          />
        ),
      )}
    </ul>
  );

  return (
    <>
      <Status
        error={p.error}
        message={p.message}
        onRetry={p.data ? undefined : () => p.refresh().catch(() => {})}
      />
      {p.loading ? (
        <p className="planner-empty">Loading your planner…</p>
      ) : p.data && p.data.available === false ? (
        <p className="planner-empty">
          The planner is not available yet. Please check back soon.
        </p>
      ) : p.data ? (
        <>
          <section
            className="courses-card planner-card"
            aria-label="Add a task"
          >
            <h2>Add a task</h2>
            <TaskForm
              today={today}
              busy={p.busy}
              submitLabel="Add task"
              onSubmit={add}
            />
          </section>
          <section className="courses-card planner-card" aria-label="To do">
            <h2>To do ({openTodos(todos).length})</h2>
            {openTodos(todos).length ? (
              list(openTodos(todos))
            ) : (
              <p className="planner-empty">
                Nothing to do. Add a task above, or your advisor may assign one.
              </p>
            )}
          </section>
          {doneTodos(todos).length > 0 && (
            <section className="courses-card planner-card" aria-label="Done">
              <h2>Done ({doneTodos(todos).length})</h2>
              {list(doneTodos(todos))}
            </section>
          )}
        </>
      ) : null}
    </>
  );
}

export function AdvisorPlanner() {
  const p = usePlanner();
  const [studentId, setStudentId] = useState("");
  const csrf = p.data?.csrfToken || "";
  const today = p.data?.today;
  const students = p.data?.students || [];
  const assigned = p.data?.assigned || [];

  const assign = (task) => {
    if (!studentId) {
      p.setError("Choose a student.");
      return false;
    }
    return p.act(
      () => assignTask(requestApi, csrf, studentId, task),
      "Task assigned. Your student has been notified.",
    );
  };
  const remove = (task) =>
    p.act(() => removeAssignedTask(requestApi, csrf, task.id), "Task removed.");

  return (
    <>
      <Status
        error={p.error}
        message={p.message}
        onRetry={p.data ? undefined : () => p.refresh().catch(() => {})}
      />
      {p.loading ? (
        <p className="planner-empty">Loading…</p>
      ) : p.data && p.data.available === false ? (
        <p className="planner-empty">
          The planner is not available yet. Please check back soon.
        </p>
      ) : p.data ? (
        <>
          <section
            className="courses-card planner-card"
            aria-label="Assign a task"
          >
            <h2>Assign a task</h2>
            {students.length ? (
              <TaskForm
                today={today}
                busy={p.busy}
                submitLabel="Assign task"
                onSubmit={assign}
              >
                <label>
                  Student
                  <select
                    value={studentId}
                    required
                    onChange={(e) => setStudentId(e.target.value)}
                  >
                    <option value="">Choose a student</option>
                    {students.map((s) => (
                      <option key={s.id} value={s.id}>
                        {s.name}
                      </option>
                    ))}
                  </select>
                </label>
              </TaskForm>
            ) : (
              <p className="planner-empty">
                Students appear here once they have requested a meeting with
                you.
              </p>
            )}
          </section>
          <section
            className="courses-card planner-card"
            aria-label="Tasks you assigned"
          >
            <h2>Tasks you assigned ({assigned.length})</h2>
            {assigned.length ? (
              <ul className="planner-list">
                {assigned.map((task) => {
                  const state = dueState(task, today);
                  return (
                    <li key={task.id} className={"planner-item " + state}>
                      <div className="planner-item-main">
                        <p className="planner-title">
                          {task.title}
                          <span className="planner-badge">
                            For {task.studentName}
                          </span>
                        </p>
                        {task.notes && (
                          <p className="planner-notes">{task.notes}</p>
                        )}
                        <p className="planner-due">
                          {dueText(task.dueDate)}
                          <span
                            className={
                              "planner-state " + (task.done ? "done" : "open")
                            }
                          >
                            {task.done ? "Done" : "Not done yet"}
                          </span>
                        </p>
                      </div>
                      <div className="planner-buttons">
                        <button
                          type="button"
                          disabled={p.busy}
                          aria-label={`Remove: ${task.title} for ${task.studentName}`}
                          onClick={() => remove(task)}
                        >
                          Remove
                        </button>
                      </div>
                    </li>
                  );
                })}
              </ul>
            ) : (
              <p className="planner-empty">You have not assigned any tasks.</p>
            )}
          </section>
        </>
      ) : null}
    </>
  );
}

export default function Planner() {
  const [role, setRole] = useState(null);
  const heading = useRef(null);

  useEffect(() => {
    const controller = new AbortController();
    requestApi("controllers/auth/session.php", { signal: controller.signal })
      .then((data) => setRole(data.user.role))
      .catch(() => setRole("student"));
    return () => controller.abort();
  }, []);

  const advisor = role === "advisor" || role === "admin";
  return (
    <>
      {role &&
        (advisor ? (
          <AdvisorHeader active="#/advisor-dashboard" />
        ) : (
          <StudentHeader active="dashboard" />
        ))}
      <main
        id="main-content"
        tabIndex={-1}
        className="courses-page planner-page"
      >
        <div className="courses-heading">
          <div>
            <h1 ref={heading} tabIndex={-1}>
              {advisor ? "Student tasks" : "My planner"}
            </h1>
            <p>
              {advisor
                ? "Assign tasks to students you advise and see who has finished."
                : "Your to-do list for the semester, including tasks from your advisor."}
            </p>
          </div>
          <a className="planner-link" href="#/notifications">
            Notifications
          </a>
        </div>
        {role && (advisor ? <AdvisorPlanner /> : <StudentPlanner />)}
      </main>
    </>
  );
}
