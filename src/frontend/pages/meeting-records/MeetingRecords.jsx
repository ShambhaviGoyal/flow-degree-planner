import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import StudentHeader from "../../components/StudentHeader.jsx";
import MeetingsTabs from "../../components/MeetingsTabs.jsx";
import { requestApi } from "../../lib/api.js";
// Advisor task #121 supplies its editor without editing this shared shell.
const advisorEditors = import.meta.glob(
  "../advisor-meeting-records/AdvisorSummaryEditor.jsx",
  { eager: true },
);
const AdvisorSummaryEditor = Object.values(advisorEditors)[0]?.default;
const zone = "America/New_York";
const dateFormat = new Intl.DateTimeFormat("en-US", {
  timeZone: zone,
  month: "short",
  day: "numeric",
  year: "numeric",
});
const timeFormat = new Intl.DateTimeFormat("en-US", {
  timeZone: zone,
  hour: "numeric",
  minute: "2-digit",
});
const statusText = {
  Requested: "Awaiting advisor",
  Scheduled: "Confirmed",
  Completed: "Completed",
  Denied: "Denied",
  Cancelled: "Cancelled",
};
function Glyph({ kind }) {
  const paths = {
    calendar: (
      <>
        <rect x="3" y="5" width="18" height="16" rx="2" />
        <path d="M7 3v4m10-4v4M3 11h18" />
      </>
    ),
    online: (
      <>
        <rect x="5" y="3" width="14" height="13" rx="1" />
        <path d="m5 16-3 5h20l-3-5" />
      </>
    ),
    pin: (
      <>
        <path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z" />
        <circle cx="12" cy="10" r="2.5" />
      </>
    ),
    note: (
      <>
        <path d="M14 2H5v20h14V7Zm0 0v5h5M8 12h8m-8 4h6" />
      </>
    ),
  };
  return (
    <svg
      aria-hidden="true"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.8"
      strokeLinecap="round"
      strokeLinejoin="round"
    >
      {paths[kind] || paths.note}
    </svg>
  );
}
export default function MeetingRecords({ role, view = "summary" }) {
  const advisor = role === "advisor";
  const base = `${role}-meeting-${view}`;
  const id = new URLSearchParams(window.location.hash.split("?")[1] || "").get(
    "id",
  );
  const endpoint = `controllers/meeting-records/${advisor ? "advisor.php" : "records.php"}?role=${role}`;
  const [meetings, setMeetings] = useState([]),
    [record, setRecord] = useState(null),
    [loading, setLoading] = useState(true),
    [detailLoading, setDetailLoading] = useState(false);
  const [error, setError] = useState(""),
    [notice, setNotice] = useState(""),
    [filter, setFilter] = useState("All"),
    [search, setSearch] = useState("");
  const [note, setNote] = useState(""),
    [body, setBody] = useState(""),
    [actions, setActions] = useState("");
  const [noteDirty, setNoteDirty] = useState(false),
    [draftDirty, setDraftDirty] = useState(false),
    [saving, setSaving] = useState(false),
    [csrf, setCsrf] = useState("");
  const viewer = useRef(null);
  const dirtyRef = useRef(false);
  dirtyRef.current = noteDirty || draftDirty;
  const generation = useRef(0),
    dirty = noteDirty || draftDirty;
  function install(value, part = "all") {
    setRecord(value);
    if (part === "all" || part === "note") {
      setNote(value.privateNote.body);
      setNoteDirty(false);
    }
    if (part === "all" || part === "summary") {
      setBody(value.draft?.body || "");
      setActions(value.draft?.actions || "");
      setDraftDirty(false);
    }
  }
  useEffect(() => {
    const c = new AbortController();
    setLoading(true);
    setError("");
    requestApi(endpoint, { signal: c.signal })
      .then((data) => {
        setMeetings(data.meetings);
        viewer.current = data.viewer.id;
        setCsrf(data.csrfToken);
      })
      .catch((e) => {
        if (e.name !== "AbortError") setError(e.message);
      })
      .finally(() => {
        if (!c.signal.aborted) setLoading(false);
      });
    return () => c.abort();
  }, [role]);
  useEffect(() => {
    const c = new AbortController(),
      version = ++generation.current;
    setRecord(null);
    setNotice("");
    setNoteDirty(false);
    setDraftDirty(false);
    if (!id) {
      setDetailLoading(false);
      return () => c.abort();
    }
    setDetailLoading(true);
    setError("");
    requestApi(endpoint + `&id=${encodeURIComponent(id)}`, { signal: c.signal })
      .then((data) => {
        if (version === generation.current) {
          install(data.record);
          setCsrf(data.csrfToken);
        }
      })
      .catch((e) => {
        if (e.name !== "AbortError" && version === generation.current)
          setError(e.message);
      })
      .finally(() => {
        if (!c.signal.aborted && version === generation.current)
          setDetailLoading(false);
      });
    return () => c.abort();
  }, [id, role]);
  useEffect(() => {
    const warn = (e) => {
      if (dirty) {
        e.preventDefault();
        e.returnValue = "";
      }
    };
    const navigate = (e) => {
      const link = e.target.closest?.("a[href]");
      if (
        dirty &&
        link &&
        link.getAttribute("href") !== window.location.hash &&
        !window.confirm("Leave without saving your changes?")
      ) {
        e.preventDefault();
        e.stopPropagation();
      }
    };
    window.addEventListener("beforeunload", warn);
    document.addEventListener("click", navigate, true);
    return () => {
      window.removeEventListener("beforeunload", warn);
      document.removeEventListener("click", navigate, true);
    };
  }, [dirty]);
  useEffect(() => {
    const c = new AbortController();
    let busy = false;
    const refreshVisible = async () => {
      if (document.visibilityState === "hidden" || busy || saving) return;
      busy = true;
      const version = generation.current;
      try {
        const result = await requestApi(endpoint, { signal: c.signal });
        if (viewer.current !== null && result.viewer.id !== viewer.current) {
          setRecord(null);
          setMeetings([]);
          setError(
            "Your account changed in another tab. Sign in again before opening meeting records.",
          );
          return;
        }
        setMeetings(result.meetings);
        setCsrf(result.csrfToken);
        if (id && !dirtyRef.current) {
          const detail = await requestApi(
            endpoint + `&id=${encodeURIComponent(id)}`,
            { signal: c.signal },
          );
          if (version === generation.current && !dirtyRef.current)
            install(detail.record);
        }
      } catch (e) {
        if (e.name !== "AbortError") {
          setError(e.message);
          if ([401, 403].includes(e.status)) {
            setRecord(null);
            setMeetings([]);
          }
        }
      } finally {
        busy = false;
      }
    };
    window.addEventListener("focus", refreshVisible);
    document.addEventListener("visibilitychange", refreshVisible);
    const timer = window.setInterval(refreshVisible, 15000);
    return () => {
      c.abort();
      clearInterval(timer);
      window.removeEventListener("focus", refreshVisible);
      document.removeEventListener("visibilitychange", refreshVisible);
    };
  }, [id, role, saving]);
  async function save(action) {
    if (saving || !record) return;
    setSaving(true);
    setError("");
    setNotice("");
    const version = generation.current;
    try {
      const result = await requestApi(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": csrf },
        fields: {
          action,
          meetingId: record.id,
          revision:
            action === "note"
              ? record.privateNote.revision
              : record.draft.revision,
          body: action === "note" ? note : body,
          actions,
        },
      });
      if (version === generation.current) {
        install(result.record, action === "note" ? "note" : "summary");
        setNotice(result.message);
        setMeetings((items) =>
          items.map((m) =>
            m.id === record.id
              ? { ...m, summaryPublished: !!result.record.summary.publishedAt }
              : m,
          ),
        );
      }
    } catch (e) {
      if (version === generation.current) {
        setError(e.message);
        if ([401, 403].includes(e.status)) setRecord(null);
      }
    } finally {
      setSaving(false);
    }
  }
  const now = Date.now();
  const upcoming = meetings.filter(
    (m) => new Date(m.endsAt).getTime() > now && m.status === "Scheduled",
  );
  const visible = meetings.filter((m) => {
    const past = new Date(m.endsAt).getTime() <= now;
    return (
      (filter === "All" ||
        (filter === "Upcoming" && !past && m.status === "Scheduled") ||
        (filter === "Past" && past) ||
        (!past && m.status === "Scheduled" && filter === m.mode)) &&
      `${m.studentName} ${m.advisorName} ${m.note}`
        .toLowerCase()
        .includes(search.toLowerCase())
    );
  });
  const person = (m) => (advisor ? m.studentName : m.advisorName);
  const recordLink = (m, nextView = view) =>
    `#/${role}-meeting-${nextView}?id=${m.id}`;
  return (
    <>
      {advisor ? (
        <AdvisorHeader active="#/advisor-profile" />
      ) : (
        <StudentHeader active="meetings" />
      )}
      <main
        className={`courses-page meeting-page${advisor ? " meeting-page--advisor" : ""}`}
        id="main-content"
        tabIndex={-1}
      >
        <header className="meeting-heading">
          <div>
            {!advisor && <p className="meeting-eyebrow">STUDENT ADVISING</p>}
            <h1>Meetings</h1>
            <p>
              {advisor
                ? "Keep every conversation connected to a clear next step."
                : "Your conversations, next steps, and notes. All in one place."}
            </p>
          </div>
        </header>
        <MeetingsTabs role={role} current={view} meetingId={id} />
        {error && (
          <div className="meeting-alert" role="alert">
            {error} <a href="#/login">Go to login</a>
            {record && (
              <button
                onClick={() => {
                  if (
                    !dirty ||
                    window.confirm("Discard unsaved changes and reload?")
                  )
                    window.location.reload();
                }}
              >
                Reload meeting
              </button>
            )}
          </div>
        )}
        {notice && (
          <p className="meeting-success" role="status">
            {notice}
          </p>
        )}
        {loading ? (
          <p className="meeting-panel" role="status">
            Loading your meetings…
          </p>
        ) : (
          <div className="meeting-layout">
            <div className="meeting-primary">
              <section
                className="meeting-panel meeting-list-panel"
                aria-labelledby="meeting-list-title"
              >
                <div className="meeting-section-heading">
                  <div>
                    <h2 id="meeting-list-title">Your meetings</h2>
                    <p>Select a conversation to see its details.</p>
                  </div>
                  <span className="meeting-count">{meetings.length}</span>
                </div>
                <div className="meeting-list-controls">
                  <label className="meeting-search">
                    Search meetings
                    <ValidatedInput
                      type="search"
                      value={search}
                      onChange={(e) => setSearch(e.target.value)}
                      placeholder={
                        advisor
                          ? "Search by student or topic"
                          : "Search by advisor or topic"
                      }
                    />
                  </label>
                </div>
                <div
                  className="meeting-history-filters"
                  role="group"
                  aria-label="Filter meetings"
                >
                  {["Upcoming", "Past", "All"].map((value) => (
                    <button
                      key={value}
                      aria-pressed={filter === value}
                      onClick={() => setFilter(value)}
                    >
                      {value}
                    </button>
                  ))}
                  {["Online", "In person"].includes(filter) && (
                    <span className="meeting-soft-tag">
                      {filter} · upcoming confirmed meetings
                    </span>
                  )}
                </div>
                {visible.length ? (
                  <ul className="meeting-list">
                    {visible.map((m) => (
                      <li key={m.id}>
                        <a
                          href={recordLink(m)}
                          aria-current={
                            String(m.id) === id ? "true" : undefined
                          }
                        >
                          <span className="meeting-avatar" aria-hidden="true">
                            {person(m)
                              .split(/[\s._-]+/)
                              .map((w) => w[0])
                              .slice(0, 2)
                              .join("")
                              .toUpperCase()}
                          </span>
                          <span className="meeting-list-copy">
                            <strong>{person(m)}</strong>
                            <span>
                              {dateFormat.format(new Date(m.startsAt))} ·{" "}
                              {timeFormat.format(new Date(m.startsAt))} ET
                            </span>
                            <span>
                              {m.mode} · {m.note || "Academic advising"}
                            </span>
                          </span>
                          <span className="meeting-list-state">
                            <span
                              className={`meeting-status state-${m.status.toLowerCase()}`}
                            >
                              {statusText[m.status] || m.status}
                            </span>
                            {["Scheduled", "Completed"].includes(m.status) && (
                              <small>
                                {m.summaryPublished
                                  ? "Summary available"
                                  : "Summary not published"}
                              </small>
                            )}
                          </span>
                          <span aria-hidden="true">›</span>
                        </a>
                      </li>
                    ))}
                  </ul>
                ) : (
                  <div className="meeting-empty">
                    <Glyph kind="calendar" />
                    <h3>
                      {meetings.length
                        ? "No meetings match this view"
                        : "Your next conversation starts here"}
                    </h3>
                    <p>
                      {meetings.length
                        ? "Try another filter or search term."
                        : advisor
                          ? "Confirmed appointments and student requests will appear here."
                          : "Book a time with your advisor to start your meeting history."}
                    </p>
                  </div>
                )}
              </section>
              {detailLoading ? (
                <section className="meeting-panel" role="status">
                  Loading meeting details…
                </section>
              ) : record ? (
                <section
                  className="meeting-panel meeting-detail"
                  aria-labelledby="meeting-detail-title"
                >
                  <div className="meeting-section-heading">
                    <div>
                      <p className="meeting-eyebrow">
                        {view === "notes"
                          ? "JUST FOR YOU"
                          : "CONVERSATION DETAILS"}
                      </p>
                      <h2 id="meeting-detail-title">
                        Meeting with {person(record)}
                      </h2>
                    </div>
                    <span
                      className={`meeting-status state-${record.status.toLowerCase()}`}
                    >
                      {statusText[record.status] || record.status}
                    </span>
                  </div>
                  <dl className="meeting-facts">
                    <div>
                      <dt>Date & time</dt>
                      <dd>
                        {dateFormat.format(new Date(record.startsAt))}
                        <br />
                        {timeFormat.format(new Date(record.startsAt))}–
                        {timeFormat.format(new Date(record.endsAt))} ET
                      </dd>
                    </div>
                    <div>
                      <dt>Meeting format</dt>
                      <dd>
                        {record.mode}
                        <br />
                        {record.location}
                      </dd>
                    </div>
                    <div>
                      <dt>Requested topic</dt>
                      <dd>{record.note || "No topic provided."}</dd>
                    </div>
                  </dl>
                  {view === "summary" ? (
                    <>
                      <div className="meeting-section-heading">
                        <h3>Shared meeting summary</h3>
                        <span className="meeting-soft-tag">
                          Visible to student & advisor
                        </span>
                      </div>
                      {record.summary.publishedAt ? (
                        <div className="meeting-published">
                          <p className="meeting-text">{record.summary.body}</p>
                          <h4>Next steps</h4>
                          <p className="meeting-text">
                            {record.summary.actions || "No next steps added."}
                          </p>
                          <small>
                            Published{" "}
                            {dateFormat.format(
                              new Date(
                                record.summary.publishedAt.replace(" ", "T") +
                                  "Z",
                              ),
                            )}
                          </small>
                        </div>
                      ) : (
                        <p className="meeting-muted-panel">
                          {advisor
                            ? "Publish a summary when you’re ready to share it with the student."
                            : "Your advisor hasn’t published a summary for this meeting yet."}
                        </p>
                      )}
                      {advisor && record.canWrite && AdvisorSummaryEditor && (
                        <AdvisorSummaryEditor
                          record={record}
                          body={body}
                          actions={actions}
                          saving={saving}
                          dirty={draftDirty}
                          onSave={save}
                          onBodyChange={(value) => {
                            setBody(value);
                            setDraftDirty(true);
                          }}
                          onActionsChange={(value) => {
                            setActions(value);
                            setDraftDirty(true);
                          }}
                        />
                      )}
                      <a
                        className="meeting-text-link"
                        href={recordLink(record, "notes")}
                      >
                        Open my private notes →
                      </a>
                    </>
                  ) : (
                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        save("note");
                      }}
                    >
                      <fieldset disabled={saving || !record.canWrite}>
                        <legend>My private notes</legend>
                        <p className="meeting-help">
                          Only you can view these notes. They are separate from
                          the shared meeting summary.
                        </p>
                        <label htmlFor="meeting-private-note">
                          Notes
                          <ValidatedTextarea
                            id="meeting-private-note"
                            value={note}
                            maxLength={10000}
                            onChange={(e) => {
                              setNote(e.target.value);
                              setNoteDirty(true);
                            }}
                            placeholder="Prepare questions, capture reminders, or reflect on your conversation."
                          />
                        </label>
                        <div className="meeting-save-actions">
                          <span>
                            {noteDirty
                              ? "Unsaved changes"
                              : record.privateNote.updatedAt
                                ? "Notes saved"
                                : "No saved notes yet"}
                          </span>
                          <button
                            className="meeting-solid"
                            type="submit"
                            disabled={!noteDirty}
                          >
                            {saving ? "Saving…" : "Save private notes"}
                          </button>
                        </div>
                      </fieldset>
                    </form>
                  )}
                  {!record.canWrite && (
                    <p className="meeting-muted-panel">
                      Notes and summaries can be edited after this meeting is
                      confirmed.
                    </p>
                  )}
                </section>
              ) : (
                !id && (
                  <section className="meeting-panel meeting-select-prompt">
                    <Glyph kind="note" />
                    <div>
                      <h2>A space for every conversation</h2>
                      <p>
                        Select a meeting above to read its summary or write your
                        private notes.
                      </p>
                    </div>
                  </section>
                )
              )}
            </div>
            <aside className="meeting-sidebar">
              <section className="meeting-panel">
                <h2>Meeting overview</h2>
                <p className="meeting-help">
                  A quick look at your confirmed upcoming meetings.
                </p>
                {[
                  {
                    kind: "calendar",
                    label: "Upcoming meetings",
                    value: upcoming.length,
                    filter: "Upcoming",
                  },
                  {
                    kind: "online",
                    label: "Online meetings",
                    value: upcoming.filter((m) => m.mode === "Online").length,
                    filter: "Online",
                  },
                  {
                    kind: "pin",
                    label: "In-person meetings",
                    value: upcoming.filter((m) => m.mode === "In person")
                      .length,
                    filter: "In person",
                  },
                ].map((item) => (
                  <button
                    className={`meeting-stat stat-${item.kind}`}
                    key={item.kind}
                    onClick={() => {
                      setSearch("");
                      setFilter(item.filter);
                    }}
                  >
                    <Glyph kind={item.kind} />
                    <span>
                      {item.label}
                      <strong>{item.value}</strong>
                    </span>
                    <span aria-hidden="true">›</span>
                  </button>
                ))}
              </section>
              <section className="meeting-panel meeting-tip">
                <Glyph kind="note" />
                <h3>Keep the next step in sight</h3>
                <p>
                  {advisor
                    ? "Capture the conversation in your private notes. Share decisions and actions by publishing a summary."
                    : "Your advisor’s published summary is shared with you. Your private notes are always just yours."}
                </p>
                <span className="meeting-soft-tag">
                  Times shown in Eastern Time
                </span>
              </section>
            </aside>
          </div>
        )}
      </main>
    </>
  );
}
