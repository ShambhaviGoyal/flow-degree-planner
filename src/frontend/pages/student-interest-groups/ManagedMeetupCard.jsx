import { ValidatedInput } from "../../components/ValidatedField.jsx";
import MeetupAttendance from "./MeetupAttendance.jsx";
import EventDateTimeFields from "./EventDateTimeFields.jsx";
import GroupActionIcon from "./GroupActionIcon.jsx";
import React, {
  useEffect,
  useRef,
  useState,
  useSyncExternalStore,
} from "react";
import MeetupSchedule from "./MeetupSchedule.jsx";
import { createMeetupActions } from "./meetupManagement.js";
import { formatMeetupTime } from "./meetupTime.js";
export default function ManagedMeetupCard(props) {
  const { meetup, isAdmin, onRefresh } = props;
  const [store] = useState(() => createMeetupActions(props));
  const state = useSyncExternalStore(
    store.subscribe,
    store.getSnapshot,
    store.getSnapshot,
  );
  const alive = useRef(true),
    edit = useRef(null),
    remove = useRef(null),
    first = useRef(null),
    dialog = useRef(null),
    cancel = useRef(null),
    previousMode = useRef("view");
  // Callbacks consult this mounted guard; do not let a removed card update its parent.
  const guarded = {
    ...props,
    onSaved: (value) => {
      if (alive.current) props.onSaved(value);
    },
    onDeleted: (value) => {
      if (alive.current) props.onDeleted(value);
    },
  };
  store.setContext(guarded);
  useEffect(() => {
    alive.current = true;
    return () => {
      alive.current = false;
    };
  }, []);
  useEffect(() => {
    if (state.mode === "edit") first.current?.focus();
    if (state.mode === "view" && previousMode.current === "edit")
      edit.current?.focus();
    if (state.mode === "view" && previousMode.current === "delete")
      remove.current?.focus();
    previousMode.current = state.mode;
    if (state.mode !== "delete") return;
    const overflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    cancel.current?.focus();
    const key = (e) => {
      if (e.key === "Escape") {
        e.preventDefault();
        store.cancel();
      }
      if (e.key === "Tab") {
        const buttons = [
          ...dialog.current.querySelectorAll("button:not([disabled])"),
        ];
        if (!buttons.length) {
          e.preventDefault();
          return;
        }
        const a = buttons[0],
          b = buttons.at(-1);
        if (!buttons.includes(document.activeElement)) {
          e.preventDefault();
          (e.shiftKey ? b : a).focus();
        } else if (e.shiftKey && document.activeElement === a) {
          e.preventDefault();
          b.focus();
        } else if (!e.shiftKey && document.activeElement === b) {
          e.preventDefault();
          a.focus();
        }
      }
    };
    document.addEventListener("keydown", key);
    return () => {
      document.body.style.overflow = overflow;
      document.removeEventListener("keydown", key);
    };
  }, [state.mode]);
  const error = state.error && (
    <div
      role="alert"
      className="interest-group-form-error"
      id={`meetup-error-${meetup.meetup_id}`}
    >
      <p>{state.error}</p>
      <button
        type="button"
        className="interest-group-secondary"
        disabled={state.pending}
        onClick={onRefresh}
      >
        Refresh and review
      </button>
    </div>
  );
  const review = state.conflict && (
    <div className="meetup-latest">
      <p>
        Latest saved: <strong>{meetup.title}</strong> ·{" "}
        {formatMeetupTime(meetup.starts_at, meetup.ends_at)} · {meetup.location}{" "}
        (version {meetup.version})
      </p>
      <button
        type="button"
        className="interest-group-secondary"
        disabled={
          meetup.version === state.base.version || state.pending || !isAdmin
        }
        onClick={() => store.reviewLatest()}
      >
        {state.mode === "delete"
          ? "Use latest version for this deletion"
          : "Use latest version for this draft"}
      </button>
    </div>
  );
  return (
    <li
      className="card interest-group-event-card"
      data-meetup-id={meetup.meetup_id}
      aria-busy={state.pending}
    >
      {state.mode === "edit" ? (
        <form
          className="meetup-editor"
          noValidate
          onSubmit={(e) => {
            e.preventDefault();
            store.submit();
          }}
        >
          <h4>Edit meetup</h4>
          <label htmlFor={`meetup-title-${meetup.meetup_id}`}>
            Meeting title
          </label>
          <ValidatedInput
            ref={first}
            limit={150}
            id={`meetup-title-${meetup.meetup_id}`}
            value={state.draft.title}
            disabled={state.pending || !isAdmin}
            onChange={(e) => store.change("title", e.target.value)}
            aria-describedby={
              state.error ? `meetup-error-${meetup.meetup_id}` : undefined
            }
          />
          <label htmlFor={`meetup-location-${meetup.meetup_id}`}>
            Location
          </label>
          <ValidatedInput
            limit={200}
            id={`meetup-location-${meetup.meetup_id}`}
            value={state.draft.location}
            disabled={state.pending || !isAdmin}
            onChange={(e) => store.change("location", e.target.value)}
          />
          <div className="event-time-fields">
            {[
              ["start", "Start"],
              ["end", "End"],
            ].map(([field, label]) => (
              <EventDateTimeFields
                key={field}
                id={`meetup-${field}-${meetup.meetup_id}`}
                label={label}
                savedDate={state.base && state.base[field]?.split("T")[0]}
                value={state.draft[field]}
                disabled={state.pending || !isAdmin}
                onChange={(value) => store.change(field, value)}
              />
            ))}
          </div>
          {error}
          {review}
          {!isAdmin && (
            <p role="alert">
              Admin access is required. Your draft is kept; refresh group access
              before saving.
            </p>
          )}
          {state.reviewed && (
            <p role="status">
              Latest version selected. Review your draft before saving.
            </p>
          )}
          <div className="interest-group-event-actions">
            <button
              type="submit"
              className="interest-group-primary"
              disabled={state.pending || state.conflict || !isAdmin}
            >
              {state.pending ? "Saving..." : "Save"}
            </button>
            <button
              type="button"
              className="interest-group-secondary"
              disabled={state.pending}
              onClick={() => store.cancel()}
            >
              Cancel
            </button>
          </div>
        </form>
      ) : (
        <>
          <div className="group-meetup-card-heading">
            <h4>{meetup.title}</h4>
            {isAdmin && state.mode === "view" && (
              <div className="group-card-management-actions">
                <button
                  ref={edit}
                  type="button"
                  className="group-icon-action"
                  disabled={state.pending || state.mode !== "view"}
                  onClick={() => store.edit()}
                  aria-label={`Edit meetup ${meetup.title}`}
                  title="Edit meetup"
                >
                  <GroupActionIcon name="edit" />
                </button>
                <button
                  ref={remove}
                  type="button"
                  className="group-icon-action"
                  disabled={state.pending || state.mode !== "view"}
                  onClick={() => store.askDelete()}
                  aria-label={`Delete meetup ${meetup.title}`}
                  title="Delete meetup"
                >
                  <GroupActionIcon name="trash" />
                </button>
              </div>
            )}
          </div>
          <p className="event-date">
            <MeetupSchedule
              startsAt={meetup.starts_at}
              endsAt={meetup.ends_at}
            />
          </p>
          <p>
            <strong>Location:</strong> {meetup.location}
          </p>
          <MeetupAttendance meetupId={meetup.meetup_id} />
          {!meetup.source_times_match && (
            <p className="interest-group-events-hint">
              Rescheduled. Original proposal responses do not apply to this
              schedule.
            </p>
          )}
        </>
      )}
      {state.mode === "delete" && (
        <div className="interest-group-dialog-backdrop">
          <div
            ref={dialog}
            className="interest-group-dialog"
            role="dialog"
            aria-modal="true"
            aria-describedby={`delete-meetup-description-${meetup.meetup_id}`}
            aria-labelledby={`delete-meetup-${meetup.meetup_id}`}
          >
            <h2 id={`delete-meetup-${meetup.meetup_id}`}>Delete meetup?</h2>
            <p id={`delete-meetup-description-${meetup.meetup_id}`}>
              Delete “{meetup.title}”? Its original proposal will stay closed.
              This cannot be undone.
            </p>
            {error}
            {review}
            <div className="interest-group-dialog-actions">
              <button
                ref={cancel}
                type="button"
                className="interest-group-secondary"
                disabled={state.pending}
                onClick={() => store.cancel()}
              >
                Cancel
              </button>
              <button
                type="button"
                className="interest-group-primary"
                disabled={state.pending || state.conflict || !isAdmin}
                onClick={() => store.submit(true)}
              >
                {state.pending ? "Deleting..." : "Delete"}
              </button>
            </div>
          </div>
        </div>
      )}
    </li>
  );
}
