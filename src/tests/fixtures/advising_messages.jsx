// Local-only frontend fixture. Never imported by the application or production build.
import React from "react";
import { createRoot } from "react-dom/client";
import AdvisingMessages from "../../frontend/pages/advising-messages/AdvisingMessages.jsx";
import { createMessagingApi } from "../../frontend/pages/advising-messages/messages.js";
import "../../frontend/pages/advising-messages/advising-messages.css";
const base = document.createElement("base");
base.href = "/";
document.head.append(base);
const role =
  new URLSearchParams(location.search).get("role") === "advisor"
    ? "advisor"
    : "student";
const stateKey = "flow284-local-fixture";
const threads =
  role === "student"
    ? [
        {
          id: 1,
          participant: {
            name: "Jordan Lee",
            email: "jordan.lee@example.test",
            role: "advisor",
          },
        },
      ]
    : [
        {
          id: 1,
          participant: {
            name: "Alex Morgan",
            email: "alex.morgan@example.test",
            role: "student",
          },
        },
        {
          id: 2,
          participant: {
            name: "Taylor Brooks",
            email: "taylor.brooks@example.test",
            role: "student",
          },
        },
      ];
const seed = [
  {
    id: 1,
    thread_id: 1,
    sender_role: "student",
    sender_name: "Alex Morgan",
    body: "Hi Jordan, could we review my plan for next semester before our meeting?",
    created_at: "2026-11-19T15:20:00Z",
  },
  {
    id: 2,
    thread_id: 1,
    sender_role: "advisor",
    sender_name: "Jordan Lee",
    body: "Of course, Alex. Bring your proposed courses and we can check prerequisites together.",
    created_at: "2026-11-19T15:25:00Z",
  },
];
const response = (data, status = 200) =>
  new Response(JSON.stringify(data), {
    status,
    headers: { "Content-Type": "application/json" },
  });
window.fetch = async (input, options = {}) => {
  const url = new URL(input, location.href);
  if (!["localhost", "127.0.0.1"].includes(url.hostname))
    throw new Error("Fixture requests must stay local.");
  if (url.pathname.includes("/auth/session.php"))
    return response({
      user: {
        role,
        displayName: role === "student" ? "Alex Morgan" : "Jordan Lee",
      },
    });
  if (url.pathname.includes("/notifications/"))
    return response({ notifications: [], unreadCount: 0 });
  if (url.pathname.includes("/advising-messages/")) {
    if (url.pathname.endsWith("/threads.php"))
      return response({ success: true, threads });
    const stored = JSON.parse(
      localStorage.getItem(stateKey) || JSON.stringify(seed),
    );
    const decorate = (message) => ({
      ...message,
      mine: message.sender_role === role,
    });
    if (options.method === "PUT") {
      const data = JSON.parse(options.body);
      const message = stored.find(
        (item) =>
          String(item.id) === String(data.message_id) &&
          String(item.thread_id) === String(data.thread_id),
      );
      if (!message || message.sender_role !== role)
        return response(
          { success: false, message: "Only your own messages can be edited." },
          403,
        );
      if (!(message.edit_keys || []).includes(data.request_key)) {
        const edited_at = new Date().toISOString();
        message.versions = message.versions || [
          { body: message.body, created_at: message.created_at },
        ];
        message.versions.push({ body: data.body, created_at: edited_at });
        message.body = data.body;
        message.edited_at = edited_at;
        message.edit_keys = [...(message.edit_keys || []), data.request_key];
        localStorage.setItem(stateKey, JSON.stringify(stored));
      }
      return response({ success: true, message: decorate(message) });
    }
    if (options.method === "POST") {
      const data = JSON.parse(options.body);
      let message = stored.find(
        (item) => item.request_key === data.request_key,
      );
      if (!message) {
        message = {
          id: Math.max(0, ...stored.map((item) => item.id)) + 1,
          thread_id: data.thread_id,
          body: data.body,
          sender_role: role,
          sender_name: role === "student" ? "Alex Morgan" : "Jordan Lee",
          created_at: new Date().toISOString(),
          request_key: data.request_key,
        };
        stored.push(message);
        localStorage.setItem(stateKey, JSON.stringify(stored));
      }
      return response({ success: true, message: decorate(message) }, 201);
    }
    return response({
      success: true,
      csrfToken: "local-preview-token",
      messages: stored
        .filter(
          (item) =>
            String(item.thread_id) === url.searchParams.get("thread_id"),
        )
        .map(decorate),
    });
  }
  return response({ success: true });
};
// Use the real request adapter so the preview exercises HTTP-shaped payloads too.
const { requestApi } = await import("../../frontend/lib/api.js");
const api = createMessagingApi(requestApi);
createRoot(document.getElementById("root")).render(
  <AdvisingMessages role={role} api={api} />,
);
