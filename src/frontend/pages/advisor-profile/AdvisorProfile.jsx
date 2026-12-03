import { ValidatedInput } from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import React, { useEffect, useRef, useState } from "react";
import { requestApi } from "../../lib/api.js";
import CancelMeeting from "../../components/CancelMeeting.jsx";
import { cancelMeeting } from "../../lib/meetingCancel.js";
import DateRangeCalendar from "./DateRangeCalendar.jsx";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import MeetingsTabs from "../../components/MeetingsTabs.jsx";
import {
  dateRange,
  campusToday,
  addDays,
  rows,
  cellKey,
  timeAt,
  formatAvailabilityTime,
  applySelection,
  selectionRanges,
} from "./availability.js";
import AvailabilitySummary from "../../components/availability-summary/AvailabilitySummary.jsx";
import {
  meetingsInRange,
  countOpenBlocks,
} from "../../components/availability-summary/summaryData.js";
export default function AdvisorProfile() {
  const endpoint = "controllers/appointments/advisor-availability.php";
  const [csrf, setCsrf] = useState("");
  const [view, setView] = useState(() =>
    new URLSearchParams(window.location.hash.split("?")[1] || "").get(
      "view",
    ) === "meetings"
      ? "meetings"
      : "availability",
  );
  const [meetingFilter, setMeetingFilter] = useState("All");
  // The meetings list starts a month back so ended (Completed) meetings are reachable.
  const [listFrom, setListFrom] = useState(() => addDays(campusToday(), -30));
  const [listTo, setListTo] = useState(() => addDays(campusToday(), 30));
  const [published, setPublished] = useState(new Set());
  const [requests, setRequests] = useState([]);
  const [saving, setSaving] = useState(false);
  const [apiError, setApiError] = useState("");
  async function loadAvailability(signal) {
    const data = await requestApi(endpoint, { signal });
    setCsrf(data.csrfToken);
    setRequests(data.requests);
    const saved = new Set(
      data.availability.map((slot) => {
        const date = new Intl.DateTimeFormat("en-CA", {
          timeZone: "America/New_York",
          year: "numeric",
          month: "2-digit",
          day: "2-digit",
        }).format(new Date(slot.starts_at.replace(" ", "T") + "Z"));
        const parts = new Intl.DateTimeFormat("en-GB", {
          timeZone: "America/New_York",
          hour: "2-digit",
          minute: "2-digit",
          hourCycle: "h23",
        }).formatToParts(new Date(slot.starts_at.replace(" ", "T") + "Z"));
        const hour = Number(parts.find((p) => p.type === "hour").value),
          minute = Number(parts.find((p) => p.type === "minute").value);
        return `${date}:${(hour - 7) * 2 + minute / 30}`;
      }),
    );
    setSelected(saved);
    setPublished(saved);
  }
  useEffect(() => {
    const c = new AbortController();
    loadAvailability(c.signal).catch((e) => {
      if (e.name !== "AbortError") setApiError(e.message);
    });
    return () => c.abort();
  }, []);
  async function publish() {
    if (saving) return;
    setSaving(true);
    setApiError("");
    try {
      const result = await requestApi(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": csrf },
        fields: { action: "publish", selected: JSON.stringify([...selected]) },
      });
      setPublished(new Set(selected));
      setNotice(result.message);
    } catch (e) {
      setApiError(e.message);
    } finally {
      setSaving(false);
    }
  }
  async function cancelAsAdvisor(appointmentId, reason, options = {}) {
    let message = "Meeting cancelled.";
    try {
      const result = await cancelMeeting(
        requestApi,
        endpoint,
        csrf,
        appointmentId,
        reason,
        Boolean(options.askReschedule),
      );
      message = result?.message || message;
    } catch (e) {
      // The meeting changed elsewhere, so show the current list as well as the reason.
      if (e.status === 409) {
        try {
          await loadAvailability();
        } catch {}
      }
      throw e;
    }
    setApiError("");
    try {
      await loadAvailability();
      setNotice(message);
    } catch {
      setApiError(
        "The meeting was cancelled, but the list could not refresh. Reload this page to see it.",
      );
    }
  }
  async function decide(appointmentId, decision) {
    setSaving(true);
    setApiError("");
    try {
      await requestApi(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": csrf },
        fields: { action: "decide", appointmentId, decision },
      });
      await loadAvailability();
      setNotice("Appointment request updated.");
    } catch (e) {
      setApiError(e.message);
    } finally {
      setSaving(false);
    }
  }
  const [selected, setSelected] = useState(new Set());
  const [sameHours, setSameHours] = useState(false);
  const [selection, setSelection] = useState(null);
  const drag = useRef(null);
  const [notice, setNotice] = useState("");
  const [startDate, setStartDate] = useState(campusToday);
  const [endDate, setEndDate] = useState(() => addDays(campusToday(), 6));
  const [days, setDays] = useState(() =>
    dateRange(campusToday(), addDays(campusToday(), 6)),
  );
  const [pageIndex, setPageIndex] = useState(0);
  const [rangeError, setRangeError] = useState("");
  const visibleDays = days.slice(pageIndex * 7, pageIndex * 7 + 7);
  const keys = visibleDays.map((day) => day.key);
  function applyDateRange(start, end) {
    setStartDate(start);
    setEndDate(end);
    setRangeError("");
    if (!end) return;
    try {
      const next = dateRange(start, end);
      if (start < campusToday())
        throw new Error("Choose today or a future start date.");
      setDays(next);
      setPageIndex(0);
      setRangeError("");
      setNotice("");
      // Changing the visible range must preserve availability in other weeks.
    } catch (error) {
      setRangeError(error.message);
    }
  }
  function inSelection(day, row) {
    return (
      selection &&
      (sameHours ||
        (day >= Math.min(selection.day, selection.endDay) &&
          day <= Math.max(selection.day, selection.endDay))) &&
      row >= Math.min(selection.row, selection.endRow) &&
      row <= Math.max(selection.row, selection.endRow)
    );
  }
  function cellSelected(day, row) {
    return inSelection(day, row)
      ? selection.add
      : selected.has(cellKey(keys[day], row));
  }
  function begin(event, day, row) {
    if (event.button !== 0) return;
    event.preventDefault();
    const next = {
      day,
      row,
      endDay: day,
      endRow: row,
      add: !selected.has(cellKey(keys[day], row)),
      pointerId: event.pointerId,
    };
    drag.current = next;
    setSelection(next);
    setNotice("");
    event.currentTarget.setPointerCapture(event.pointerId);
  }
  function move(event) {
    if (!drag.current) return;
    const cell = document
      .elementFromPoint(event.clientX, event.clientY)
      ?.closest("[data-day][data-row]");
    if (!cell) return;
    drag.current = {
      ...drag.current,
      endDay: Number(cell.dataset.day),
      endRow: Number(cell.dataset.row),
    };
    setSelection({ ...drag.current });
  }
  function finish() {
    const value = drag.current;
    if (!value) return;
    setSelected((current) =>
      sameHours
        ? applySelection(
            current,
            { ...value, day: 0, endDay: days.length - 1 },
            days.map((day) => day.key),
          )
        : applySelection(current, value, keys),
    );
    drag.current = null;
    setSelection(null);
  }
  function cancelDrag() {
    drag.current = null;
    setSelection(null);
  }
  function toggle(day, row) {
    setSelected((current) =>
      applySelection(
        current,
        {
          day: sameHours ? 0 : day,
          endDay: sameHours ? days.length - 1 : day,
          row,
          endRow: row,
          add: !current.has(cellKey(keys[day], row)),
        },
        sameHours ? days.map((day) => day.key) : keys,
      ),
    );
    setNotice("");
  }
  const ranges = selectionRanges(selected, days);
  const rangeRequests = meetingsInRange(
    requests,
    startDate,
    endDate,
    "starts_at",
  );
  const listRequests = meetingsInRange(requests, listFrom, listTo, "starts_at");
  const inMeetings = view === "meetings";
  const summaryRequests = inMeetings ? listRequests : rangeRequests;
  const summaryStart = inMeetings ? listFrom : startDate;
  const summaryEnd = inMeetings ? listTo : endDate;
  const openCount = countOpenBlocks(
    published,
    summaryRequests,
    summaryStart,
    summaryEnd,
  );
  const visibleRequests = listRequests.filter(
    (r) =>
      meetingFilter === "All" ||
      (meetingFilter === "Requests"
        ? r.status === "Requested"
        : r.status === meetingFilter.replace("Confirmed", "Scheduled")),
  );
  return (
    <>
      <AdvisorHeader active="#/advisor-profile" />
      <main
        id="main-content"
        className="courses-page availability-page advisor-profile-page"
      >
        <div className="courses-heading">
          <div>
            <h1>Meetings</h1>
            {schoolRuntime && <p>School: {schoolRuntime.name}</p>}
            <p>Choose your dates and mark the times you’re free.</p>
          </div>
        </div>
        <div className="availability-preview" role="note">
          Publish your availability so students can request a 30-minute meeting.
          Requests reserve their time until you accept or deny them.
        </div>
        <MeetingsTabs
          role="advisor"
          current={view === "availability" ? "schedule" : "meetings"}
          onSelect={(id) =>
            setView(id === "schedule" ? "availability" : "meetings")
          }
          counts={{
            meetings: `${requests.filter((r) => ["Requested", "Scheduled"].includes(r.status)).length}`,
          }}
        />
        {view === "availability" ? (
          <DateRangeCalendar
            startDate={startDate}
            endDate={endDate}
            onChange={applyDateRange}
          />
        ) : (
          <div className="advisor-date-controls student-meeting-date-controls">
            <label>
              From{" "}
              <ValidatedInput
                type="date"
                value={listFrom}
                max={listTo}
                onInput={(e) => {
                  if (e.target.value) setListFrom(e.target.value);
                }}
              />
            </label>
            <label>
              To{" "}
              <ValidatedInput
                type="date"
                value={listTo}
                min={listFrom}
                onInput={(e) => {
                  if (e.target.value) setListTo(e.target.value);
                }}
              />
            </label>
            <span>Eastern Time</span>
          </div>
        )}
        {rangeError && (
          <p className="availability-error calendar-range-error" role="alert">
            {rangeError}
          </p>
        )}
        {!endDate && (
          <p className="calendar-range-error" role="status">
            Choose an end date to update the time chart.
          </p>
        )}
        <AvailabilitySummary
          range={`${summaryStart} – ${summaryEnd || summaryStart}`}
          items={[
            { label: "Open time slots", count: openCount, icon: "▦" },
            {
              label: "Confirmed appointments",
              count: summaryRequests.filter((r) => r.status === "Scheduled")
                .length,
              icon: "✓",
              onSelect: () => {
                setView("meetings");
                setMeetingFilter("Confirmed");
              },
            },
            {
              label: "Pending requests",
              count: summaryRequests.filter((r) => r.status === "Requested")
                .length,
              icon: "◷",
              onSelect: () => {
                setView("meetings");
                setMeetingFilter("Requests");
              },
            },
          ]}
          note="Counts use published availability for your selected dates. Reserved times are excluded from open slots."
        />
        <div hidden={view !== "availability"}>
          <section className="courses-card weekly-card">
            <div className="availability-section-heading">
              <div>
                <h2>Availability calendar</h2>
                <p id="grid-help">
                  Drag across blocks to mark yourself free. Start on a green
                  block to remove availability. Each block is 30 minutes, in
                  Eastern Time.
                </p>
              </div>
              <div className="weekly-legend">
                <span aria-hidden="true" />
                Free
              </div>
            </div>
            <label className="same-hours-option">
              <ValidatedInput
                type="checkbox"
                checked={sameHours}
                onChange={(event) => setSameHours(event.target.checked)}
              />
              Use the same hours for all {days.length} selected dates
            </label>
            {sameHours && (
              <p className="weekly-hint">
                Any range you drag adds or removes those hours on every date in
                your selected range.
              </p>
            )}
            {apiError && (
              <p role="alert" className="availability-error">
                {apiError}
              </p>
            )}
            <div className="weekly-toolbar">
              <button
                className="availability-primary"
                disabled={saving || !csrf}
                onClick={publish}
              >
                {saving ? "Saving…" : "Publish availability"}
              </button>
              <span>{selected.size / 2} hours selected</span>
              <button
                className="availability-secondary"
                type="button"
                disabled={!selected.size}
                onClick={() => {
                  setSelected(new Set());
                  setNotice("Availability cleared.");
                }}
              >
                Clear times
              </button>
            </div>
            <div
              className="weekly-scroll"
              tabIndex={0}
              aria-label="Date calendar; scroll horizontally on smaller screens"
            >
              <div
                style={{
                  gridTemplateColumns: `54px repeat(${visibleDays.length},minmax(0,1fr))`,
                }}
                className="weekly-grid"
                role="group"
                aria-label="Select free times by date"
                aria-describedby="grid-help"
              >
                <div className="weekly-corner">ET</div>
                {visibleDays.map((day) => (
                  <div className="weekly-day" key={day.key}>
                    <strong>{day.weekday}</strong>
                    <span>{day.shortDate}</span>
                  </div>
                ))}
                {rows.map((row) => (
                  <React.Fragment key={row}>
                    <div className="weekly-time">
                      {row % 2 === 0 ? formatAvailabilityTime(timeAt(row)) : ""}
                    </div>
                    {visibleDays.map((day, index) => (
                      <button
                        key={day.key}
                        type="button"
                        className={`weekly-cell ${row % 2 === 0 ? "hour-start" : ""} ${cellSelected(index, row) ? "free" : ""}`}
                        data-day={index}
                        data-row={row}
                        aria-label={`${day.label}, ${formatAvailabilityTime(timeAt(row))} to ${formatAvailabilityTime(timeAt(row + 1))}`}
                        aria-pressed={!!cellSelected(index, row)}
                        onPointerDown={(event) => begin(event, index, row)}
                        onPointerMove={move}
                        onPointerUp={finish}
                        onPointerCancel={cancelDrag}
                        onLostPointerCapture={cancelDrag}
                        onClick={(event) => {
                          if (event.detail === 0) toggle(index, row);
                        }}
                        onKeyDown={(event) => {
                          if (event.key === "Escape") cancelDrag();
                        }}
                      >
                        <span className="sr-only">
                          {cellSelected(index, row) ? "Free" : "Unavailable"}
                        </span>
                      </button>
                    ))}
                  </React.Fragment>
                ))}
              </div>
            </div>
            <div className="calendar-week-navigation">
              <button
                className="availability-secondary"
                type="button"
                disabled={pageIndex === 0}
                onClick={() => setPageIndex(pageIndex - 1)}
              >
                Previous dates
              </button>
              <span>
                {visibleDays[0].shortDate} – {visibleDays.at(-1).shortDate}
              </span>
              <button
                className="availability-secondary"
                type="button"
                disabled={(pageIndex + 1) * 7 >= days.length}
                onClick={() => setPageIndex(pageIndex + 1)}
              >
                Next dates
              </button>
            </div>
            <p className="weekly-hint">
              On a phone, swipe horizontally to see all days. Tap a block or
              drag to select a range. Keyboard: Tab to a block, then press Space
              or Enter.
            </p>
          </section>
          <div className="weekly-bottom">
            <section className="courses-card availability-card">
              <h2>Your selected times</h2>
              {selected.size ? (
                <ul className="weekly-summary">
                  {ranges
                    .filter((item) => item.ranges.length)
                    .map((item) => (
                      <li key={item.day}>
                        <strong>{item.day}</strong>
                        <span>{item.ranges.join(", ")}</span>
                      </li>
                    ))}
                </ul>
              ) : (
                <p>
                  No times selected yet. Drag on the calendar to get started.
                </p>
              )}
            </section>
          </div>
        </div>
        <section hidden={view !== "meetings"} aria-label="My meetings">
          <h2>My meetings</h2>
          <p>
            Review appointment requests and open notes for your confirmed
            meetings. The list shows the last and next 30 days; change the dates
            to look further.
          </p>
          <div className="advisor-meeting-filters">
            {["All", "Requests", "Confirmed", "Completed"].map((filter) => (
              <button
                key={filter}
                aria-pressed={meetingFilter === filter}
                onClick={() => setMeetingFilter(filter)}
              >
                {filter}
              </button>
            ))}
          </div>
          {apiError && <p role="alert">{apiError}</p>}
          <div className="advisor-meetings-list">
            {visibleRequests.length ? (
              visibleRequests.map((request) => (
                <article
                  className="advisor-appointment-request"
                  key={request.appointment_id}
                >
                  <h3>
                    {request.first_name} {request.last_name}
                  </h3>
                  <p>
                    {new Intl.DateTimeFormat("en-US", {
                      timeZone: "America/New_York",
                      dateStyle: "medium",
                      timeStyle: "short",
                    }).format(
                      new Date(request.starts_at.replace(" ", "T") + "Z"),
                    )}{" "}
                    ET
                  </p>
                  <p>
                    {request.meeting_mode} · {request.location}
                  </p>
                  <p
                    style={{ whiteSpace: "pre-wrap", overflowWrap: "anywhere" }}
                  >
                    {request.student_note || "No note provided."}
                  </p>
                  {request.status === "Requested" ? (
                    <div>
                      <button
                        disabled={saving}
                        onClick={() =>
                          decide(request.appointment_id, "Scheduled")
                        }
                      >
                        Accept
                      </button>{" "}
                      <button
                        disabled={saving}
                        onClick={() => decide(request.appointment_id, "Denied")}
                      >
                        Deny
                      </button>
                    </div>
                  ) : (
                    <div>
                      <p className="advisor-meeting-status">
                        {request.status === "Completed"
                          ? "Completed"
                          : "Confirmed"}
                      </p>
                      {request.status !== "Completed" && (
                        <CancelMeeting
                          who={`${request.first_name} ${request.last_name}`.trim()}
                          offerReschedule
                          onCancel={(reason, options) =>
                            cancelAsAdvisor(
                              request.appointment_id,
                              reason,
                              options,
                            )
                          }
                        />
                      )}
                      <a
                        href={`#/advisor-meeting-summary?id=${request.appointment_id}`}
                      >
                        View summary →
                      </a>
                      {" · "}
                      <a
                        href={`#/advisor-meeting-notes?id=${request.appointment_id}`}
                      >
                        My private notes →
                      </a>
                    </div>
                  )}
                </article>
              ))
            ) : (
              <p>
                No meetings match these dates and filters. Change the From and
                To dates to look at other weeks.
              </p>
            )}
          </div>
        </section>
        <p className="availability-status" role="status">
          {notice}
        </p>
      </main>
    </>
  );
}
