import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import {
  meetingsInRange,
  advisorSlotsInRange,
} from "../../components/availability-summary/summaryData.js";
import AvailabilitySummary from "../../components/availability-summary/AvailabilitySummary.jsx";
import React, { useEffect, useState } from "react";
import DateRangeCalendar from "../advisor-profile/DateRangeCalendar.jsx";
import {
  dateRange,
  addDays,
  rows,
  timeAt,
  formatAvailabilityTime,
} from "../advisor-profile/availability.js";
import MeetingsTabs from "../../components/MeetingsTabs.jsx";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";
import CancelMeeting from "../../components/CancelMeeting.jsx";
import AdvisorRelationshipCard from "../../components/AdvisorRelationshipCard.jsx";
import {
  cancelMeeting,
  cancelledText,
  needsNewTime,
  rescheduleMeeting,
} from "../../lib/meetingCancel.js";
import {
  dateKey,
  timeLabel,
  dayLabel,
  previewAppointments,
} from "./appointments.js";
const endpoint = "controllers/appointments/student-appointments.php";
export default function StudentAppointments() {
  const preview =
    new URLSearchParams(window.location.hash.split("?")[1] || "").get(
      "preview",
    ) === "1";
  const previewStorageKey = "flow-appointments-preview-" + dateKey(new Date());
  const [view, setView] = useState(() =>
    new URLSearchParams(window.location.hash.split("?")[1] || "").get(
      "view",
    ) === "meetings"
      ? "meetings"
      : "book",
  );
  const [meetingStart, setMeetingStart] = useState(() =>
    addDays(dateKey(new Date()), -30),
  );
  const [meetingEnd, setMeetingEnd] = useState(() =>
    addDays(dateKey(new Date()), 30),
  );
  const [summaryAdvisor, setSummaryAdvisor] = useState("");
  const [statusFilter, setStatusFilter] = useState("All");
  const [meetingFilter, setMeetingFilter] = useState("Upcoming");
  const [data, setData] = useState(null),
    [loading, setLoading] = useState(!preview),
    [error, setError] = useState(""),
    [notice, setNotice] = useState("");
  const [advisor, setAdvisor] = useState("all"),
    [rangeStart, setRangeStart] = useState(() => dateKey(new Date())),
    [rangeEnd, setRangeEnd] = useState(() => addDays(dateKey(new Date()), 6)),
    [rangeDays, setRangeDays] = useState(() =>
      dateRange(dateKey(new Date()), addDays(dateKey(new Date()), 6)),
    ),
    [pageIndex, setPageIndex] = useState(0),
    [selected, setSelected] = useState(null),
    [mode, setMode] = useState("Online"),
    [building, setBuilding] = useState(""),
    [room, setRoom] = useState(""),
    [note, setNote] = useState(""),
    [pending, setPending] = useState(false),
    [rescheduling, setRescheduling] = useState(null);
  const today = dateKey(new Date());
  const visibleDays = rangeDays.slice(pageIndex * 7, pageIndex * 7 + 7);
  const dates = visibleDays.map((day) => day.key);
  function applyDateRange(start, end) {
    setRangeStart(start);
    setRangeEnd(end);
    setSelected(null);
    setError("");
    if (!end) return;
    try {
      if (start < today) throw new Error("Choose today or a future date.");
      setRangeDays(dateRange(start, end));
      setPageIndex(0);
    } catch (e) {
      setError(e.message);
    }
  }
  const localClock = (value) =>
    new Intl.DateTimeFormat("en-GB", {
      timeZone: "America/New_York",
      hour: "2-digit",
      minute: "2-digit",
      hourCycle: "h23",
    }).format(new Date(value));
  async function refresh(signal) {
    const result = await requestApi(endpoint, { signal });
    setData(result);
    return result;
  }
  useEffect(() => {
    if (preview) {
      let sample = previewAppointments();
      try {
        const saved = JSON.parse(sessionStorage.getItem(previewStorageKey));
        if (
          saved &&
          Array.isArray(saved.advisors) &&
          Array.isArray(saved.slots) &&
          Array.isArray(saved.appointments)
        )
          sample = saved;
      } catch {}
      setData(sample);
      return;
    }
    const controller = new AbortController();
    refresh(controller.signal)
      .catch((e) => {
        if (e.name !== "AbortError") setError(e.message);
      })
      .finally(() => setLoading(false));
    return () => controller.abort();
  }, [preview]);
  useEffect(() => {
    if (preview && data) {
      try {
        sessionStorage.setItem(previewStorageKey, JSON.stringify(data));
      } catch {
        setNotice(
          "Browser storage is unavailable. This sample will reset on refresh.",
        );
      }
    }
  }, [preview, data, previewStorageKey]);
  const rangeMeetings = meetingsInRange(
    data?.appointments || [],
    meetingStart,
    meetingEnd,
  );
  const needsTime = (a) => needsNewTime(a, data?.appointments || []);
  const meetings = rangeMeetings
    .filter((a) => statusFilter === "All" || a.status === statusFilter)
    .filter(
      (a) =>
        meetingFilter === "All" ||
        statusFilter === "Cancelled" ||
        (meetingFilter === "Past"
          ? new Date(a.endsAt) <= new Date()
          : new Date(a.endsAt) > new Date() &&
            (["Requested", "Scheduled"].includes(a.status) || needsTime(a))),
    );
  const slots = (data?.slots || []).filter(
    (s) => advisor === "all" || s.advisorId === Number(advisor),
  );
  const advisorFor = (id) =>
    data?.advisors.find((a) => a.id === id)?.name || "Advisor";
  function select(slot) {
    setSelected(slot);
    setError("");
    setNotice("");
  }
  function startReschedule(meeting) {
    setRescheduling(meeting);
    setAdvisor(String(meeting.advisorId));
    setSelected(null);
    setError("");
    setNotice("");
    setView("book");
  }
  function stopReschedule() {
    setRescheduling(null);
    setSelected(null);
    setView("meetings");
  }
  // The advisor cancelled and asked for a new time: open booking with that advisor.
  function chooseNewTime(meeting) {
    setRescheduling(null);
    setAdvisor(String(meeting.advisorId));
    setSelected(null);
    setError("");
    setNotice("");
    setView("book");
  }
  async function submitReschedule() {
    setPending(true);
    setError("");
    setNotice("");
    try {
      if (preview) {
        setNotice(
          "Sample meeting rescheduled. In the live app, your advisor reviews the new time.",
        );
        setData((current) => ({
          ...current,
          slots: current.slots.filter((slot) => slot.id !== selected.id),
          appointments: [
            ...current.appointments.map((m) =>
              m.id === rescheduling.id
                ? { ...m, status: "Cancelled", cancelledBy: "student" }
                : m,
            ),
            {
              ...rescheduling,
              id: selected.id,
              startsAt: selected.startsAt,
              endsAt: selected.endsAt,
              status: "Requested",
              rescheduledFromId: rescheduling.id,
            },
          ],
        }));
      } else {
        const result = await rescheduleMeeting(
          requestApi,
          endpoint,
          data.csrfToken,
          rescheduling.id,
          selected.id,
        );
        setNotice(result.message);
        try {
          await refresh();
        } catch {
          setError(
            "Your meeting was rescheduled, but the list could not refresh. Reload this page to view it.",
          );
        }
      }
      setRescheduling(null);
      setSelected(null);
      setView("meetings");
    } catch (e) {
      setError(e.message);
      if (e.status === 409) {
        setSelected(null);
        try {
          const fresh = await refresh();
          const current = fresh.appointments.find(
            (m) => m.id === rescheduling.id,
          );
          // The meeting changed elsewhere, so there is nothing left to move.
          if (!current || !["Requested", "Scheduled"].includes(current.status))
            stopReschedule();
        } catch {}
      }
    } finally {
      setPending(false);
    }
  }
  async function cancelStudentMeeting(id, reason) {
    if (preview) {
      setNotice("Sample meeting cancelled.");
      setData((current) => ({
        ...current,
        appointments: current.appointments.map((m) =>
          m.id === id
            ? {
                ...m,
                status: "Cancelled",
                cancelledBy: "student",
                cancelReason: reason.trim() || null,
              }
            : m,
        ),
      }));
      return;
    }
    try {
      const result = await cancelMeeting(
        requestApi,
        endpoint,
        data.csrfToken,
        id,
        reason,
      );
      setError("");
      setNotice(result.message || "Meeting cancelled.");
    } catch (e) {
      // The meeting changed elsewhere, so show the current list as well as the reason.
      if (e.status === 409) {
        try {
          await refresh();
        } catch {}
      }
      throw e;
    }
    try {
      await refresh();
    } catch {
      setError(
        "Your meeting was cancelled, but the list could not refresh. Reload this page to see it.",
      );
    }
  }
  async function submit(event) {
    event.preventDefault();
    if (pending || !selected) return;
    if (rescheduling) return submitReschedule();
    if (mode === "In person" && (!building.trim() || !room.trim())) {
      setError("Enter the building and room for your meeting request.");
      return;
    }
    setPending(true);
    setError("");
    setNotice("");
    try {
      if (preview) {
        setNotice(
          "Sample request sent. In the live app, your advisor reviews the time, location, and note.",
        );
        setData((current) => ({
          ...current,
          slots: current.slots.filter((s) => s.id !== selected.id),
          appointments: [
            ...current.appointments,
            {
              ...selected,
              id: selected.id,
              advisorName: advisorFor(selected.advisorId),
              status: "Requested",
              mode,
              location:
                mode === "Online" ? "Online" : `${building}, Room ${room}`,
              note,
            },
          ],
        }));
      } else {
        const result = await requestApi(endpoint, {
          method: "POST",
          headers: { "X-CSRF-Token": data.csrfToken },
          fields: { slotId: selected.id, mode, building, room, note },
        });
        setNotice(result.message);
        try {
          await refresh();
        } catch {
          setError(
            "Your request was saved, but the meeting list could not refresh. Reload this page to view it.",
          );
        }
      }
      setView("meetings");
      setSelected(null);
      setNote("");
      setBuilding("");
      setRoom("");
    } catch (e) {
      setError(e.message);
      if (e.status === 409) {
        setSelected(null);
        try {
          await refresh();
        } catch {}
      }
    } finally {
      setPending(false);
    }
  }
  return (
    <>
      <StudentHeader active="appointments" />
      <main
        id="main-content"
        tabIndex={-1}
        className="courses-page availability-page appointments-page"
      >
        <div className="courses-heading appointments-heading">
          <div>
            <span className="appointments-eyebrow">STUDENT ADVISING</span>
            <h1>Meetings</h1>
            <p>
              A little guidance for your next big step. Find a time that works
              for you.
            </p>
          </div>
          <span className="appointments-zone">
            Eastern Time · 30-minute meetings
          </span>
        </div>
        {preview && (
          <div className="appointments-preview" role="note">
            Design preview · Sample appointments are saved in this browser
            session and survive refresh. They are not sent to an advisor or
            stored on the server.
          </div>
        )}
        {loading ? (
          <section className="appointments-card" role="status">
            Loading available appointments…
          </section>
        ) : !data ? (
          <section className="appointments-card">
            <h2>We couldn’t load appointments</h2>
            <p role="alert">{error}</p>
            {error.toLowerCase().includes("log in") ? (
              <a href="#/login">Log in to continue</a>
            ) : (
              <button
                onClick={() => {
                  setError("");
                  setLoading(true);
                  refresh()
                    .catch((e) => setError(e.message))
                    .finally(() => setLoading(false));
                }}
              >
                Try again
              </button>
            )}
          </section>
        ) : (
          <>
            <MeetingsTabs
              role="student"
              current={view === "book" ? "schedule" : "meetings"}
              onSelect={(id) => {
                if (!pending) setView(id === "schedule" ? "book" : "meetings");
              }}
              counts={{
                meetings: data.appointments.filter(
                  (a) =>
                    ["Requested", "Scheduled"].includes(a.status) &&
                    new Date(a.endsAt) > new Date(),
                ).length,
              }}
            />
            {view === "book" && rescheduling && (
              <section className="reschedule-banner" role="status">
                <div>
                  <strong>
                    Rescheduling your meeting with {rescheduling.advisorName}
                  </strong>
                  <p>
                    Currently {dayLabel(dateKey(rescheduling.startsAt))} at{" "}
                    {timeLabel(rescheduling.startsAt)} ET. Choose a new time
                    below. Your current meeting stays as it is until you
                    confirm.
                  </p>
                </div>
                <button
                  type="button"
                  onClick={stopReschedule}
                  disabled={pending}
                >
                  Keep my current meeting
                </button>
              </section>
            )}
            <div className="appointments-layout" hidden={view !== "book"}>
              <DateRangeCalendar
                startDate={rangeStart}
                endDate={rangeEnd}
                onChange={applyDateRange}
              />
              {!rangeEnd && (
                <p className="calendar-range-error" role="status">
                  Choose an end date to update the time chart.
                </p>
              )}
              <details className="student-availability-dropdown">
                <summary className="availability-summary-toggle">
                  <h2>Advisor availability summaries</h2>
                  <span
                    className="availability-summary-chevron"
                    aria-hidden="true"
                  >
                    ⌄
                  </span>
                </summary>
                <p>
                  Choose an advisor to see their open times for {rangeStart} –{" "}
                  {rangeEnd || rangeStart}.
                </p>
                <label className="student-summary-advisor">
                  Advisor summary
                  <select
                    value={summaryAdvisor}
                    onChange={(e) => setSummaryAdvisor(e.target.value)}
                  >
                    <option value="">Choose an advisor</option>
                    {(data.advisors || []).map((a) => (
                      <option key={a.id} value={a.id}>
                        {a.name}
                      </option>
                    ))}
                  </select>
                </label>
                {(data.advisors || [])
                  .filter((a) => a.id === Number(summaryAdvisor))
                  .map((a) => {
                    const available = advisorSlotsInRange(
                      data.slots || [],
                      summaryAdvisor,
                      rangeStart,
                      rangeEnd,
                    );
                    return (
                      <AvailabilitySummary
                        key={a.id}
                        title={`${a.name} · Availability summary`}
                        range={`${rangeStart} – ${rangeEnd || rangeStart}`}
                        items={[
                          {
                            label: "Open time slots",
                            count: available.length,
                            icon: "▦",
                          },
                          {
                            label: "Virtual time slots",
                            count: available.filter(
                              (s) => !s.mode || s.mode === "Online",
                            ).length,
                            icon: "▱",
                          },
                          {
                            label: "In-person time slots",
                            count: available.filter(
                              (s) => !s.mode || s.mode === "In person",
                            ).length,
                            icon: "♧",
                          },
                        ]}
                        note="Open slots currently support either meeting type. Virtual and in-person counts overlap; each time can only be booked once."
                      />
                    );
                  })}
              </details>
              <AdvisorRelationshipCard preview={preview} />
              <section
                className="courses-card weekly-card appointments-calendar"
                aria-labelledby="available-heading"
              >
                <div className="appointments-section-heading">
                  <div>
                    <h2 id="available-heading">Choose an open appointment</h2>
                    <p>Select a green time block to get started.</p>
                  </div>
                  <span className="appointments-legend">
                    <i />
                    Available
                  </span>
                </div>
                <div className="appointments-filters">
                  <label>
                    Advisor
                    <select
                      value={advisor}
                      onChange={(e) => {
                        setAdvisor(e.target.value);
                        setSelected(null);
                      }}
                      disabled={pending || Boolean(rescheduling)}
                    >
                      <option value="all">All advisors</option>
                      {data.advisors.map((a) => (
                        <option value={a.id} key={a.id}>
                          {a.name}
                        </option>
                      ))}
                    </select>
                  </label>
                </div>
                <div
                  className="weekly-scroll"
                  tabIndex={0}
                  aria-label="Appointment calendar; scroll horizontally to see all dates"
                >
                  <div
                    className="weekly-grid student-time-grid"
                    role="group"
                    aria-label="Choose an available appointment"
                    style={{
                      gridTemplateColumns: `54px repeat(${visibleDays.length},minmax(0,1fr))`,
                    }}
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
                          {row % 2 === 0
                            ? formatAvailabilityTime(timeAt(row))
                            : ""}
                        </div>
                        {visibleDays.map((day) => {
                          const matches = slots.filter(
                            (slot) =>
                              dateKey(slot.startsAt) === day.key &&
                              localClock(slot.startsAt) === timeAt(row),
                          );
                          return (
                            <div
                              key={day.key}
                              className={`weekly-cell student-slot-cell ${row % 2 === 0 ? "hour-start" : ""} ${matches.length ? "free" : ""}`}
                            >
                              {matches.map((slot) => (
                                <button
                                  disabled={pending}
                                  className={
                                    selected?.id === slot.id ? "selected" : ""
                                  }
                                  key={slot.id}
                                  aria-pressed={selected?.id === slot.id}
                                  aria-label={`${day.label}, ${timeLabel(slot.startsAt)}, ${advisorFor(slot.advisorId)}`}
                                  onClick={() => select(slot)}
                                >
                                  {advisorFor(slot.advisorId)}
                                  <span className="sr-only">
                                    {" "}
                                    {timeLabel(slot.startsAt)}
                                  </span>
                                </button>
                              ))}
                            </div>
                          );
                        })}
                      </React.Fragment>
                    ))}
                  </div>
                </div>
                <div className="calendar-week-navigation">
                  <button
                    className="availability-secondary"
                    disabled={pending || pageIndex === 0}
                    onClick={() => {
                      setPageIndex(pageIndex - 1);
                      setSelected(null);
                    }}
                  >
                    Previous dates
                  </button>
                  <span>
                    {visibleDays[0].shortDate} – {visibleDays.at(-1).shortDate}
                  </span>
                  <button
                    className="availability-secondary"
                    disabled={
                      pending || (pageIndex + 1) * 7 >= rangeDays.length
                    }
                    onClick={() => {
                      setPageIndex(pageIndex + 1);
                      setSelected(null);
                    }}
                  >
                    Next dates
                  </button>
                </div>
                {!slots.some((s) => dates.includes(dateKey(s.startsAt))) && (
                  <p className="appointments-empty">
                    No open appointments in this date range. Try another advisor
                    or a later week.
                  </p>
                )}
                <p className="appointments-calendar-help">
                  All times are shown in Eastern Time. Your chosen time is
                  reserved when you send a request.
                </p>
              </section>
              <div className="weekly-bottom">
                <aside className="courses-card availability-card appointment-details">
                  <span className="appointments-eyebrow">YOUR APPOINTMENT</span>
                  <h2>
                    {selected
                      ? rescheduling
                        ? "Confirm your new time"
                        : "Make it your meeting"
                      : "Let’s find your time"}
                  </h2>
                  {selected && rescheduling ? (
                    <form onSubmit={submit}>
                      <div className="appointment-selection">
                        <strong>{advisorFor(selected.advisorId)}</strong>
                        <span>{dayLabel(dateKey(selected.startsAt))}</span>
                        <span>
                          {timeLabel(selected.startsAt)} –{" "}
                          {timeLabel(selected.endsAt)} ET
                        </span>
                      </div>
                      <p className="reschedule-summary">
                        Moving from {dayLabel(dateKey(rescheduling.startsAt))},{" "}
                        {timeLabel(rescheduling.startsAt)} ET.
                      </p>
                      <div className="appointment-request-note">
                        Your meeting type, location and note stay the same. Your
                        advisor reviews the new time
                        {rescheduling.status === "Scheduled"
                          ? ", even though your current meeting is confirmed"
                          : ""}
                        .
                      </div>
                      <button
                        className="appointment-primary"
                        disabled={pending}
                      >
                        {pending ? "Rescheduling…" : "Reschedule meeting →"}
                      </button>
                    </form>
                  ) : selected ? (
                    <form onSubmit={submit}>
                      <div className="appointment-selection">
                        <strong>{advisorFor(selected.advisorId)}</strong>
                        <span>{dayLabel(dateKey(selected.startsAt))}</span>
                        <span>
                          {timeLabel(selected.startsAt)} –{" "}
                          {timeLabel(selected.endsAt)} ET
                        </span>
                      </div>
                      <fieldset disabled={pending}>
                        <legend>How would you like to meet?</legend>
                        <div className="appointment-modes">
                          {["Online", "In person"].map((value) => (
                            <label
                              className={mode === value ? "active" : ""}
                              key={value}
                            >
                              <ValidatedInput
                                type="radio"
                                name="meeting-mode"
                                checked={mode === value}
                                onChange={() => setMode(value)}
                              />
                              {value}
                            </label>
                          ))}
                        </div>
                      </fieldset>
                      {mode === "In person" && (
                        <>
                          <label className="appointment-field">
                            Proposed building
                            <ValidatedInput
                              value={building}
                              onChange={(e) => setBuilding(e.target.value)}
                              placeholder="e.g. Alfiero Center"
                              required
                              maxLength={150}
                              disabled={pending}
                            />
                          </label>
                          <label className="appointment-field">
                            Room
                            <ValidatedInput
                              value={room}
                              onChange={(e) => setRoom(e.target.value)}
                              placeholder="e.g. 204"
                              required
                              maxLength={100}
                              disabled={pending}
                            />
                            <small>
                              Your advisor will review this location.
                            </small>
                          </label>
                        </>
                      )}
                      <label className="appointment-field">
                        What would you like to discuss? <span>Optional</span>
                        <ValidatedTextarea
                          value={note}
                          onChange={(e) => setNote(e.target.value)}
                          placeholder="Course planning, graduation requirements, career questions…"
                          maxLength={1000}
                          disabled={pending}
                        />
                        <small>
                          {note.length}/1,000 · Shared with your advisor
                        </small>
                      </label>
                      <div className="appointment-request-note">
                        Your advisor will accept or decline your request. An
                        online meeting link will be arranged by your advisor.
                      </div>
                      <button
                        className="appointment-primary"
                        disabled={pending}
                      >
                        {pending
                          ? "Sending request…"
                          : "Send appointment request →"}
                      </button>
                    </form>
                  ) : (
                    <div className="appointment-placeholder">
                      <div aria-hidden="true">◷</div>
                      <h3>A conversation starts here</h3>
                      <p>
                        Choose an available time from the calendar, then add
                        your questions so your advisor can prepare.
                      </p>
                      <ul>
                        <li>30 minutes to plan your next steps</li>
                        <li>Meet online or in person</li>
                        <li>A note helps make the most of your time</li>
                      </ul>
                    </div>
                  )}
                </aside>
                <section className="courses-card availability-card">
                  <h2>Before your meeting</h2>
                  <p>
                    Send a note about your questions so your advisor can
                    prepare. Your advisor reviews the proposed time and location
                    before confirming.
                  </p>
                  <div className="appointment-request-note">
                    Your calendar is shared through saved availability. Check My
                    meetings to see your saved requests, confirmed times, and
                    meeting history.
                  </div>
                </section>
              </div>
            </div>
            {error && (
              <p className="appointment-error" role="alert">
                {error}
              </p>
            )}
            {notice && (
              <p className="appointment-success" role="status">
                {notice}
              </p>
            )}
            <section
              className="appointments-card appointments-upcoming"
              hidden={view !== "meetings"}
            >
              <div className="student-meeting-date-controls">
                <label>
                  From{" "}
                  <ValidatedInput
                    type="date"
                    value={meetingStart}
                    max={meetingEnd}
                    onInput={(e) => {
                      if (e.target.value) setMeetingStart(e.target.value);
                    }}
                  />
                </label>
                <label>
                  To{" "}
                  <ValidatedInput
                    type="date"
                    value={meetingEnd}
                    min={meetingStart}
                    onInput={(e) => {
                      if (e.target.value) setMeetingEnd(e.target.value);
                    }}
                  />
                </label>
              </div>
              <AvailabilitySummary
                title="My meeting summary"
                range={`${meetingStart} – ${meetingEnd}`}
                items={[
                  {
                    label: "Pending meetings",
                    count: rangeMeetings.filter((a) => a.status === "Requested")
                      .length,
                    onSelect: () => {
                      setStatusFilter("Requested");
                      setMeetingFilter("All");
                    },
                  },
                  {
                    label: "Confirmed meetings",
                    count: rangeMeetings.filter((a) => a.status === "Scheduled")
                      .length,
                    onSelect: () => {
                      setStatusFilter("Scheduled");
                      setMeetingFilter("All");
                    },
                  },
                ]}
              />
              <div
                className="advisor-meeting-filters"
                aria-label="Meeting status"
              >
                {[
                  ["All", "All statuses"],
                  ["Requested", "Pending"],
                  ["Scheduled", "Confirmed"],
                  ["Completed", "Completed"],
                  ["Cancelled", "Cancelled"],
                ].map(([value, label]) => (
                  <button
                    key={value}
                    aria-pressed={statusFilter === value}
                    onClick={() => setStatusFilter(value)}
                  >
                    {label}
                  </button>
                ))}
              </div>
              <div className="appointments-section-heading">
                <div>
                  <h2>My meetings</h2>
                  <p>
                    Your saved requests, confirmed appointments, and meeting
                    history.
                  </p>
                </div>
                <span className="appointments-count">
                  {meetings.length}{" "}
                  {meetings.length === 1 ? "meeting" : "meetings"}
                </span>
              </div>
              <div
                className="appointment-history-filters"
                aria-label="Filter meetings"
              >
                {["Upcoming", "Past", "All"].map((filter) => (
                  <button
                    key={filter}
                    aria-pressed={meetingFilter === filter}
                    className={meetingFilter === filter ? "active" : ""}
                    onClick={() => setMeetingFilter(filter)}
                  >
                    {filter}
                  </button>
                ))}
              </div>
              {meetings.length ? (
                <ul>
                  {meetings.map((a) => (
                    <li key={a.id}>
                      <div>
                        <strong>{a.advisorName}</strong>
                        <p>
                          {dayLabel(dateKey(a.startsAt))} ·{" "}
                          {timeLabel(a.startsAt)} ET
                        </p>
                        <p>
                          {a.mode} · {a.location}
                        </p>
                        {a.note && (
                          <p className="appointment-saved-note">
                            Your note: {a.note}
                          </p>
                        )}
                        {["Scheduled", "Completed"].includes(a.status) ? (
                          <div className="appointment-record-actions">
                            <a href={`#/student-meeting-summary?id=${a.id}`}>
                              View summary →
                            </a>
                            <a href={`#/student-meeting-notes?id=${a.id}`}>
                              My private notes →
                            </a>
                          </div>
                        ) : a.status === "Requested" ? (
                          <p className="appointment-record-hint">
                            Notes and summaries are available after
                            confirmation.
                          </p>
                        ) : a.status === "Cancelled" ? (
                          <p className="appointment-record-hint">
                            {cancelledText(a, "student")}
                          </p>
                        ) : null}
                        {a.rescheduledFromId && (
                          <p className="appointment-record-hint">
                            Rescheduled from an earlier meeting.
                          </p>
                        )}
                        {["Requested", "Scheduled"].includes(a.status) &&
                          new Date(a.startsAt) > new Date() && (
                            <div className="meeting-actions">
                              <button
                                type="button"
                                className="reschedule-button"
                                onClick={() => startReschedule(a)}
                              >
                                Reschedule
                              </button>
                              <CancelMeeting
                                who={a.advisorName}
                                onCancel={(reason) =>
                                  cancelStudentMeeting(a.id, reason)
                                }
                              />
                            </div>
                          )}
                        {needsTime(a) && (
                          <div className="meeting-actions">
                            <button
                              type="button"
                              className="reschedule-button"
                              onClick={() => chooseNewTime(a)}
                            >
                              Choose a new time
                            </button>
                          </div>
                        )}
                      </div>
                      <span
                        className={
                          "appointment-status status-" + a.status.toLowerCase()
                        }
                      >
                        {a.status === "Requested"
                          ? "Awaiting advisor"
                          : a.status === "Scheduled"
                            ? "Confirmed"
                            : a.status}
                      </span>
                    </li>
                  ))}
                </ul>
              ) : (
                <div className="appointments-empty">
                  <h3>
                    {meetingFilter === "Past"
                      ? "No past meetings yet"
                      : "Your next conversation belongs here"}
                  </h3>
                  <p>
                    {meetingFilter === "Past"
                      ? "Completed meetings will appear here."
                      : "Once you send a request, you’ll see its saved status here."}
                  </p>
                </div>
              )}
            </section>
          </>
        )}
      </main>
    </>
  );
}
