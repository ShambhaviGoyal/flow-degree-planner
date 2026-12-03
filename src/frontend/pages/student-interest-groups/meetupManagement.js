import { requestApi } from "../../lib/api.js";
import { easternLocalToUtc, utcToEasternInput } from "./meetupTime.js";
const endpoint = "controllers/interest-groups/meetups.php";
const positive = (v) => Number.isSafeInteger(v) && v > 0;
const utc = (v) =>
  typeof v === "string" &&
  /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(v) &&
  Number.isFinite(Date.parse(v)) &&
  new Date(v).toISOString().replace(".000Z", "Z") === v;
export function validMeetup(m, groupId) {
  return (
    m?.group_id === groupId &&
    positive(m.meetup_id) &&
    positive(m.slot_id) &&
    positive(m.version) &&
    typeof m.title === "string" &&
    typeof m.location === "string" &&
    typeof m.source_times_match === "boolean" &&
    utc(m.starts_at) &&
    utc(m.ends_at) &&
    Date.parse(m.ends_at) > Date.parse(m.starts_at)
  );
}
export const sortMeetups = (meetups) =>
  [...meetups].sort(
    (a, b) =>
      a.starts_at.localeCompare(b.starts_at) || a.meetup_id - b.meetup_id,
  );
export function upsertMeetup(data, meetup) {
  if (!data) return data;
  return {
    ...data,
    meetups: sortMeetups([
      ...data.meetups.filter((m) => m.meetup_id !== meetup.meetup_id),
      meetup,
    ]),
  };
}
export function consumeProposal(data, meetup, consumed) {
  if (!data) return data;
  consumed.add(meetup.slot_id);
  return {
    ...upsertMeetup(data, meetup),
    slots: data.slots.filter((s) => s.slot_id !== meetup.slot_id),
    reviews: data.reviews.filter((s) => s.slot_id !== meetup.slot_id),
  };
}
export function reconcileEvents(current, incoming, consumed, deleted) {
  for (const meetup of incoming.meetups) consumed.add(meetup.slot_id);
  const versions = new Map(current?.meetups.map((m) => [m.meetup_id, m]) || []);
  return {
    ...incoming,
    slots: incoming.slots.filter((s) => !consumed.has(s.slot_id)),
    reviews: incoming.reviews.filter((s) => !consumed.has(s.slot_id)),
    meetups: sortMeetups(
      incoming.meetups
        .filter((m) => !deleted.has(m.meetup_id))
        .map((m) =>
          versions.get(m.meetup_id)?.version > m.version
            ? versions.get(m.meetup_id)
            : m,
        ),
    ),
  };
}
export function meetupDraft(m) {
  return {
    title: m.title,
    location: m.location,
    start: utcToEasternInput(m.starts_at),
    end: utcToEasternInput(m.ends_at),
  };
}
export function validateMeetupDraft(draft, base) {
  const trim = (v) => v.replace(/^\p{White_Space}+|\p{White_Space}+$/gu, "");
  const title = trim(draft.title),
    location = trim(draft.location);
  if (
    !title ||
    !location ||
    [...title].length > 150 ||
    [...location].length > 200
  )
    return {
      error:
        "Enter a title (up to 150 characters) and location (up to 200 characters).",
    };
  // Preserve the precise original instant for untouched fields, including a repeated DST hour.
  const starts_at =
    draft.start === utcToEasternInput(base.starts_at)
      ? base.starts_at
      : easternLocalToUtc(draft.start);
  const ends_at =
    draft.end === utcToEasternInput(base.ends_at)
      ? base.ends_at
      : easternLocalToUtc(draft.end);
  if (!starts_at || !ends_at)
    return {
      error:
        "Choose valid Eastern times outside the daylight saving time changeover hour.",
    };
  if (Date.parse(ends_at) <= Date.parse(starts_at))
    return { error: "End time must be after start time." };
  if (
    (starts_at !== base.starts_at || ends_at !== base.ends_at) &&
    Date.parse(starts_at) <= Date.now()
  )
    return { error: "Changed schedules must start in the future." };
  return { title, location, starts_at, ends_at, error: "" };
}
export function createMeetupActions(initialContext, request = requestApi) {
  let context = initialContext,
    live = true,
    locked = false;
  let state = {
    mode: "view",
    draft: null,
    base: null,
    pending: false,
    error: "",
    conflict: false,
    reviewed: false,
  };
  const listeners = new Set();
  const publish = (patch) => {
    if (live) {
      state = { ...state, ...patch };
      listeners.forEach((f) => f());
    }
  };
  const store = {
    getSnapshot: () => state,
    subscribe(fn) {
      listeners.add(fn);
      return () => listeners.delete(fn);
    },
    setContext(next) {
      context = next;
    },
    dispose() {
      live = false;
      listeners.clear();
    },
    edit() {
      if (!locked && context.isAdmin)
        publish({
          mode: "edit",
          base: context.meetup,
          draft: meetupDraft(context.meetup),
          error: "",
          conflict: false,
          reviewed: false,
        });
    },
    askDelete() {
      if (!locked && context.isAdmin)
        publish({
          mode: "delete",
          base: context.meetup,
          error: "",
          conflict: false,
          reviewed: false,
        });
    },
    cancel() {
      if (!locked)
        publish({
          mode: "view",
          draft: null,
          base: null,
          error: "",
          conflict: false,
        });
    },
    change(field, value) {
      if (!locked) publish({ draft: { ...state.draft, [field]: value } });
    },
    reviewLatest() {
      if (!locked) {
        publish({
          base: context.meetup,
          error: "",
          conflict: false,
          reviewed: true,
        });
      }
    },
    async submit(deleting = false) {
      if (locked || !live || !context.isAdmin) return;
      if (state.conflict) return;
      const input = deleting
        ? {}
        : validateMeetupDraft(state.draft, state.base);
      if (input.error) {
        publish({ error: input.error });
        return;
      }
      if (!context.csrfToken) {
        publish({ error: "Refresh group access before making changes." });
        return;
      }
      const { meetup_id, group_id, slot_id, version } = state.base;
      const callbacks = context;
      locked = true;
      publish({ pending: true, error: "" });
      callbacks.onBusy?.(true);
      try {
        const json = deleting
          ? { group_id, meetup_id, version }
          : {
              group_id,
              meetup_id,
              version,
              title: input.title,
              location: input.location,
              starts_at: input.starts_at,
              ends_at: input.ends_at,
            };
        const result = await request(endpoint, {
          method: deleting ? "DELETE" : "PATCH",
          json,
          headers: { "X-CSRF-Token": callbacks.csrfToken },
        });
        if (
          result.success !== true ||
          result.display_timezone !== "America/New_York"
        )
          throw new Error(
            "The meetup response is incomplete. Refresh and review the current state.",
          );
        if (deleting) {
          if (
            result.meetup_id !== meetup_id ||
            result.group_id !== group_id ||
            result.source_slot_id !== slot_id ||
            result.source_slot_state !== "consumed"
          )
            throw new Error(
              "The deleted meetup response is incomplete. Refresh and review the current state.",
            );
          if (live) {
            callbacks.onDeleted?.(result);
            publish({ mode: "view", base: null, draft: null });
          }
        } else {
          const saved = result.meetup;
          if (
            !validMeetup(saved, group_id) ||
            saved.meetup_id !== meetup_id ||
            saved.slot_id !== slot_id ||
            saved.version !== version + 1
          )
            throw new Error(
              "The saved meetup response is incomplete. Refresh and review the current state.",
            );
          if (live) {
            callbacks.onSaved?.(saved);
            publish({ mode: "view", base: null, draft: null });
          }
        }
      } catch (error) {
        if (live)
          publish({
            error:
              error.status === 409
                ? "This meetup changed. Refresh and review the latest saved version; your draft is kept."
                : error.message,
            conflict: error.status === 409,
          });
      } finally {
        locked = false;
        if (live) publish({ pending: false });
        callbacks.onBusy?.(false);
      }
    },
  };
  return store;
}

export function eventsEmptyState(data) {
  return !data.slots.length && !data.meetups.length
    ? "all"
    : !data.meetups.length
      ? "meetups"
      : !data.slots.length
        ? "proposals"
        : null;
}
