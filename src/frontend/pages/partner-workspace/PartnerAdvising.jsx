import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React, { useEffect, useState } from "react";
import { requestApi } from "../../lib/api.js";

const path = "controllers/partner-curriculum/advising.php";
const easternTime = new Intl.DateTimeFormat("en-US", {
  dateStyle: "medium",
  timeStyle: "short",
  timeZone: "America/New_York",
});
const formatTime = (value) =>
  easternTime.format(new Date(value.replace(" ", "T") + "Z"));

export default function PartnerAdvising({ role, csrfToken }) {
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  const [startsAt, setStartsAt] = useState("");
  const [note, setNote] = useState("");
  const advisor = role === "advisor";

  useEffect(() => {
    const controller = new AbortController();
    requestApi(path, { signal: controller.signal })
      .then(({ advising }) => setData(advising))
      .catch((failure) => {
        if (!controller.signal.aborted) setError(failure.message);
      });
    return () => controller.abort();
  }, []);

  async function update(json) {
    setPending(true);
    setError("");
    try {
      const result = await requestApi(path, {
        method: "POST",
        headers: { "X-CSRF-Token": csrfToken },
        json,
      });
      setData(result.advising);
      if (json.action === "publish") setStartsAt("");
      if (json.action === "request") setNote("");
    } catch (failure) {
      setError(failure.message);
    } finally {
      setPending(false);
    }
  }

  return (
    <>
      <h2>School advising</h2>
      <p>All times are Eastern. Meetings are 30 minutes.</p>
      {error && <p role="alert">{error}</p>}
      {!data && !error && <p role="status">Loading appointments…</p>}
      {data && (
        <fieldset disabled={pending}>
          {advisor ? (
            <form
              onSubmit={(event) => {
                event.preventDefault();
                update({ action: "publish", time: startsAt });
              }}
            >
              <label>
                Available date and time{" "}
                <ValidatedInput
                  type="datetime-local"
                  step="1800"
                  required
                  value={startsAt}
                  onChange={(event) => setStartsAt(event.target.value)}
                />
              </label>
              <button className="degree-secondary">Publish time</button>
            </form>
          ) : (
            <>
              <h3>Open appointments</h3>
              {data.open.length === 0 ? (
                <p>No open appointments.</p>
              ) : (
                <>
                  <label>
                    Note for your advisor{" "}
                    <ValidatedTextarea
                      maxLength={1000}
                      value={note}
                      onChange={(event) => setNote(event.target.value)}
                    />
                  </label>
                  <ul>
                    {data.open.map((slot) => (
                      <li key={slot.id}>
                        {formatTime(slot.starts_at)} · {slot.advisor}{" "}
                        <button
                          className="degree-secondary"
                          onClick={() =>
                            update({ action: "request", slotId: slot.id, note })
                          }
                        >
                          Request appointment
                        </button>
                      </li>
                    ))}
                  </ul>
                </>
              )}
            </>
          )}
          <h3>My meetings</h3>
          {data.meetings.length === 0 && <p>No meetings yet.</p>}
          <ul>
            {data.meetings.map((slot) => {
              const future =
                Date.parse(slot.starts_at.replace(" ", "T") + "Z") > Date.now();
              const actions =
                advisor && slot.status === "pending" ? ["accept", "deny"] : [];
              if (
                ["pending", "confirmed"].includes(slot.status) ||
                (advisor && slot.status === "open")
              ) {
                actions.push("cancel");
              }
              return (
                <li key={slot.id}>
                  {formatTime(slot.starts_at)} · {slot.status}
                  {slot.note && <p>{slot.note}</p>}
                  {future &&
                    actions.map((action) => (
                      <button
                        key={action}
                        className="degree-secondary"
                        onClick={() => update({ action, slotId: slot.id })}
                      >
                        {action[0].toUpperCase() + action.slice(1)}
                      </button>
                    ))}
                </li>
              );
            })}
          </ul>
        </fieldset>
      )}
    </>
  );
}
