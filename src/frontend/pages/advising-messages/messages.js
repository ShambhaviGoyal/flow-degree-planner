export const messageLimit = 2000;
export const messagingPath = "controllers/advising-messages/";
export function validateMessage(body) {
  if (!body.trim()) return "Write a message before sending.";
  if (Array.from(body.trim()).length > messageLimit)
    return `Keep your message to ${messageLimit} characters or fewer.`;
  return "";
}
export function createMessagingApi(request) {
  return {
    edit: (threadId, messageId, body, csrfToken, requestKey, signal) =>
      request(`${messagingPath}messages.php`, {
        method: "PUT",
        json: {
          thread_id: threadId,
          message_id: messageId,
          body: body.trim(),
          request_key: requestKey,
        },
        headers: { "X-CSRF-Token": csrfToken },
        signal,
      }),
    threads: (signal) => request(`${messagingPath}threads.php`, { signal }),
    messages: (threadId, signal) =>
      request(
        `${messagingPath}messages.php?thread_id=${encodeURIComponent(threadId)}`,
        { signal },
      ),
    send: (threadId, body, csrfToken, requestKey, signal) =>
      request(`${messagingPath}messages.php`, {
        method: "POST",
        json: {
          thread_id: threadId,
          body: body.trim(),
          request_key: requestKey,
        },
        headers: { "X-CSRF-Token": csrfToken },
        signal,
      }),
  };
}
export function orderedMessages(messages) {
  return [
    ...new Map(
      messages.map((message) => [String(message.id), message]),
    ).values(),
  ].sort(
    (a, b) =>
      Date.parse(a.created_at) - Date.parse(b.created_at) ||
      String(a.id).localeCompare(String(b.id), undefined, { numeric: true }),
  );
}
export function messageTime(value) {
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? "Time unavailable"
    : new Intl.DateTimeFormat("en-US", {
        month: "short",
        day: "numeric",
        hour: "numeric",
        minute: "2-digit",
        timeZoneName: "short",
      }).format(date);
}
