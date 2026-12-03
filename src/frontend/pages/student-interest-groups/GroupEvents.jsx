import { ValidatedInput } from "../../components/ValidatedField.jsx";
import EventDateTimeFields from "./EventDateTimeFields.jsx";
import { useAutoRefresh } from "./autoRefresh.js";
import React, { useEffect, useRef, useState } from "react";
import { requestApi } from "../../lib/api.js";
import { notificationsChanged } from "../../lib/notifications.js";
import { validMeetupAnnouncement } from "./meetupAnnouncements.js";

import { validateProposedSlot } from "./meetupTime.js";
import MeetupSchedule from "./MeetupSchedule.jsx";
import ManagedMeetupCard from "./ManagedMeetupCard.jsx";
import EventsNotice from "./EventsNotice.jsx";
import {
  validMeetup,
  eventsEmptyState,
  reconcileEvents,
  consumeProposal,
  upsertMeetup,
} from "./meetupManagement.js";

const slotsEndpoint = "controllers/interest-groups/meetup-slots.php";
const availabilityEndpoint =
  "controllers/interest-groups/meetup-availability.php";
const meetupsEndpoint = "controllers/interest-groups/meetups.php";
const timeZone = "America/New_York";
const statuses = ["available", "maybe", "unavailable"];

function validDate(value) {
  return typeof value === "string" && !Number.isNaN(Date.parse(value));
}

function validSlot(slot, groupId) {
  return (
    slot?.group_id === groupId &&
    Number.isInteger(slot.slot_id) &&
    slot.slot_id > 0 &&
    validDate(slot.starts_at) &&
    validDate(slot.ends_at) &&
    (slot.availability === undefined ||
      slot.availability === null ||
      statuses.includes(slot.availability))
  );
}

export {
  formatMeetupTime,
  easternLocalToUtc,
  validateProposedSlot,
} from "./meetupTime.js";

export async function loadGroupEvents(groupId, isAdmin, signal) {
  const query = `?group_id=${groupId}`;
  const [slotData, meetupData, reviewData] = await Promise.all([
    requestApi(`${slotsEndpoint}${query}`, { signal }),
    requestApi(`${meetupsEndpoint}${query}`, { signal }),
    isAdmin
      ? requestApi(`${availabilityEndpoint}${query}`, { signal })
      : Promise.resolve(null),
  ]);
  if (
    !Array.isArray(slotData.slots) ||
    slotData.slots.some((slot) => !validSlot(slot, groupId)) ||
    slotData.display_timezone !== timeZone ||
    !Array.isArray(meetupData.meetups) ||
    meetupData.display_timezone !== timeZone ||
    meetupData.meetups.some((meetup) => !validMeetup(meetup, groupId)) ||
    (isAdmin &&
      (reviewData?.display_timezone !== timeZone ||
        !Array.isArray(reviewData.slots) ||
        reviewData.slots.some(
          (slot) =>
            !validSlot(slot, groupId) ||
            !slot.counts ||
            statuses.some(
              (status) =>
                !Number.isInteger(slot.counts[status]) ||
                slot.counts[status] < 0,
            ) ||
            !Array.isArray(slot.responses) ||
            slot.responses.some(
              (response) =>
                !Number.isInteger(response.student_id) ||
                typeof response.full_name !== "string" ||
                !statuses.includes(response.status),
            ),
        )))
  )
    throw new Error("The events response is incomplete.");
  return {
    slots: slotData.slots,
    meetups: meetupData.meetups,
    reviews: reviewData?.slots || [],
  };
}

export async function saveMeetupAvailability(
  groupId,
  slotId,
  status,
  csrfToken,
) {
  const result = await requestApi(availabilityEndpoint, {
    method: "PUT",
    json: { group_id: groupId, slot_id: slotId, status },
    headers: { "X-CSRF-Token": csrfToken },
  });
  if (
    result.availability?.group_id !== groupId ||
    result.availability.slot_id !== slotId ||
    result.availability.status !== status
  )
    throw new Error("The saved availability response is incomplete.");
  return result.availability;
}

export async function createMeetupSlot(groupId, startsAt, endsAt, csrfToken) {
  const result = await requestApi(slotsEndpoint, {
    method: "POST",
    json: { group_id: groupId, starts_at: startsAt, ends_at: endsAt },
    headers: { "X-CSRF-Token": csrfToken },
  });
  if (!validSlot(result.slot, groupId))
    throw new Error("The created slot response is incomplete.");
  return result.slot;
}

export async function publishGroupMeetup(
  groupId,
  slotId,
  title,
  location,
  csrfToken,
) {
  const result = await requestApi(meetupsEndpoint, {
    method: "POST",
    json: { group_id: groupId, slot_id: slotId, title, location },
    headers: { "X-CSRF-Token": csrfToken },
  });
  if (
    result.success !== true ||
    !validMeetup(result.meetup, groupId) ||
    result.meetup.slot_id !== slotId ||
    result.source_slot_id !== slotId ||
    result.source_slot_state !== "consumed" ||
    result.display_timezone !== timeZone ||
    typeof result.replayed !== "boolean" ||
    !result.meetup.announcement ||
    !validMeetupAnnouncement(result.meetup.announcement, {
      group_id: groupId,
      post_id: result.meetup.announcement.post_id,
    }) ||
    result.meetup.announcement.meetup_id !== result.meetup.meetup_id ||
    result.meetup.announcement.source_slot_id !== slotId ||
    result.meetup.announcement.state !== "published"
  )
    throw new Error("The published meetup response is incomplete.");
  return result.meetup;
}

function eventError(error) {
  if (error.status === 401)
    return "Your session has ended. Log in again to use group events.";
  if (
    error.status === 403 &&
    error.message === "Reload groups before making changes."
  )
    return "Your session token is reloading. Please try again shortly.";
  if (error.status === 403)
    return "You no longer have access to this group action.";
  if (error.status === 404)
    return "This group or meetup slot is no longer available. Refresh and try again.";
  if (error.status === 409)
    return `${error.message} The events are refreshing.`;
  if (error.status === 422) return error.message;
  return error.message || "The events request could not be completed.";
}

export default function GroupEvents({
  groupId,
  isAdmin,
  csrfToken,
  onAccessError,
  onRefreshGroup,
  onMeetupChanged,
}) {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState("");
  const [actionError, setActionError] = useState("");
  const [notice, setNotice] = useState("");
  const [noticeKey, setNoticeKey] = useState(0);
  const showNotice = (message) => {
    setNotice(message);
    setNoticeKey((value) => value + 1);
  };
  const [reload, setReload] = useState(0);
  const [selected, setSelected] = useState({});
  const [pending, setPending] = useState("");
  const [start, setStart] = useState("");
  const [end, setEnd] = useState("");
  const [publishSlotId, setPublishSlotId] = useState(null);
  const [publishDrafts, setPublishDrafts] = useState({});
  const title = publishDrafts[publishSlotId]?.title || "";
  const location = publishDrafts[publishSlotId]?.location || "";
  const setTitle = (value) =>
    setPublishDrafts((current) => ({
      ...current,
      [publishSlotId]: { ...current[publishSlotId], title: value },
    }));
  const setLocation = (value) =>
    setPublishDrafts((current) => ({
      ...current,
      [publishSlotId]: { ...current[publishSlotId], location: value },
    }));
  const epoch = useRef(0),
    activeMutations = useRef(0),
    consumed = useRef(new Set()),
    deleted = useRef(new Set());
  const currentGroup = useRef(groupId);
  currentGroup.current = groupId;
  const eventsTitle = useRef(null);
  const markBusy = (busy) => {
    if (currentGroup.current !== groupId) return;
    epoch.current++;
    if (busy) setNotice("");
    activeMutations.current = Math.max(
      0,
      activeMutations.current + (busy ? 1 : -1),
    );
  };
  const refresh = () => {
    setReload((value) => value + 1);
    onRefreshGroup();
  };
  const loadingRef = useRef(loading);
  loadingRef.current = loading;
  useAutoRefresh(() => {
    if (!loadingRef.current && !activeMutations.current) {
      loadingRef.current = true;
      setReload((value) => value + 1);
    }
  });
  const pendingRef = useRef(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const dataGroup = useRef(groupId);
  useEffect(() => {
    if (dataGroup.current === groupId) return;
    dataGroup.current = groupId;
    epoch.current++;
    activeMutations.current = 0;
    pendingRef.current = false;
    consumed.current = new Set();
    deleted.current = new Set();
    setData(null);
    setSelected({});
    setPublishDrafts({});
    setPublishSlotId(null);
    setStart("");
    setEnd("");
    setPending("");
    setNotice("");
    setActionError("");
  }, [groupId]);

  useEffect(() => {
    const controller = new AbortController();
    const ticket = epoch.current;
    setLoading(true);
    setLoadError("");
    loadGroupEvents(groupId, isAdmin, controller.signal)
      .then((events) => {
        if (
          controller.signal.aborted ||
          ticket !== epoch.current ||
          activeMutations.current
        )
          return;
        setData((current) =>
          reconcileEvents(current, events, consumed.current, deleted.current),
        );
        setSelected((current) =>
          Object.fromEntries(
            events.slots
              .filter((slot) => !consumed.current.has(slot.slot_id))
              .map((slot) => [
                slot.slot_id,
                current[slot.slot_id] ?? slot.availability ?? "",
              ]),
          ),
        );
      })
      .catch((error) => {
        if (
          controller.signal.aborted ||
          error.name === "AbortError" ||
          ticket !== epoch.current ||
          activeMutations.current
        )
          return;
        setLoadError(eventError(error));
        if (
          error.status === 401 ||
          (error.status === 403 && error.message === "Student access required.")
        )
          onAccessError(error.message);
        if ([403, 404].includes(error.status)) onRefreshGroup();
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [groupId, isAdmin, reload]);

  async function mutate(key, operation, successMessage) {
    if (pendingRef.current || !csrfToken) return;
    pendingRef.current = true;
    markBusy(true);
    const requestGroup = groupId;
    let succeeded = false;
    setPending(key);
    setActionError("");
    setNotice("");
    try {
      await operation();
      if (!mountedRef.current || currentGroup.current !== requestGroup) return;
      succeeded = true;
      showNotice(successMessage);
      return true;
    } catch (error) {
      if (!mountedRef.current || currentGroup.current !== requestGroup)
        return false;
      setActionError(eventError(error));
      if (
        error.status === 401 ||
        (error.status === 403 && error.message === "Student access required.")
      )
        onAccessError(error.message);
      if ([403, 404, 409].includes(error.status)) {
        onRefreshGroup();
        if (
          error.status !== 403 ||
          error.message !== "Reload groups before making changes."
        )
          setReload((value) => value + 1);
      }
      return false;
    } finally {
      pendingRef.current = false;
      markBusy(false);
      if (mountedRef.current && currentGroup.current === requestGroup) {
        setPending("");
        if (succeeded) setReload((value) => value + 1);
      }
    }
  }

  function submitAvailability(event, slot) {
    event.preventDefault();
    const status = selected[slot.slot_id];
    if (!statuses.includes(status)) {
      setActionError("Choose an availability status before saving.");
      return;
    }
    mutate(
      `availability-${slot.slot_id}`,
      async () => {
        const saved = await saveMeetupAvailability(
          groupId,
          slot.slot_id,
          status,
          csrfToken,
        );
        if (mountedRef.current && currentGroup.current === groupId)
          setData((current) =>
            current
              ? {
                  ...current,
                  slots: current.slots.map((item) =>
                    item.slot_id === slot.slot_id
                      ? { ...item, availability: saved.status }
                      : item,
                  ),
                }
              : current,
          );
        return saved;
      },
      "Your availability was saved.",
    );
  }

  async function submitSlot(event) {
    event.preventDefault();
    if (!isAdmin) return;
    const times = validateProposedSlot(start, end);
    if (times.error) {
      setActionError(times.error);
      return;
    }
    if (
      await mutate(
        "slot",
        () =>
          createMeetupSlot(groupId, times.startsAt, times.endsAt, csrfToken),
        "A meetup time was proposed.",
      )
    ) {
      setStart("");
      setEnd("");
    }
  }

  async function submitMeetup(event, slotId) {
    event.preventDefault();
    if (!isAdmin) return;
    const cleanTitle = title.trim();
    const cleanLocation = location.trim();
    if (
      !cleanTitle ||
      !cleanLocation ||
      [...cleanTitle].length > 150 ||
      [...cleanLocation].length > 200
    ) {
      setActionError(
        "Enter a title (up to 150 characters) and location (up to 200 characters).",
      );
      return;
    }
    if (
      await mutate(
        `publish-${slotId}`,
        async () => {
          const meetup = await publishGroupMeetup(
            groupId,
            slotId,
            cleanTitle,
            cleanLocation,
            csrfToken,
          );
          if (mountedRef.current && currentGroup.current === groupId) {
            consumed.current.add(slotId);
            setData((current) =>
              consumeProposal(current, meetup, consumed.current),
            );
            setSelected((current) => {
              const next = { ...current };
              delete next[slotId];
              return next;
            });
            setPublishDrafts((current) => {
              const next = { ...current };
              delete next[slotId];
              return next;
            });
          }
          if (mountedRef.current && currentGroup.current === groupId) {
            onMeetupChanged?.();
            window.dispatchEvent(new Event(notificationsChanged));
          }
          return meetup;
        },
        "The meetup was published.",
      )
    ) {
      setPublishSlotId((current) => (current === slotId ? null : current));
    }
  }

  const reviews = new Map(
    data?.reviews.map((slot) => [slot.slot_id, slot]) || [],
  );

  return (
    <section
      id="group-events-panel"
      className="interest-group-events-panel"
      role="tabpanel"
      aria-labelledby="group-events-tab"
      tabIndex={0}
    >
      <div className="interest-group-events-heading">
        <h2 ref={eventsTitle} tabIndex={-1}>
          Events &amp; Meetups
        </h2>
        <p>All dates and times shown in Eastern Time (ET).</p>
      </div>
      {notice && (
        <EventsNotice
          noticeId={noticeKey}
          message={notice}
          onDismiss={() => setNotice("")}
        />
      )}
      {actionError && (
        <p className="interest-group-form-error" role="alert">
          {actionError}
        </p>
      )}
      {loadError && data && (
        <div role="alert" className="interest-group-form-error">
          <p>{loadError}</p>
          <p>Updates retry automatically while this page is visible.</p>
        </div>
      )}
      {loading && !data ? (
        <div className="card interest-groups-message" role="status">
          Loading events...
        </div>
      ) : loadError && !data ? (
        <div className="card interest-groups-message" role="alert">
          <p>{loadError}</p>
          <button
            type="button"
            className="interest-group-secondary"
            onClick={() => setReload((value) => value + 1)}
          >
            Try again
          </button>
        </div>
      ) : (
        data && (
          <>
            {eventsEmptyState(data) === "all" && (
              <div className="card interest-groups-message" role="status">
                No proposed times or scheduled meetups yet.
              </div>
            )}
            <section
              className="interest-group-events-section"
              hidden={eventsEmptyState(data) === "all"}
              aria-labelledby="group-meetups-title"
            >
              <h3 id="group-meetups-title">Upcoming meetups</h3>
              {eventsEmptyState(data) === "meetups" ? (
                <p className="interest-group-events-empty">
                  No upcoming meetups have been published.
                </p>
              ) : data.meetups.length > 0 ? (
                <ul className="interest-group-events-list">
                  {data.meetups.map((meetup) => (
                    <ManagedMeetupCard
                      key={meetup.meetup_id}
                      meetup={meetup}
                      isAdmin={isAdmin}
                      csrfToken={csrfToken}
                      onBusy={markBusy}
                      onRefresh={refresh}
                      onSaved={(saved) => {
                        if (currentGroup.current !== saved.group_id) return;
                        epoch.current++;
                        setData((current) => upsertMeetup(current, saved));
                        showNotice("The meetup was updated.");
                        onMeetupChanged?.();
                        setReload((value) => value + 1);
                      }}
                      onDeleted={(result) => {
                        if (currentGroup.current !== result.group_id) return;
                        epoch.current++;
                        deleted.current.add(result.meetup_id);
                        onMeetupChanged?.();
                        setReload((value) => value + 1);
                        consumed.current.add(result.source_slot_id);
                        setData((current) =>
                          current
                            ? {
                                ...current,
                                meetups: current.meetups.filter(
                                  (item) => item.meetup_id !== result.meetup_id,
                                ),
                                slots: current.slots.filter(
                                  (item) =>
                                    item.slot_id !== result.source_slot_id,
                                ),
                                reviews: current.reviews.filter(
                                  (item) =>
                                    item.slot_id !== result.source_slot_id,
                                ),
                              }
                            : current,
                        );
                        eventsTitle.current?.focus();
                        showNotice("The meetup was deleted.");
                      }}
                    />
                  ))}
                </ul>
              ) : null}
            </section>
            <section
              className="interest-group-events-section"
              hidden={eventsEmptyState(data) === "all"}
              aria-labelledby="group-slots-title"
            >
              <h3 id="group-slots-title">Proposed meetup times</h3>
              {eventsEmptyState(data) === "proposals" ? (
                <p className="interest-group-events-empty">
                  No times have been proposed yet.
                </p>
              ) : data.slots.length > 0 ? (
                <ul className="interest-group-events-list">
                  {data.slots.map((slot) => {
                    const review = reviews.get(slot.slot_id);
                    const started = Date.parse(slot.starts_at) <= Date.now();
                    return (
                      <li
                        className="card interest-group-event-card"
                        key={slot.slot_id}
                        data-slot-id={slot.slot_id}
                      >
                        <h4>
                          <MeetupSchedule
                            startsAt={slot.starts_at}
                            endsAt={slot.ends_at}
                          />
                        </h4>
                        <p>
                          Your saved availability:{" "}
                          <strong>
                            {slot.availability
                              ? slot.availability[0].toUpperCase() +
                                slot.availability.slice(1)
                              : "No response yet"}
                          </strong>
                        </p>
                        <form
                          className="interest-group-event-availability"
                          onSubmit={(event) => submitAvailability(event, slot)}
                        >
                          <label htmlFor={`group-slot-status-${slot.slot_id}`}>
                            Your availability
                          </label>
                          <select
                            id={`group-slot-status-${slot.slot_id}`}
                            value={selected[slot.slot_id] || ""}
                            onChange={(event) =>
                              setSelected((current) => ({
                                ...current,
                                [slot.slot_id]: event.target.value,
                              }))
                            }
                            disabled={Boolean(pending) || started}
                          >
                            <option value="">Choose a response</option>
                            <option value="available">Available</option>
                            <option value="maybe">Maybe</option>
                            <option value="unavailable">Unavailable</option>
                          </select>
                          <button
                            className="interest-group-secondary"
                            type="submit"
                            disabled={
                              Boolean(pending) ||
                              started ||
                              !csrfToken ||
                              !selected[slot.slot_id] ||
                              selected[slot.slot_id] === slot.availability
                            }
                          >
                            {pending === `availability-${slot.slot_id}`
                              ? "Saving..."
                              : slot.availability
                                ? "Update availability"
                                : "Save availability"}
                          </button>
                        </form>
                        {started && (
                          <p className="interest-group-events-hint">
                            This proposed time has passed, so availability is
                            closed.
                          </p>
                        )}
                        {isAdmin && review && (
                          <div className="interest-group-event-review">
                            <p>
                              <strong>Responses:</strong>{" "}
                              {review.counts.available} available ·{" "}
                              {review.counts.maybe} maybe ·{" "}
                              {review.counts.unavailable} unavailable
                            </p>
                            <details>
                              <summary>View member responses</summary>
                              {review.responses.length === 0 ? (
                                <p>No responses yet.</p>
                              ) : (
                                <ul>
                                  {review.responses.map((response) => (
                                    <li key={response.student_id}>
                                      {response.full_name}: {response.status}
                                    </li>
                                  ))}
                                </ul>
                              )}
                            </details>
                          </div>
                        )}
                        {isAdmin &&
                          !started &&
                          (publishSlotId === slot.slot_id ? (
                            <form
                              className="interest-group-event-publish"
                              noValidate
                              onSubmit={(event) =>
                                submitMeetup(event, slot.slot_id)
                              }
                            >
                              <label
                                htmlFor={`group-meetup-title-${slot.slot_id}`}
                              >
                                Meeting title
                              </label>
                              <ValidatedInput
                                id={`group-meetup-title-${slot.slot_id}`}
                                value={title}
                                onChange={(event) =>
                                  setTitle(event.target.value)
                                }
                                disabled={Boolean(pending)}
                                required
                              />
                              <label
                                htmlFor={`group-meetup-location-${slot.slot_id}`}
                              >
                                Location
                              </label>
                              <ValidatedInput
                                limit={200}
                                id={`group-meetup-location-${slot.slot_id}`}
                                value={location}
                                onChange={(event) =>
                                  setLocation(event.target.value)
                                }
                                disabled={Boolean(pending)}
                                required
                              />
                              <div className="interest-group-event-actions">
                                <button
                                  className="interest-group-primary"
                                  type="submit"
                                  disabled={Boolean(pending) || !csrfToken}
                                >
                                  {pending === `publish-${slot.slot_id}`
                                    ? "Publishing..."
                                    : "Publish meetup"}
                                </button>
                                <button
                                  className="interest-group-secondary"
                                  type="button"
                                  disabled={Boolean(pending)}
                                  onClick={() => {
                                    setPublishSlotId(null);
                                    setTitle("");
                                    setLocation("");
                                  }}
                                >
                                  Cancel
                                </button>
                              </div>
                            </form>
                          ) : (
                            <button
                              className="interest-group-secondary interest-group-event-publish-button"
                              type="button"
                              disabled={Boolean(pending) || !csrfToken}
                              onClick={() => {
                                setPublishSlotId(slot.slot_id);
                                setActionError("");
                              }}
                            >
                              Publish this time
                            </button>
                          ))}
                      </li>
                    );
                  })}
                </ul>
              ) : null}
            </section>
            {isAdmin && (
              <section
                className="card interest-group-event-propose"
                aria-labelledby="group-propose-title"
              >
                <h3 id="group-propose-title">Propose a meetup time</h3>
                <p>Enter the start and end in Eastern Time (ET).</p>
                <form noValidate onSubmit={submitSlot}>
                  <div className="event-time-fields">
                    <EventDateTimeFields
                      id="group-event-start"
                      label="Start"
                      value={start}
                      onChange={setStart}
                      disabled={Boolean(pending)}
                    />
                    <EventDateTimeFields
                      id="group-event-end"
                      label="End"
                      value={end}
                      onChange={setEnd}
                      disabled={Boolean(pending)}
                    />
                  </div>
                  <button
                    className="interest-group-primary"
                    type="submit"
                    disabled={Boolean(pending) || !csrfToken}
                  >
                    {pending === "slot" ? "Proposing..." : "Propose time"}
                  </button>
                </form>
              </section>
            )}
          </>
        )
      )}
    </section>
  );
}
