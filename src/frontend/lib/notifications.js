// Helpers for the notification bell and page. The server limits every request to the logged-in user.
export const notificationsEndpoint =
  "controllers/notifications/notifications.php";
// Fired after the page changes a notification, so the bell updates at once.
export const notificationsChanged = "flow:notifications-changed";

export const badgeText = (count) => (count > 99 ? "99+" : String(count));

export const bellLabel = (count) =>
  count > 0 ? `Notifications, ${count} unread` : "Notifications";

// Only links inside the app are used, even if the server ever sent something else.
export function safeLink(link) {
  return typeof link === "string" && /^#\/[A-Za-z0-9/_?=&.-]{1,190}$/.test(link)
    ? link
    : null;
}

export function timeAgo(iso, now = new Date()) {
  const then = new Date(iso);
  if (Number.isNaN(then.getTime())) return "";
  const seconds = Math.floor((now - then) / 1000);
  if (seconds < 60) return "Just now";
  const minutes = Math.floor(seconds / 60);
  if (minutes < 60) return `${minutes} min ago`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours} ${hours === 1 ? "hour" : "hours"} ago`;
  const days = Math.floor(hours / 24);
  if (days < 7) return `${days} ${days === 1 ? "day" : "days"} ago`;
  return new Intl.DateTimeFormat("en-US", {
    timeZone: "America/New_York",
    month: "short",
    day: "numeric",
  }).format(then);
}

export const fullDate = (iso) =>
  new Intl.DateTimeFormat("en-US", {
    timeZone: "America/New_York",
    dateStyle: "medium",
    timeStyle: "short",
  }).format(new Date(iso)) + " ET";

export const unreadIn = (list) => list.filter((n) => !n.read).length;
export const withRead = (list, id) =>
  list.map((n) => (n.id === id ? { ...n, read: true } : n));
export const withoutNotification = (list, id) =>
  list.filter((n) => n.id !== id);
export const allRead = (list) => list.map((n) => ({ ...n, read: true }));

export function loadUnreadCount(requestApi, signal) {
  return requestApi(`${notificationsEndpoint}?count=1`, { signal });
}

export function loadNotifications(requestApi, signal) {
  return requestApi(notificationsEndpoint, { signal });
}

function change(requestApi, csrfToken, fields) {
  if (!csrfToken)
    return Promise.reject(new Error("Reload the page and try again."));
  return requestApi(notificationsEndpoint, {
    method: "POST",
    headers: { "X-CSRF-Token": csrfToken },
    fields,
  });
}

export const markRead = (requestApi, csrfToken, id) =>
  change(requestApi, csrfToken, { action: "mark-read", notificationId: id });

export const dismissNotification = (requestApi, csrfToken, id) =>
  change(requestApi, csrfToken, { action: "dismiss", notificationId: id });

export const markAllRead = (requestApi, csrfToken) =>
  change(requestApi, csrfToken, { action: "mark-all-read" });
