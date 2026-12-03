import { centralBackend, schoolRuntime } from "./schoolRuntime.js";
// Both Vite's development proxy and Aptitude use this same sibling backend path.
const backendBase = new URL("../backend/", window.location.href);
export async function requestApi(
  path,
  { method = "GET", fields, json, formData, headers = {}, signal } = {},
) {
  const body =
    formData ??
    (json === undefined
      ? fields
        ? new URLSearchParams(fields)
        : undefined
      : JSON.stringify(json));
  const response = await fetch(
    new URL(
      path,
      path.startsWith("controllers/partner-auth/")
        ? centralBackend
        : backendBase,
    ),
    {
      method,
      body,
      headers:
        formData || json === undefined
          ? headers
          : { ...headers, "Content-Type": "application/json" },
      signal,
      credentials: "same-origin",
    },
  );
  let data;
  try {
    data = await response.json();
  } catch {
    const error = new Error(
      "The server returned an unreadable response. Check that the PHP server is running.",
    );
    error.status = response.status;
    throw error;
  }
  if (response.status === 401)
    window.dispatchEvent(new Event("flow:session-expired"));
  if (!response.ok || data.success === false) {
    const error = new Error(
      data.message || data.error || "The request could not be completed.",
    );
    error.status = response.status;
    if (typeof data.code === "string") error.code = data.code;
    throw error;
  }
  return data;
}
export async function requestLogin(fields) {
  const response = await fetch(
    new URL("controllers/auth/login.php", backendBase),
    {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(fields),
    },
  );
  let data;
  try {
    data = await response.json();
  } catch {
    throw new Error(
      "Unable to read the login response. Check that the PHP server is running.",
    );
  }
  if (!response.ok || !data.success)
    throw new Error(data.message || "Login failed.");
  return data;
}
// Shown once on the login page after logging out.
export const logoutNoticeKey = schoolRuntime
  ? `flow-${schoolRuntime.key}-logout-notice`
  : "flow-logout-notice";
export const logoutStorageKey = schoolRuntime
  ? `flow-${schoolRuntime.key}-logged-out`
  : "flow-logged-out";
export async function logOut() {
  const result = await requestApi("controllers/auth/logout.php", {
    method: "POST",
  });
  try {
    sessionStorage.setItem(logoutNoticeKey, result.message);
    localStorage.setItem(logoutStorageKey, String(Date.now()));
  } catch {
    /* Storage is optional; the session has still ended. */
  }
  window.dispatchEvent(new Event("flow:session-expired"));
  window.location.hash = "/home";
}
