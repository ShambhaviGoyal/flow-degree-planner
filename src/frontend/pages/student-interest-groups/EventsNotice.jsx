import React, { useEffect, useRef } from "react";
export function createNoticeTimer(
  dismiss,
  { schedule = setTimeout, cancel = clearTimeout, now = () => Date.now() } = {},
) {
  let remaining = 6000,
    started = 0,
    id = null,
    paused = false,
    disposed = false;
  const stop = () => {
    if (id !== null) {
      cancel(id);
      id = null;
    }
  };
  const start = () => {
    if (disposed || paused || id !== null) return;
    started = now();
    id = schedule(() => {
      id = null;
      if (!disposed) dismiss();
    }, remaining);
  };
  return {
    start,
    pause() {
      if (paused || disposed) return;
      paused = true;
      if (id !== null) remaining = Math.max(0, remaining - (now() - started));
      stop();
    },
    resume() {
      paused = false;
      start();
    },
    dispose() {
      disposed = true;
      stop();
    },
  };
}
export default function EventsNotice({ message, noticeId, onDismiss }) {
  const element = useRef(null),
    timer = useRef(null),
    dismiss = useRef(onDismiss);
  dismiss.current = onDismiss;
  useEffect(() => {
    const clock = createNoticeTimer(() => dismiss.current());
    timer.current = clock;
    if (element.current?.contains(document.activeElement)) clock.pause();
    clock.start();
    return () => clock.dispose();
  }, [message, noticeId]);
  return (
    <div
      ref={element}
      className="interest-groups-notice events-success"
      onFocusCapture={() => timer.current?.pause()}
      onBlurCapture={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget)) timer.current?.resume();
      }}
    >
      <p role="status">{message}</p>
      <button
        className="interest-group-secondary"
        type="button"
        onClick={onDismiss}
        aria-label="Dismiss Events success message"
      >
        Dismiss
      </button>
    </div>
  );
}
