// Cancelling a meeting uses the existing meeting endpoints with action=cancel.
export const cancelReasonLimit = 500;

export function cancelMeetingFields(
  appointmentId,
  reason,
  askReschedule = false,
) {
  return {
    action: askReschedule ? "reschedule" : "cancel",
    appointmentId,
    reason: String(reason ?? "").trim(),
  };
}

export function cancelMeeting(
  requestApi,
  endpoint,
  csrfToken,
  appointmentId,
  reason,
  askReschedule = false,
) {
  if (!csrfToken)
    return Promise.reject(new Error("Reload the page and try again."));
  return requestApi(endpoint, {
    method: "POST",
    headers: { "X-CSRF-Token": csrfToken },
    fields: cancelMeetingFields(appointmentId, reason, askReschedule),
  });
}

// A student moves a meeting to another time with the same advisor (the server cancels the old one).
export function rescheduleMeeting(
  requestApi,
  endpoint,
  csrfToken,
  appointmentId,
  slotId,
  reason = "",
) {
  if (!csrfToken)
    return Promise.reject(new Error("Reload the page and try again."));
  if (!slotId) return Promise.reject(new Error("Choose a new time."));
  return requestApi(endpoint, {
    method: "POST",
    headers: { "X-CSRF-Token": csrfToken },
    fields: {
      action: "reschedule",
      appointmentId,
      slotId,
      reason: String(reason ?? "").trim(),
    },
  });
}

// "Cancelled by you. Reason: …" from the viewer's side; viewer is "student" or "advisor".
export function cancelledText(meeting, viewer) {
  const other = viewer === "student" ? "your advisor" : "the student";
  const who =
    meeting.cancelledBy === viewer ? "you" : meeting.cancelledBy ? other : "";
  const asked =
    meeting.rescheduleRequested &&
    viewer === "student" &&
    meeting.cancelledBy === "advisor";
  const base = asked
    ? "Cancelled by your advisor, who asked you to choose a new time."
    : who
      ? `Cancelled by ${who}.`
      : "Cancelled.";
  return meeting.cancelReason
    ? `${base} Reason: ${meeting.cancelReason}`
    : base;
}

// A meeting the advisor cancelled to reschedule still needs action until the student has another
// upcoming meeting (pending or confirmed) with that advisor.
export function needsNewTime(meeting, meetings, now = new Date()) {
  return (
    meeting.status === "Cancelled" &&
    Boolean(meeting.rescheduleRequested) &&
    new Date(meeting.startsAt) > now &&
    !meetings.some(
      (m) =>
        m.id !== meeting.id &&
        m.advisorId === meeting.advisorId &&
        ["Requested", "Scheduled"].includes(m.status) &&
        new Date(m.startsAt) > now,
    )
  );
}
