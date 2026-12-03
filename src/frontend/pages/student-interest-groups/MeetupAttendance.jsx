import React, {
  createContext,
  useContext,
  useEffect,
  useRef,
  useState,
  useSyncExternalStore,
} from "react";
import { createAttendanceStore } from "./attendanceStore.js";
import GroupActionIcon from "./GroupActionIcon.jsx";
const AttendanceContext = createContext(null);
export function AttendanceProvider({ groupId, csrfToken, enabled, children }) {
  const token = useRef(csrfToken);
  token.current = csrfToken;
  const [store] = useState(() =>
    createAttendanceStore(groupId, () => token.current),
  );
  useEffect(() => () => store.dispose(), [store]);
  return (
    <AttendanceContext.Provider value={enabled ? store : null}>
      {children}
    </AttendanceContext.Provider>
  );
}
export default function MeetupAttendance({ meetupId, cancelled = false }) {
  const store = useContext(AttendanceContext);
  if (store && cancelled) return <CancelledAttendance />;
  return store && !cancelled && Number.isSafeInteger(meetupId) ? (
    <AttendanceControls key={meetupId} store={store} meetupId={meetupId} />
  ) : null;
}
function AttendanceControls({ store, meetupId }) {
  const state = useSyncExternalStore(
    store.subscribe,
    () => store.snapshot(meetupId),
    () => store.snapshot(meetupId),
  );
  const [open, setOpen] = useState(false);
  const countButton = useRef(null),
    dialog = useRef(null);
  useEffect(() => {
    store.refresh(meetupId);
  }, [store, meetupId]);
  useEffect(() => {
    if (!open) return;
    dialog.current.showModal();
    return () => {
      dialog.current?.close();
      if (countButton.current?.isConnected) countButton.current.focus();
    };
  }, [open]);
  const data = state.data;
  return (
    <div className="meetup-rsvp">
      <button
        type="button"
        className="interest-group-secondary"
        aria-pressed={data?.attending ?? false}
        disabled={state.pending || state.loading || !data}
        onClick={() => store.respond(meetupId, !data.attending)}
      >
        {state.pending
          ? "Saving RSVP..."
          : data?.attending
            ? "Attending · Cancel RSVP"
            : "RSVP"}
      </button>
      <button
        ref={countButton}
        type="button"
        className="group-icon-action"
        aria-label={`Attendees (${data?.count ?? "loading"})`}
        title="View attendees"
        onClick={() => {
          setOpen(true);
          store.refresh(meetupId);
        }}
      >
        <GroupActionIcon name="attendees" />
        <span>{data?.count ?? "—"}</span>
      </button>
      {state.loading && <span role="status">Loading attendance...</span>}
      {state.error && (
        <div role="alert" className="meetup-rsvp-error">
          {state.error}{" "}
          <button
            type="button"
            disabled={state.pending || state.loading}
            onClick={() => store.refresh(meetupId)}
          >
            Try again
          </button>
        </div>
      )}
      {open && (
        <dialog
          ref={dialog}
          className="interest-group-attendees"
          aria-label="Event attendees"
          onCancel={(e) => {
            e.preventDefault();
            setOpen(false);
          }}
        >
          <h2>Event attendees</h2>
          <button
            type="button"
            className="interest-group-secondary"
            autoFocus
            onClick={() => setOpen(false)}
          >
            Close attendees
          </button>
          {state.loading || state.pending ? (
            <p role="status">Updating attendance...</p>
          ) : state.error ? (
            <div role="alert">
              <p>{state.error}</p>
              <button type="button" onClick={() => store.refresh(meetupId)}>
                Try again
              </button>
            </div>
          ) : data ? (
            data.count === 0 ? (
              <p>No one has RSVPed yet.</p>
            ) : (
              <ul>
                {data.attendees.map((p) => (
                  <li key={p.student_id}>{p.full_name}</li>
                ))}
              </ul>
            )
          ) : (
            <p role="status">Loading attendees...</p>
          )}
        </dialog>
      )}
    </div>
  );
}

function CancelledAttendance() {
  const [open, setOpen] = useState(false);
  const button = useRef(null),
    dialog = useRef(null);
  useEffect(() => {
    if (!open) return;
    dialog.current.showModal();
    return () => {
      dialog.current?.close();
      if (button.current?.isConnected) button.current.focus();
    };
  }, [open]);
  return (
    <div className="meetup-rsvp">
      <button
        ref={button}
        type="button"
        className="group-icon-action"
        aria-label="Attendees (0)"
        title="View attendees"
        onClick={() => setOpen(true)}
      >
        <GroupActionIcon name="attendees" />
        <span>0</span>
      </button>
      {open && (
        <dialog
          ref={dialog}
          className="interest-group-attendees"
          aria-label="Event attendees"
          onCancel={(e) => {
            e.preventDefault();
            setOpen(false);
          }}
        >
          <h2>Event attendees</h2>
          <button
            type="button"
            autoFocus
            className="interest-group-secondary"
            onClick={() => setOpen(false)}
          >
            Close attendees
          </button>
          <p>No one is attending this cancelled event.</p>
        </dialog>
      )}
    </div>
  );
}
