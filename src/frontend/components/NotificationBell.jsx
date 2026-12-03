import React, { useEffect, useState } from "react";
import "./notification-bell.css";
import { requestApi } from "../lib/api.js";
import {
  badgeText,
  bellLabel,
  loadUnreadCount,
  notificationsChanged,
} from "../lib/notifications.js";

const refreshEveryMs = 60000;

// Bell with an unread count in the navigation bar; it links to the notifications page.
export default function NotificationBell() {
  const [count, setCount] = useState(0);
  const [hidden, setHidden] = useState(false);

  useEffect(() => {
    let live = true;
    let controller = new AbortController();
    function refresh() {
      controller.abort();
      controller = new AbortController();
      loadUnreadCount(requestApi, controller.signal)
        .then((data) => live && setCount(Number(data.unreadCount) || 0))
        .catch((error) => {
          if (error.name === "AbortError") return;
          // Not allowed to see notifications: show no bell. Other errors keep the last count.
          if (error.status === 401 || error.status === 403) setHidden(true);
        });
    }
    refresh();
    const timer = setInterval(refresh, refreshEveryMs);
    window.addEventListener("focus", refresh);
    window.addEventListener(notificationsChanged, refresh);
    return () => {
      live = false;
      clearInterval(timer);
      controller.abort();
      window.removeEventListener("focus", refresh);
      window.removeEventListener(notificationsChanged, refresh);
    };
  }, []);

  if (hidden) return null;
  const current = window.location.hash.startsWith("#/notifications");
  return (
    <a
      className="notification-bell"
      href="#/notifications"
      aria-label={bellLabel(count)}
      aria-current={current ? "page" : undefined}
    >
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
        aria-hidden="true"
      >
        <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
        <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
      </svg>
      {count > 0 && (
        <span className="notification-badge" aria-hidden="true">
          {badgeText(count)}
        </span>
      )}
    </a>
  );
}
