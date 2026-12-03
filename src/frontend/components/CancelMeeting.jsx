import { ValidatedInput, ValidatedTextarea } from "./ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import "./cancel-meeting.css";
import { cancelReasonLimit } from "../lib/meetingCancel.js";

// Cancel button with an inline confirmation and an optional reason.
// onCancel(reason, { askReschedule }) must reject with an Error to show its message.
// offerReschedule adds an advisor option to ask the student to choose a new time.
export default function CancelMeeting({
  who = "",
  onCancel,
  offerReschedule = false,
}) {
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState("");
  const [askReschedule, setAskReschedule] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState("");
  const field = useRef(null);
  const opener = useRef(null);
  const wasOpen = useRef(false);

  useEffect(() => {
    if (open) field.current?.focus();
    else if (wasOpen.current) opener.current?.focus();
    wasOpen.current = open;
  }, [open]);

  function close() {
    setOpen(false);
    setReason("");
    setAskReschedule(false);
    setError("");
  }

  async function submit(event) {
    event.preventDefault();
    if (pending) return;
    setPending(true);
    setError("");
    try {
      await onCancel(reason, { askReschedule });
    } catch (e) {
      setError(e.message || "The meeting could not be cancelled.");
    } finally {
      setPending(false);
    }
  }

  if (!open)
    return (
      <button
        type="button"
        className="cancel-meeting-button"
        ref={opener}
        aria-expanded="false"
        onClick={() => setOpen(true)}
      >
        Cancel meeting
      </button>
    );

  return (
    <form
      className="cancel-meeting-form"
      onSubmit={submit}
      onKeyDown={(event) => event.key === "Escape" && !pending && close()}
    >
      <p className="cancel-meeting-question">
        Cancel this meeting{who ? ` with ${who}` : ""}? The time will open up
        for others.
      </p>
      <label className="cancel-meeting-reason">
        Reason (optional)
        <ValidatedTextarea
          ref={field}
          value={reason}
          rows={3}
          maxLength={cancelReasonLimit}
          placeholder="Let them know why"
          onChange={(event) => setReason(event.target.value)}
        />
      </label>
      {offerReschedule && (
        <label className="cancel-meeting-ask">
          <ValidatedInput
            type="checkbox"
            checked={askReschedule}
            onChange={(event) => setAskReschedule(event.target.checked)}
          />
          Ask {who || "the student"} to choose a new time
        </label>
      )}
      <p className="cancel-meeting-count">
        {reason.length}/{cancelReasonLimit}
      </p>
      {error && (
        <p className="cancel-meeting-error" role="alert">
          {error}
        </p>
      )}
      <div className="cancel-meeting-actions">
        <button type="button" onClick={close} disabled={pending}>
          Keep meeting
        </button>
        <button
          type="submit"
          className="cancel-meeting-confirm"
          disabled={pending}
        >
          {pending
            ? "Cancelling…"
            : askReschedule
              ? "Yes, cancel and ask to reschedule"
              : "Yes, cancel meeting"}
        </button>
      </div>
    </form>
  );
}
