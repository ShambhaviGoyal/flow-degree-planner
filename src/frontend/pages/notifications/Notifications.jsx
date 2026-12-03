import React, { useEffect, useRef, useState } from "react";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";
import {
  allRead,
  dismissNotification,
  fullDate,
  loadNotifications,
  markAllRead,
  markRead,
  notificationsChanged,
  safeLink,
  timeAgo,
  unreadIn,
  withRead,
  withoutNotification,
} from "../../lib/notifications.js";

// One notification. Text is shown as plain text, and only links inside the app are used.
export function NotificationItem({ item, onOpen, onRead, onDismiss, now }) {
  const link = safeLink(item.link);
  return (
    <li className={"notification-item" + (item.read ? "" : " unread")}>
      <span className="notification-dot" aria-hidden="true" />
      <div className="notification-content">
        <p className="notification-title">
          {item.title}
          {!item.read && <span className="visually-hidden"> (unread)</span>}
        </p>
        {item.body && <p className="notification-body">{item.body}</p>}
        <p className="notification-time">
          <time dateTime={item.createdAt} title={fullDate(item.createdAt)}>
            {timeAgo(item.createdAt, now)}
          </time>
        </p>
      </div>
      <div className="notification-buttons">
        {link && (
          <a href={link} onClick={() => onOpen(item)}>
            Open
          </a>
        )}
        {!item.read && (
          <button type="button" onClick={() => onRead(item)}>
            Mark as read
          </button>
        )}
        <button
          type="button"
          aria-label={`Dismiss: ${item.title}`}
          onClick={() => onDismiss(item)}
        >
          Dismiss
        </button>
      </div>
    </li>
  );
}

export default function Notifications() {
  const [role, setRole] = useState(null);
  const [items, setItems] = useState([]);
  const [csrf, setCsrf] = useState("");
  const [available, setAvailable] = useState(true);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [filter, setFilter] = useState("All");
  const [message, setMessage] = useState("");
  const heading = useRef(null);

  async function refresh(signal) {
    const data = await loadNotifications(requestApi, signal);
    setItems(data.notifications || []);
    setCsrf(data.csrfToken || "");
    setAvailable(data.available !== false);
    return data;
  }

  useEffect(() => {
    const controller = new AbortController();
    requestApi("controllers/auth/session.php", { signal: controller.signal })
      .then((data) => setRole(data.user.role))
      .catch(() => setRole("student"));
    refresh(controller.signal)
      .catch((e) => {
        if (e.name !== "AbortError") setError(e.message);
      })
      .finally(() => setLoading(false));
    // Pick up new notifications when the tab is used again.
    const onFocus = () => refresh().catch(() => {});
    window.addEventListener("focus", onFocus);
    window.addEventListener(notificationsChanged, onFocus);
    return () => {
      controller.abort();
      window.removeEventListener("focus", onFocus);
      window.removeEventListener(notificationsChanged, onFocus);
    };
  }, []);

  const changed = () => window.dispatchEvent(new Event(notificationsChanged));

  // Runs a change, updates the list, and tells the bell. A 404 means it is already gone.
  async function act(send, update, done) {
    if (busy) return;
    setBusy(true);
    setError("");
    try {
      await send();
      setItems(update);
      setMessage(done);
    } catch (e) {
      if (e.status === 404) {
        setItems(update);
        setMessage("That notification was already removed.");
      } else setError(e.message);
    } finally {
      setBusy(false);
      changed();
    }
  }

  const readOne = (item) =>
    act(
      () => markRead(requestApi, csrf, item.id),
      (list) => withRead(list, item.id),
      "Marked as read.",
    );
  const dismissOne = async (item) => {
    await act(
      () => dismissNotification(requestApi, csrf, item.id),
      (list) => withoutNotification(list, item.id),
      "Notification dismissed.",
    );
    heading.current?.focus();
  };
  const readAll = () =>
    act(
      () => markAllRead(requestApi, csrf),
      (list) => allRead(list),
      "All notifications marked as read.",
    );
  // Opening a notification marks it read; the link itself still navigates.
  const open = (item) => {
    if (!item.read) markRead(requestApi, csrf, item.id).then(changed, () => {});
  };

  const unread = unreadIn(items);
  const shown = filter === "Unread" ? items.filter((n) => !n.read) : items;
  const now = new Date();
  const Header =
    role === "advisor" || role === "admin" ? AdvisorHeader : StudentHeader;

  return (
    <>
      {role && (
        <Header active={role === "student" ? undefined : "#/notifications"} />
      )}
      <main
        id="main-content"
        tabIndex={-1}
        className="courses-page notifications-page"
      >
        <div className="courses-heading">
          <div>
            <h1 ref={heading} tabIndex={-1}>
              Notifications
            </h1>
            <p>Updates about your meetings and what is new for you.</p>
          </div>
          <a className="notifications-mark-all" href="#/planner">
            {role === "advisor" || role === "admin"
              ? "Student tasks"
              : "My planner"}
          </a>
          <button
            type="button"
            className="notifications-mark-all"
            disabled={busy || unread === 0}
            onClick={readAll}
          >
            Mark all as read
          </button>
        </div>
        <div
          className="notifications-filters"
          role="group"
          aria-label="Show notifications"
        >
          {[
            ["All", items.length],
            ["Unread", unread],
          ].map(([name, count]) => (
            <button
              key={name}
              type="button"
              aria-pressed={filter === name}
              className={filter === name ? "active" : ""}
              onClick={() => setFilter(name)}
            >
              {name} <span>({count})</span>
            </button>
          ))}
        </div>
        <p className="visually-hidden" role="status">
          {message}
        </p>
        {error && (
          <div className="notifications-error" role="alert">
            <p>{error}</p>
            <button
              type="button"
              onClick={() => {
                setError("");
                setLoading(true);
                refresh()
                  .catch((e) => setError(e.message))
                  .finally(() => setLoading(false));
              }}
            >
              Try again
            </button>
          </div>
        )}
        <section
          className="courses-card notifications-card"
          aria-label="Your notifications"
        >
          {loading ? (
            <p className="notifications-empty">Loading your notifications…</p>
          ) : !available ? (
            <p className="notifications-empty">
              Notifications are not available yet. Please check back soon.
            </p>
          ) : shown.length ? (
            <ul className="notifications-list">
              {shown.map((item) => (
                <NotificationItem
                  key={item.id}
                  item={item}
                  now={now}
                  onOpen={open}
                  onRead={readOne}
                  onDismiss={dismissOne}
                />
              ))}
            </ul>
          ) : (
            <div className="notifications-empty">
              <h2>
                {filter === "Unread"
                  ? "No unread notifications"
                  : "You’re all caught up"}
              </h2>
              <p>
                {filter === "Unread"
                  ? "Everything has been read."
                  : "Meeting updates and other news will appear here."}
              </p>
            </div>
          )}
        </section>
      </main>
    </>
  );
}
