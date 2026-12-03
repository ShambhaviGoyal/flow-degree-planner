import { requestApi } from "../../lib/api.js";
const endpoint = "controllers/interest-groups/meetup-rsvps.php";
export function validAttendance(value, groupId, meetupId) {
  return (
    value?.group_id === groupId &&
    value.meetup_id === meetupId &&
    typeof value.attending === "boolean" &&
    Number.isSafeInteger(value.count) &&
    value.count >= 0 &&
    Array.isArray(value.attendees) &&
    value.attendees.length === value.count &&
    new Set(value.attendees.map((p) => p.student_id)).size === value.count &&
    value.attendees.every(
      (p) =>
        Number.isSafeInteger(p.student_id) &&
        p.student_id > 0 &&
        typeof p.full_name === "string",
    )
  );
}
/** One group/viewer lifetime, shared by Posts and Events; no optimistic counts. */
export function createAttendanceStore(groupId, token, request = requestApi) {
  const records = new Map(),
    listeners = new Set();
  let active = true;
  const record = (id) => {
    if (!records.has(id))
      records.set(id, {
        value: { data: null, loading: false, pending: false, error: "" },
        epoch: 0,
        controller: null,
      });
    return records.get(id);
  };
  const emit = (r, patch) => {
    r.value = { ...r.value, ...patch };
    listeners.forEach((f) => f());
  };
  async function run(id, method) {
    if (!active) return;
    const r = record(id),
      mutation = method !== "GET";
    if (r.value.pending || (!mutation && r.value.loading)) return;
    if (mutation && !token()) {
      emit(r, { error: "Reload the group before responding." });
      return;
    }
    r.controller?.abort();
    const controller = (r.controller = new AbortController()),
      epoch = ++r.epoch;
    emit(r, { loading: !mutation, pending: mutation, error: "" });
    try {
      const result = await request(
        method === "GET"
          ? `${endpoint}?group_id=${groupId}&meetup_id=${id}`
          : endpoint,
        {
          method,
          signal: controller.signal,
          ...(mutation
            ? {
                json: { group_id: groupId, meetup_id: id },
                headers: { "X-CSRF-Token": token() },
              }
            : {}),
        },
      );
      if (!active || controller.signal.aborted || r.epoch !== epoch) return;
      if (result.success !== true || !validAttendance(result.rsvp, groupId, id))
        throw new Error("Attendance response is incomplete. Try again.");
      emit(r, { data: result.rsvp, error: "" });
    } catch (error) {
      if (!active || controller.signal.aborted || r.epoch !== epoch) return;
      emit(r, {
        error: error.message,
        ...(error.status === 401 || error.status === 403 || error.status === 404
          ? { data: null }
          : {}),
      });
    } finally {
      if (active && r.epoch === epoch)
        emit(r, { loading: false, pending: false });
    }
  }
  return {
    subscribe: (f) => {
      listeners.add(f);
      return () => listeners.delete(f);
    },
    snapshot: (id) => record(id).value,
    refresh: (id) => run(id, "GET"),
    respond: (id, attending) => run(id, attending ? "POST" : "DELETE"),
    dispose: () => {
      active = false;
      records.forEach((r) => r.controller?.abort());
      listeners.clear();
    },
  };
}
